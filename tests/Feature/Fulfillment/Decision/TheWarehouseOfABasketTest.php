<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Enums\Fulfillment\WarehouseChoice;
use App\Services\Fulfillment\Decision\Data\DestinationAsked;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Parcels\GoodsLine;
use App\Services\Fulfillment\Decision\Parcels\PlaceOfGoods;
use App\Services\Fulfillment\Decision\Parcels\WhereGoodsLie;
use App\Services\Fulfillment\Decision\Warehouses\ChoiceOfAWarehouse;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\FulfillmentTestCase;

/** Goods that several warehouses hold leave from the one the owner's choice names, with the reason, and from none where that choice cannot tell two apart. */
class TheWarehouseOfABasketTest extends FulfillmentTestCase
{
    private const RIYADH = 1;

    private const JEDDAH = 2;

    private const KHARJ = 3;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['700007_create_warehouses_table', '700008_create_warehouse_stock_table'] as $table) {
            (require database_path("installation-tables/2026_08_09_{$table}.php"))->up();
        }
        (require database_path('migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php'))->up();
        (require database_path('migrations/2026_11_07_100000_create_address_master_tables.php'))->up();
        $towns = [self::RIYADH => [24.71, 46.68], self::JEDDAH => [21.49, 39.19], self::KHARJ => [24.15, 47.31]];
        foreach ($towns as $id => [$latitude, $longitude]) {
            DB::table('address_cities')->insert([
                'id' => $id, 'region_id' => 1, 'name_ar' => 'م' . $id, 'name_en' => 'C' . $id, 'normalized_ar' => 'م' . $id, 'normalized_en' => 'c' . $id, 'latitude' => $latitude, 'longitude' => $longitude,
            ]);
        }
    }

    public function test_not_decided_is_as_it_was_and_asks_nothing_more(): void
    {
        $this->warehouse(1, [7 => 9], self::RIYADH);
        $this->warehouse(2, [7 => 9], self::JEDDAH);

        $place = $this->places([7 => 1])[7];

        $this->assertNull($place->warehouseId);
        $this->assertNull($place->why);
        $this->assertSame('SA', $place->from);
    }

    public function test_the_nearest_to_the_customer_is_taken_out_of_those_that_have_enough(): void
    {
        $this->choose(WarehouseChoice::NearestToTheCustomer);
        $this->warehouse(1, [7 => 1], self::RIYADH);
        $this->warehouse(2, [7 => 9], self::JEDDAH);
        $this->warehouse(3, [7 => 9], self::KHARJ);

        $this->assertTaken(1, 'this_warehouse_is_the_nearest_to_the_customer', $this->places([7 => 1])[7]);
        $this->assertTaken(3, 'this_warehouse_is_the_nearest_to_the_customer', $this->places([7 => 5])[7]);
        $this->assertTaken(null, 'nobody_knows_where_the_address_lies', $this->places([7 => 1], city: null)[7]);
    }

    public function test_a_warehouse_without_a_place_or_as_near_as_another_is_not_guessed(): void
    {
        $this->choose(WarehouseChoice::NearestToTheCustomer);
        $this->warehouse(1, [7 => 9], self::KHARJ);
        $this->warehouse(2, [7 => 9], self::KHARJ);
        $this->assertTaken(null, 'two_warehouses_are_as_near', $this->places([7 => 1])[7]);

        $this->warehouse(3, [7 => 9], null);
        $this->assertTaken(null, 'nobody_knows_where_this_warehouse_stands', $this->places([7 => 1])[7]);
    }

    public function test_the_one_that_holds_all_the_goods_sends_them_together(): void
    {
        $this->choose(WarehouseChoice::HoldsAllTheGoods);
        $this->warehouse(1, [7 => 9], self::RIYADH);
        $this->warehouse(2, [7 => 9, 8 => 9], self::JEDDAH);

        $places = $this->places([7 => 1, 8 => 1]);
        $this->assertTaken(2, 'this_warehouse_holds_all_the_goods', $places[7]);
        $this->assertSame(2, $places[8]->warehouseId);

        $this->assertTaken(null, 'several_warehouses_hold_all_the_goods', $this->places([7 => 1])[7]);
        $this->warehouse(3, [9 => 9], self::KHARJ);
        $this->assertTaken(null, 'no_warehouse_holds_all_the_goods', $this->places([7 => 1, 9 => 1])[7]);
    }

    public function test_the_same_product_in_two_lines_needs_its_units_twice(): void
    {
        $this->choose(WarehouseChoice::InTheOwnersOrder, [1, 2]);
        $this->warehouse(1, [7 => 5], self::RIYADH);
        $this->warehouse(2, [7 => 9], self::JEDDAH);
        $lines = collect([$this->line(1, 7, 4), $this->line(2, 7, 4)]);

        foreach (app(WhereGoodsLie::class)->of($lines, new DestinationAsked(country: 'SA')) as $place) {
            $this->assertTaken(2, 'this_warehouse_alone_has_all_that_is_ordered_of_it', $place);
        }
    }

    public function test_the_order_of_the_owner_counts_and_another_market_keeps_its_own(): void
    {
        $this->warehouse(1, [7 => 9], self::RIYADH);
        $this->warehouse(2, [7 => 9], self::JEDDAH);
        $this->warehouse(3, [7 => 9], self::KHARJ);
        $this->choose(WarehouseChoice::InTheOwnersOrder, [2, 1]);

        $this->assertTaken(2, 'this_warehouse_is_the_first_of_your_order_that_holds_it', $this->places([7 => 1])[7]);

        DB::table('warehouse_stock')->where('warehouse_id', 2)->delete();
        $this->assertTaken(1, 'this_warehouse_is_the_first_of_your_order_that_holds_it', $this->places([7 => 1])[7]);

        $ofAnother = app(WhereGoodsLie::class)->of(collect([$this->line(1, 7, 1, market: 'EG')]), new DestinationAsked(country: 'EG'))[1];
        $this->assertNull($ofAnother->warehouseId);
        $this->assertNull($ofAnother->why);
    }

    public function test_why_is_kept_with_the_place(): void
    {
        $this->choose(WarehouseChoice::InTheOwnersOrder, [1]);
        $this->warehouse(1, [7 => 9], self::RIYADH);
        $this->warehouse(2, [7 => 9], self::JEDDAH);
        $place = $this->places([7 => 1])[7];

        $this->assertEquals($place, PlaceOfGoods::fromArray(json_decode(json_encode($place->toArray()), true)));
    }

    public function test_an_order_that_names_nothing_or_what_is_not_there_is_refused(): void
    {
        foreach ([[], [99]] as $order) {
            try {
                $this->choose(WarehouseChoice::InTheOwnersOrder, $order);
                $this->fail('it names no warehouse of the shop');
            } catch (NotAllowed) {
                $this->assertSame(WarehouseChoice::NotDecided, app(ChoiceOfAWarehouse::class)->of('SA')['choice']);
            }
        }
    }

    /** @param list<int> $order */
    private function choose(WarehouseChoice $choice, array $order = []): void
    {
        foreach ($order === [99] ? [] : $order as $id) {
            DB::table('warehouses')->insertOrIgnore(['id' => $id, 'name' => 'W' . $id]);
        }
        app(ChoiceOfAWarehouse::class)->write('SA', $choice, $order);
    }

    /** @param array<int, int> $quantities by product @return array<int, PlaceOfGoods> by product */
    private function places(array $quantities, ?int $city = self::RIYADH): array
    {
        $lines = collect($quantities)->map(fn (int $quantity, int $product): GoodsLine => $this->line($product, $product, $quantity));

        return app(WhereGoodsLie::class)->of($lines->values(), new DestinationAsked(country: 'SA', cityId: $city));
    }

    private function line(int $id, int $product, int $quantity, string $market = 'SA'): GoodsLine
    {
        return new GoodsLine(
            id: $id, group: 'g', product: (object) ['id' => $product, 'storefront_country' => $market], quantity: $quantity, sellerId: 0, holder: null, accountId: null, isPlaced: false, stored: 1.0,
        );
    }

    /** @param array<int, int> $holds quantity by product */
    private function warehouse(int $id, array $holds, ?int $city): void
    {
        DB::table('warehouses')->updateOrInsert(['id' => $id], ['name' => 'W' . $id, 'country_code' => 'SA', 'city_id' => $city, 'status' => 'active']);
        foreach ($holds as $product => $quantity) {
            DB::table('warehouse_stock')->insert(['warehouse_id' => $id, 'product_id' => $product, 'quantity' => $quantity]);
        }
    }

    private function assertTaken(?int $warehouse, string $why, PlaceOfGoods $place): void
    {
        $this->assertSame([$warehouse, $why], [$place->warehouseId, $place->why?->key]);
    }
}
