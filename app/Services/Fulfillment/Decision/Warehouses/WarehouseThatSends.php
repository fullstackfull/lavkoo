<?php

namespace App\Services\Fulfillment\Decision\Warehouses;

use App\Enums\Fulfillment\WarehouseChoice;
use App\Services\Fulfillment\Decision\Data\DestinationAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\Parcels\GoodsLine;
use App\Services\Geography\Directory\SelectablePlaces;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Takes one of several warehouses that could send the same goods, by what the owner chose for their market, and says why. Two that are equal are not told
 * apart by their number: then none is taken, and the reason says what is missing.
 */
final class WarehouseThatSends
{
    /** @var array<string, array{0: float, 1: float}|null> */
    private array $points = [];

    public function __construct(private readonly ChoiceOfAWarehouse $choices, private readonly TablesOfTheShop $tables)
    {
    }

    /**
     * @param Collection<int, GoodsLine> $lines what is ordered of warehouses, with the lines only one could send
     * @param array<int, Collection<int, object>> $could the warehouses that could send a line, by its number
     * @param array<int, array<int, int>> $counted how many of it each warehouse has, by the number of the line; nothing where nobody counted it
     * @return array<int, array{warehouse: object|null, why: Reason}> for the lines several could send, where the owner chose something
     */
    public function of(Collection $lines, array $could, array $counted, DestinationAsked $to): array
    {
        $answers = [];
        foreach ($lines->groupBy(static fn (GoodsLine $line): string => implode('|', [$line->group, $line->sellerId, $line->market()])) as $together) {
            $open = $together->filter(static fn (GoodsLine $line): bool => $could[$line->id]->count() > 1);
            ['choice' => $choice, 'order' => $order] = $open->isEmpty()
                ? ['choice' => WarehouseChoice::NotDecided, 'order' => []]
                : $this->choices->of($together->first()->market() ?? StorefrontResolver::fromConfig()->defaultCountry());
            if ($choice === WarehouseChoice::NotDecided) {
                continue;
            }
            $fit = self::withAllOfIt($together, $could, $counted);
            foreach ($open as $line) {
                $answers[$line->id] = match (true) {
                    $fit[$line->id]->isEmpty() => self::none('no_warehouse_has_all_that_is_ordered_of_it', 'fill_a_warehouse_or_send_it_in_parts'),
                    $choice === WarehouseChoice::HoldsAllTheGoods => self::holdsAll($fit),
                    $fit[$line->id]->count() === 1 => self::taken($fit[$line->id]->first(), 'this_warehouse_alone_has_all_that_is_ordered_of_it'),
                    $choice === WarehouseChoice::NearestToTheCustomer => $this->nearest($fit[$line->id], $to),
                    $choice === WarehouseChoice::InTheOwnersOrder => self::firstOf($fit[$line->id], $order),
                };
            }
        }

        return $answers;
    }

    /**
     * The same product in two lines takes its units twice from the same shelf.
     *
     * @param Collection<int, GoodsLine> $together
     * @param array<int, Collection<int, object>> $could
     * @param array<int, array<int, int>> $counted
     * @return array<int, Collection<int, object>> by line
     */
    private static function withAllOfIt(Collection $together, array $could, array $counted): array
    {
        $ordered = $together->groupBy(static fn (GoodsLine $line): int => $line->productId())->map(static fn (Collection $same): int => (int) $same->sum('quantity'));

        return $together->mapWithKeys(static fn (GoodsLine $line): array => [$line->id => $counted[$line->id] === []
            ? $could[$line->id]
            : $could[$line->id]->filter(static fn (object $one): bool => ($counted[$line->id][$one->id] ?? 0) >= $ordered[$line->productId()])])->all();
    }

