<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Models\CarrierGood;
use App\Models\CarrierGoodsSent;
use App\Models\CarrierPlace;
use App\Models\CarrierStockDay;
use App\Models\CarrierStockReading;
use App\Models\CarrierStockWrite;
use App\Models\InventoryLocationBalance;
use App\Models\InventoryReservation;
use App\Models\ReturnShipment;
use App\Services\SalesChannels\Inventory\ReservationService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads what a shipping company holds, place by place, and says what of it is really free.
 *
 * What the company says of a place is the count of that place. What it says of the whole account is kept apart, to be compared with the sum of the places, and
 * neither is ever added to the other. A row that names no place is nobody's.
 */
class StockInPlaces
{
    public const KEY_OF_A_PROMISE = 'carrier-place:%d:parcel:%d:line:%d';

    private const AT_A_TIME = 50;

    /** After a day a count is shown as old. */
    private const OLD_AFTER_HOURS = 24;

    public function __construct(
        private readonly CarrierDesks $desks,
        private readonly StockPlaces $places,
        private readonly ReservationService $promises,
    ) {
    }

    /**
     * @return array{read: int, without_a_place: int, not_named: int}
     *
     * @throws NotDone|DeskDidNotAnswer
     */
    public function read(CarrierPlace $place): array
    {
        $desk = $this->desks->mustBeOn($place->provider, $place->account_key, 'reads_stock');
        if (!$place->pattern->mayHoldTheGoods() || $place->inventory_location_id === null) {
            throw new NotDone(translate('this_place_holds_no_goods_of_the_shop'));
        }
        $account = $this->desks->account($place->provider, $place->account_key);
        $counts = ['read' => 0, 'without_a_place' => 0, 'not_named' => 0];
        foreach ($this->matched($place)->chunk(self::AT_A_TIME) as $goods) {
            $askedAt = now();
            try {
                $rows = $this->desks->goods($place->provider)->stockIn($account, $place->place_code, $goods->pluck('sku')->values()->all());
            } catch (DeskDidNotAnswer $silence) {
                $silence->hasNoRight && $this->desks->learnWarehouseSystem($desk, hasOne: false);
                throw $silence;
            }
            $desk->has_a_warehouse_system === true || $this->desks->learnWarehouseSystem($desk, hasOne: true);
            $told = collect($rows)->filter(static fn (array $row): bool => $row['place'] === $place->place_code)->groupBy('sku');
            foreach ($rows as $row) {
                if ($row['place'] === null) {
                    $this->keep($place, placeCode: '', scope: CarrierStockReading::PLACE, row: $row, askedAt: $askedAt);
                    $counts['without_a_place']++;
                }
            }
            foreach ($goods as $good) {
                $this->followTheParcels($place, $good->product_id, $good->variant_key);
                $of = $told->get($good->sku);
                // Two different counts of one thing in one place are no count.
                if ($of === null || $of->unique('on_hand')->count() !== 1) {
                    $counts['not_named']++;
                    continue;
                }
                if ($this->keep($place, placeCode: $place->place_code, scope: CarrierStockReading::PLACE, row: $of->first(), askedAt: $askedAt)) {
                    $this->settleWhatWasTold($place, $good, $of->first()['on_hand'], $askedAt);
                    // Where the shop's own count is the true one, what the company holds is only compared with it.
                    if ($this->places->ownerOf($place, $good->product_id, $good->variant_key) === OwnerOfTheCount::Carrier) {
                        $this->putOnTheShelf($place, $good, $of->first(), $askedAt);
                    }
                }
                $counts['read']++;
            }
        }

        return $counts;
    }

    /**
     * The sum of the places beside what the company says of the whole account. It corrects nothing.
     *
     * @return list<array{sku: string, in_places: int, everywhere: ?int, difference: ?int}>
     */
    public function compareWithTheWhole(string $provider, string $accountKey): array
    {
        $this->desks->mustBeOn($provider, $accountKey, 'reads_stock');
        $account = $this->desks->account($provider, $accountKey);
        $skus = CarrierGood::query()->ofAccount($provider, $accountKey)->where('state', CarrierGood::MATCHED)->orderBy('id')->pluck('sku');
        $sums = CarrierStockReading::query()->ofAccount($provider, $accountKey)->where('scope', CarrierStockReading::PLACE)->where('place_code', '<>', '')
            ->groupBy('sku')->selectRaw('sku, SUM(on_hand) as units')->pluck('units', 'sku');
        $compared = [];
        foreach ($skus->chunk(self::AT_A_TIME) as $chunk) {
            $askedAt = now();
            $whole = collect($this->desks->goods($provider)->stockEverywhere($account, $chunk->values()->all()))->keyBy('sku');
            foreach ($chunk as $sku) {
                $everywhere = $whole->get($sku)['on_hand'] ?? null;
                if ($everywhere !== null) {
                    $this->keep(new CarrierPlace(['provider' => $provider, 'account_key' => $accountKey]), placeCode: '', scope: CarrierStockReading::EVERYWHERE, row: $whole[$sku], askedAt: $askedAt);
                }
                $inPlaces = (int) ($sums[$sku] ?? 0);
                $compared[] = ['sku' => $sku, 'in_places' => $inPlaces, 'everywhere' => $everywhere, 'difference' => $everywhere === null ? null : $everywhere - $inPlaces];
            }
        }

        return $compared;
    }

    public function of(CarrierPlace $place, int $productId, string $variantKey = '', bool $forWriting = false): StandingOfAThing
    {
        $balance = InventoryLocationBalance::query()->where('location_id', $place->inventory_location_id)->where('product_id', $productId)->where('variant_key', $variantKey)
            ->when($forWriting, static fn ($query) => $query->lockForUpdate())->first();
        $readAt = $balance?->source_synced_at;
        $notHeldAnyMore = $this->promisesOfParcelsThatMoved($place, $productId, $variantKey)
            ->filter(static fn (array $promise): bool => $promise['left'] === null || ($readAt !== null && $promise['left']->lte($readAt)))->sum('units');

        return new StandingOfAThing(
            onHand: $balance?->quality === InventoryLocationBalance::CONFIRMED ? $balance->available : null,
            forecasted: $balance?->meta['forecasted'] ?? null,
            comingIn: $this->comingIn($place, $productId, $variantKey),
            reserved: $place->inventory_location_id === null ? 0
                : ($this->promises->heldOn((int) $place->inventory_location_id, $productId, $readAt, untilApplied: false, forWriting: $forWriting)[$variantKey] ?? 0) - $notHeldAnyMore,
            waitingForALook: $this->cameBack($place, $productId, $variantKey, [ReturnShipment::STATUS_AUTHORIZED, ReturnShipment::STATUS_IN_TRANSIT]),
            unfit: $this->cameBack($place, $productId, $variantKey, [ReturnShipment::STATUS_RECEIVED], since: $balance?->meta['unfit_taken_out_at'] ?? null)
                + $this->arrivedUnfit($place, $productId, $variantKey, since: $balance?->meta['unfit_taken_out_at'] ?? null),
            readAt: $readAt,
            isOld: $readAt === null || $readAt->lt(now()->subHours(self::OLD_AFTER_HOURS)),
        );
    }

    /** The unfit goods of a thing left the place, so they are not taken off its count any more. */
    public function unfitGoodsLeft(CarrierPlace $place, int $productId, string $variantKey): void
    {
        $balance = InventoryLocationBalance::query()->where('location_id', $place->inventory_location_id)->where('product_id', $productId)->where('variant_key', $variantKey)->first();
        $balance?->fill(['meta' => array_replace($balance->meta ?? [], ['unfit_taken_out_at' => now()->toDateTimeString()])])->save();
    }

    /** @return Collection<int, CarrierGood> */
    public function matched(CarrierPlace $place): Collection
    {
        return CarrierGood::query()->ofAccount($place->provider, $place->account_key)->where('state', CarrierGood::MATCHED)->orderBy('id')->get();
    }

    /** A promise follows its parcel: the units left the place when the parcel did, and are free again when it is cancelled before that. */
    public function followTheParcels(CarrierPlace $place, int $productId, string $variantKey): void
    {
        foreach ($this->promisesOfParcelsThatMoved($place, $productId, $variantKey) as $promise) {
            $promise['left'] !== null
                ? $this->promises->commit($promise['key'], at: $promise['left'])
                : $this->promises->release($promise['key'], reason: 'the_parcel_was_cancelled');
        }
    }