    /** @param Collection<int, object> $warehouses @return array{warehouse: object|null, why: Reason} */
    private function nearest(Collection $warehouses, DestinationAsked $to): array
    {
        $customer = $this->pointOf([$to->villageId, $to->districtId, $to->centreId], $to->cityId);
        if ($customer === null) {
            return self::none('nobody_knows_where_the_address_lies', 'complete_the_address');
        }
        $far = [];
        foreach ($warehouses as $one) {
            $point = $this->pointOf([$one->geo_place_id ?? null], $one->city_id ?? null);
            if ($point === null) {
                return self::none('nobody_knows_where_this_warehouse_stands', 'write_the_place_of_the_warehouse', ['warehouse' => $one->name]);
            }
            $far[$one->id] = (int) round(SelectablePlaces::kilometres(...[...$customer, ...$point]));
        }
        $nearest = array_keys($far, min($far), true);

        return count($nearest) === 1
            ? self::taken($warehouses->firstWhere('id', $nearest[0]), 'this_warehouse_is_the_nearest_to_the_customer', ['kilometres' => min($far)])
            : self::none('two_warehouses_are_as_near', 'write_an_order_of_the_warehouses');
    }

    /** @param non-empty-array<int, Collection<int, object>> $fit by line @return array{warehouse: object|null, why: Reason} */
    private static function holdsAll(array $fit): array
    {
        $holding = reset($fit)->filter(static fn (object $one): bool => array_all($fit, static fn (Collection $ofALine): bool => $ofALine->contains('id', $one->id)));

        return match ($holding->count()) {
            1 => self::taken($holding->first(), 'this_warehouse_holds_all_the_goods'),
            0 => self::none('no_warehouse_holds_all_the_goods', 'fill_a_warehouse_or_send_it_in_parts'),
            default => self::none('several_warehouses_hold_all_the_goods', 'write_an_order_of_the_warehouses'),
        };
    }

    /** @param Collection<int, object> $warehouses @param list<int> $order @return array{warehouse: object|null, why: Reason} */
    private static function firstOf(Collection $warehouses, array $order): array
    {
        $first = array_find($order, static fn (int $id): bool => $warehouses->contains('id', $id));

        return $first === null
            ? self::none('the_order_of_warehouses_names_none_that_holds_it', 'write_an_order_of_the_warehouses')
            : self::taken($warehouses->firstWhere('id', $first), 'this_warehouse_is_the_first_of_your_order_that_holds_it');
    }

    /**
     * Where a place lies, by the smallest place that has a point.
     *
     * @param list<int|null> $places of the directory, the smallest first
     * @return array{0: float, 1: float}|null
     */
    private function pointOf(array $places, ?int $cityId): ?array
    {
        $key = json_encode([$places, $cityId]);
        if (!array_key_exists($key, $this->points)) {
            $this->points[$key] = $this->read('geo_places', array_filter($places)) ?? $this->read('address_cities', array_filter([$cityId]));
        }

        return $this->points[$key];
    }

    /** @param array<int> $ids @return array{0: float, 1: float}|null */
    private function read(string $table, array $ids): ?array
    {
        $rows = $ids === [] || !$this->tables->has($table) ? new Collection() : DB::table($table)->whereIn('id', $ids)->whereNotNull(['latitude', 'longitude'])->get(['id', 'latitude', 'longitude'])->keyBy('id');
        $known = array_find($ids, static fn (int $id): bool => $rows->has($id));

        return $known === null ? null : [(float) $rows[$known]->latitude, (float) $rows[$known]->longitude];
    }

    /** @param array<string, string|int> $with @return array{warehouse: object, why: Reason} */
    private static function taken(object $warehouse, string $why, array $with = []): array
    {
        return ['warehouse' => $warehouse, 'why' => new Reason(key: $why, with: ['warehouse' => $warehouse->name] + $with)];
    }

    /** @param array<string, string> $with @return array{warehouse: null, why: Reason} */
    private static function none(string $why, string $repair, array $with = []): array
    {
        return ['warehouse' => null, 'why' => new Reason(key: $why, with: $with, repairKey: $repair)];
    }
}