    /** @return BaseCollection<int, array{key: string, units: int, left: ?Carbon}> promises still standing whose parcel has gone out, with its hour, or was cancelled */
    private function promisesOfParcelsThatMoved(CarrierPlace $place, int $productId, string $variantKey): BaseCollection
    {
        $standing = InventoryReservation::query()->where('location_id', $place->inventory_location_id)->where('product_id', $productId)->where('variant_key', $variantKey)
            ->where('state', InventoryReservation::RESERVED)->where('reservation_key', 'like', 'carrier-place:%')->pluck('quantity', 'reservation_key');
        $parcels = $standing->isEmpty() ? collect() : DB::table('provider_fulfillments as parcels')->join('orders', 'orders.id', '=', 'parcels.order_id')
            ->whereIn('parcels.id', $standing->keys()->map(static fn (string $key): int => self::namedIn($key)['parcel'])->unique())
            ->get(['parcels.id', 'parcels.shipped_at', 'parcels.status', 'parcels.delivered_at', 'orders.order_status'])->keyBy('id');
        $cancelledLines = DB::table('provider_fulfillment_items')->whereIn('provider_fulfillment_id', $parcels->keys())->where('status', 'cancelled')->get(['provider_fulfillment_id', 'order_detail_id'])
            ->keyBy(static fn (object $line): string => $line->provider_fulfillment_id . ':' . $line->order_detail_id);

        return $standing->map(static function (int $units, string $key) use ($parcels, $cancelledLines): ?array {
            ['parcel' => $id, 'line' => $line] = self::namedIn($key);
            $parcel = $parcels->get($id);
            $left = $parcel?->shipped_at ?? $parcel?->delivered_at;
            $isCancelled = $parcel !== null && ($cancelledLines->has($id . ':' . $line) || $parcel->status === 'cancelled' || in_array($parcel->order_status, ['canceled', 'failed'], true));

            return $left === null && !$isCancelled ? null : ['key' => $key, 'units' => $units, 'left' => $left === null ? null : Carbon::parse($left)];
        })->filter()->values();
    }

    /** @return array{parcel: int, line: int} */
    private static function namedIn(string $key): array
    {
        [, , , $parcel, , $line] = explode(':', $key);

        return ['parcel' => (int) $parcel, 'line' => (int) $line];
    }

    private function comingIn(CarrierPlace $place, int $productId, string $variantKey): int
    {
        return (int) DB::table('carrier_goods_sent_lines as lines')->join('carrier_goods_sent as sent', 'sent.id', '=', 'lines.carrier_goods_sent_id')
            ->where('sent.carrier_place_id', $place->id)->where('sent.direction', CarrierGoodsSent::IN)->whereNull('sent.closed_at')->where('sent.state', StateOfAnAsk::Done->value)
            ->where('lines.product_id', $productId)->where('lines.variant_key', $variantKey)->sum('lines.units');
    }

    private function arrivedUnfit(CarrierPlace $place, int $productId, string $variantKey, ?string $since): int
    {
        return (int) DB::table('carrier_goods_sent_lines as lines')->join('carrier_goods_sent as sent', 'sent.id', '=', 'lines.carrier_goods_sent_id')
            ->where('sent.carrier_place_id', $place->id)->where('sent.direction', CarrierGoodsSent::IN)->whereNotNull('sent.closed_at')
            ->when($since !== null, static fn ($query) => $query->where('sent.closed_at', '>', $since))
            ->where('lines.product_id', $productId)->where('lines.variant_key', $variantKey)->sum('lines.units_unfit');
    }

    /** What was told and never answered is known again from what stands there now: the new count, or still the old one. Anything else a person settles. */
    private function settleWhatWasTold(CarrierPlace $place, CarrierGood $good, ?int $onHand, CarbonInterface $askedAt): void
    {
        $told = CarrierStockWrite::query()->where('carrier_place_id', $place->id)->where('product_id', $good->product_id)->where('variant_key', $good->variant_key)
            ->where('state', StateOfAnAsk::Unknown)->where('sent_at', '<', $askedAt)->first();
        $state = match (true) {
            $told === null || $onHand === null => null,
            $onHand === $told->units => StateOfAnAsk::Done,
            $onHand === $told->units_before => StateOfAnAsk::Refused,
            default => null,
        };
        if ($state !== null) {
            CarrierStockWrite::query()->whereKey($told->id)->where('state', StateOfAnAsk::Unknown)->update(['state' => $state, 'open_key' => null, 'settled_at' => now()]);
        }
    }

    /**
     * Units of orders that were sent from this place and are coming back to it. The company counts them as stock the moment they arrive; the shop sells
     * them again only when somebody has looked at them.
     *
     * @param list<string> $statuses
     */
    private function cameBack(CarrierPlace $place, int $productId, string $variantKey, array $statuses, ?string $since = null): int
    {
        if ($place->inventory_location_id === null || !Schema::hasTable('return_shipments')) {
            return 0;
        }

        // A line that went out in two parcels has two promises here, and what comes back of it is counted once.
        $lines = InventoryReservation::query()->where('location_id', $place->inventory_location_id)->where('product_id', $productId)->where('variant_key', $variantKey)
            ->where('reservation_key', 'like', 'carrier-place:' . $place->id . ':%')
            ->whereIn('order_id', DB::table('return_shipments')->select('order_id')->whereIn('status', $statuses))
            ->pluck('reservation_key')->map(static fn (string $key): int => self::namedIn($key)['line'])->unique();

        return $lines->isEmpty() ? 0 : (int) DB::table('return_shipments')->whereIn('order_details_id', $lines)->whereIn('status', $statuses)
            ->when($since !== null, static fn ($query) => $query->where('received_at', '>', $since))
            ->sum('qty');
    }

    /** @param array{sku: string, on_hand: ?int, forecasted: ?int} $row */
    private function keep(CarrierPlace $place, string $placeCode, string $scope, array $row, CarbonInterface $askedAt): bool
    {
        $name = ['provider' => $place->provider, 'account_key' => $place->account_key, 'scope' => $scope, 'place_code' => $placeCode, 'sku' => $row['sku']];

        return DB::transaction(static function () use ($name, $placeCode, $row, $askedAt): bool {
            CarrierStockReading::query()->insertOrIgnore($name + ['created_at' => now(), 'updated_at' => now()]);
            $reading = CarrierStockReading::query()->where($name)->lockForUpdate()->firstOrFail();
            // An answer that was asked for earlier and came later says what stood there then.
            if ($reading->read_at !== null && $reading->read_at->gt($askedAt)) {
                return false;
            }
            $reading->fill(['on_hand' => $row['on_hand'], 'forecasted' => $row['forecasted'], 'read_at' => $askedAt])->save();
            $placeCode === '' || self::rememberTheDay($name, $row['on_hand'], $askedAt);

            return true;
        });
    }

    /**
     * The last count of a day is what stood there that day; a count that makes no sense is none.
     *
     * @param array{provider: string, account_key: string, scope: string, place_code: string, sku: string} $name
     */
    private static function rememberTheDay(array $name, ?int $units, CarbonInterface $askedAt): void
    {
        if ($units === null || $units < 0 || !CarrierDesks::canShareStorage()) {
            return;
        }
        CarrierStockDay::query()->updateOrCreate(Arr::except($name, 'scope') + ['day' => $askedAt->toDateString()], ['units' => $units]);
    }

    /** @param array{sku: string, on_hand: ?int, forecasted: ?int} $row */
    private function putOnTheShelf(CarrierPlace $place, CarrierGood $good, array $row, CarbonInterface $askedAt): void
    {
        $isACount = $row['on_hand'] !== null && $row['on_hand'] >= 0;
        $name = ['location_id' => $place->inventory_location_id, 'sku' => $good->sku, 'variant_key' => $good->variant_key];
        $balance = InventoryLocationBalance::query()->firstOrNew($name);
        $balance->fill([
            'product_id' => $good->product_id, 'available' => $isACount ? $row['on_hand'] : null, 'total' => $row['on_hand'],
            'quality' => $isACount ? InventoryLocationBalance::CONFIRMED : InventoryLocationBalance::UNKNOWN, 'source_synced_at' => $askedAt,
            'meta' => array_replace($balance->meta ?? [], ['forecasted' => $row['forecasted']]),
        ])->save();
    }
}
