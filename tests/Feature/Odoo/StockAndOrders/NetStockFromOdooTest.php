<?php

namespace Tests\Feature\Odoo\StockAndOrders;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\KeptBy;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Models\InventoryLocation;
use App\Models\InventoryLocationBalance;
use App\Models\SalesChannelAccount;
use App\Services\Fulfillment\StorefrontStockRefresher;
use App\Services\Marketplace\InventoryService;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\StockAndOrders\Stock\MovesFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\OdooKeptMoving;
use App\Services\Odoo\StockAndOrders\Stock\PlaceRefused;
use App\Services\Odoo\StockAndOrders\Stock\QuantsFromOdoo;
use App\Services\Odoo\StockAndOrders\Stock\StockPlaceDesk;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\SalesChannels\Inventory\PoolNet;
use App\Services\SalesChannels\Inventory\StockAvailability;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Feature\Odoo\StockAndOrders\Support\SharesStockWithOdoo;
use Tests\TestCase;

class NetStockFromOdooTest extends TestCase
{
    use SharesStockWithOdoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shareStockWithOdoo();
    }

    public function test_ten_on_the_shelf_and_two_sold_is_eight_before_and_after_odoo_counted_them_however_often_it_says_so(): void
    {
        $place = $this->openPlace();
        $this->sell(orderId: 100, units: 2);

        $this->hear($place);
        $this->assertSame(8, $this->inTheStore(), 'Odoo says ten and does not know of the order yet');

        [$sale] = $this->sellInOdoo(units: 2, of: Refs::order(100));
        $quant = $this->odoo->first('stock.quant');
        for ($time = 1; $time <= 10; $time++) {
            app(QuantsFromOdoo::class)->take($this->scope, $this->odoo->seen($this->scope, 'stock.quant', $quant));
            $this->assertSame(8, $this->inTheStore(), 'time ' . $time);
        }
        $this->assertSame(8, InventoryLocationBalance::where('product_id', self::PRODUCT)->value('available'));
        $this->assertSame(1, DB::table('odoo_counted_units')->count());

        $this->odoo->validate(picking: $this->odoo->first('stock.picking'));
        $this->hear($place);
        $this->assertSame(8, $this->inTheStore(), 'the goods left');
        $this->assertSame(1, (int) DB::table('odoo_counted_units')->value('has_left'));

        $this->hear($place);
        $this->assertSame(8, $this->inTheStore(), 'a sale that left is not asked about again and still not taken off again');
        $this->assertNotNull($sale);
    }

    public function test_the_engine_brings_each_change_of_a_shelf_and_a_sale_placed_while_it_reads_is_not_lost(): void
    {
        $this->openPlace();
        app(HearingRun::class)->run(evenIfNotDue: true);
        foreach ([7, 10, 7] as $units) {
            $this->odoo->put('stock.quant', ['quantity' => $units], $this->odoo->first('stock.quant'));
            app(HearingRun::class)->run(evenIfNotDue: true);
            $this->assertSame($units, $this->inTheStore());
        }

        $this->odoo->put('stock.quant', ['quantity' => 6], $this->odoo->first('stock.quant'));
        $this->odoo->meanwhile = function (string $model): void {
            if ($model === 'stock.move' && !DB::table('orders')->where('id', 100)->exists()) {
                $this->sell(orderId: 100, units: 2);
            }
        };
        app(HearingRun::class)->run(evenIfNotDue: true);
        $this->assertSame(4, $this->inTheStore());
    }

    public function test_an_order_placed_after_the_figure_was_read_comes_off_it(): void
    {
        $place = $this->openPlace();
        $this->sell(orderId: 100, units: 2);
        $this->sellInOdoo(units: 2, of: Refs::order(100));
        $this->hear($place);
        $this->sell(orderId: 101, units: 3);

        $this->hear($place);

        $this->assertSame(5, $this->inTheStore());
    }

    public function test_units_odoo_could_only_promise_in_part_are_taken_off_once_each(): void
    {
        $this->odoo->put('stock.quant', ['quantity' => 3], $this->odoo->first('stock.quant'));
        DB::table('products')->update(['current_stock' => 3]);
        $place = $this->openPlace();
        $this->sellInOdoo(units: 2);    // of somebody else in Odoo
        $this->sell(orderId: 100, units: 2);
        $this->sellInOdoo(units: 2, of: Refs::order(100));

        $this->hear($place);

        $this->assertSame(0, $this->inTheStore());
        $this->assertSame(1, (int) DB::table('odoo_counted_units')->value('units'));
    }

    public function test_what_somebody_else_sold_and_odoo_did_not_reserve_is_owed(): void
    {
        $place = $this->openPlace();
        [, $picking] = $this->sellInOdoo(units: 4);
        $move = $this->odoo->first('stock.move');
        $this->odoo->records['stock.move.line'] = [];
        $this->odoo->put('stock.quant', ['reserved_quantity' => 0], $this->odoo->first('stock.quant'));
        $this->odoo->put('stock.move', ['state' => 'confirmed', 'quantity' => 0], $move);

        $this->hear($place);

        $this->assertSame(6, $this->inTheStore());
        $this->assertNotNull($picking);
    }

    public function test_damaged_expired_and_anothers_goods_are_not_sold_and_their_lots_are_shown(): void
    {
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::DAMAGED, units: 5);
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: 4, more: ['lot_id' => 70, 'expiration_date' => '2026-11-20 00:00:00']);
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: 6, more: ['lot_id' => 71, 'expiration_date' => '2027-11-20 00:00:00']);
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: 7, more: ['owner_id' => 9]);

        $this->openPlace(['shelf_life_days' => 30]);

        $this->assertSame(16, $this->inTheStore());
        $balance = InventoryLocationBalance::where('product_id', self::PRODUCT)->first();
        $this->assertSame([16, 11], [$balance->available, $balance->unfulfillable]);
        $this->assertSame([['Named 70', false], ['Named 71', true]], array_map(static fn (array $lot): array => [$lot['lot'], $lot['is_fit']], $balance->meta['lots']));
    }

    public function test_an_empty_answer_without_evidence_leaves_the_figure_and_the_last_unit_gone_makes_nothing(): void
    {
        $place = $this->openPlace();
        $quants = $this->odoo->records['stock.quant'];

        $this->odoo->records['stock.quant'] = [];
        $this->assertSame(1, $this->hear($place)['no_evidence']);
        $this->assertSame(10, $this->inTheStore());

        $this->odoo->records['stock.quant'] = $quants;
        [, $picking] = $this->sellInOdoo(units: 10);
        $this->odoo->validate(picking: $picking);
        $this->assertSame([self::CUSTOMERS], array_column($this->odoo->records['stock.quant'], 'location_id'));
        $move = $this->odoo->first('stock.move');
        $this->assertSame(InboundResult::Updated, app(MovesFromOdoo::class)->take($this->scope, $this->odoo->seen($this->scope, 'stock.move', $move)));
        $this->assertSame(0, $this->inTheStore());
    }

    public function test_a_figure_that_moves_while_it_is_read_is_not_taken(): void
    {
        $place = $this->openPlace();
        $line = $this->odoo->put('stock.move.line', ['move_id' => 1, 'picking_id' => false, 'product_id' => self::REMOTE_PRODUCT, 'quantity_product_uom' => 1, 'lot_id' => false, 'location_id' => self::STOCK, 'location_dest_id' => self::CUSTOMERS, 'state' => 'assigned', 'quant' => null]);
        $this->odoo->meanwhile = function (string $model) use ($line): void {
            if ($model === 'stock.quant') {
                $this->odoo->put('stock.move.line', ['quantity_product_uom' => $this->odoo->records['stock.move.line'][$line]['quantity_product_uom'] + 1], $line);
            }
        };

        $this->assertSame(1, $this->hear($place)['moving']);
        $this->assertSame(10, $this->inTheStore());
        $this->expectException(OdooKeptMoving::class);
        app(QuantsFromOdoo::class)->take($this->scope, $this->odoo->seen($this->scope, 'stock.quant', $this->odoo->first('stock.quant')));
    }

    public function test_a_figure_that_grew_too_old_is_not_sold_from_and_comes_back_when_odoo_does(): void
    {
        $this->openPlace();
        $shapes = $this->odoo->shapes;
        $this->odoo->shapes = [];
        $this->travel(61)->minutes();

        $this->artisan('odoo:read-stock')->assertSuccessful();
        $this->assertSame(0, $this->inTheStore());
        $this->assertSame(10, InventoryLocationBalance::where('product_id', self::PRODUCT)->value('available'), 'what was heard is kept');

        $this->odoo->shapes = $shapes;
        $this->artisan('odoo:read-stock')->assertSuccessful();
        $this->assertSame(10, $this->inTheStore());
    }

    public function test_an_older_record_after_a_newer_figure_asks_nothing(): void
    {
        $this->openPlace();
        $quant = $this->odoo->first('stock.quant');
        $late = $this->odoo->seen($this->scope, 'stock.quant', $quant);
        $this->odoo->put('stock.quant', ['quantity' => 12], $quant);
        app(QuantsFromOdoo::class)->take($this->scope, $this->odoo->seen($this->scope, 'stock.quant', $quant));
        $reads = $this->odoo->countCalls('search_read');

        $this->assertSame(InboundResult::Unchanged, app(QuantsFromOdoo::class)->take($this->scope, $late));
        $this->assertSame($reads, $this->odoo->countCalls('search_read'));
        $this->assertSame(12, $this->inTheStore());
    }

    public function test_an_order_of_a_marketplace_is_taken_off_once_for_the_store_and_for_the_marketplaces(): void
    {
        $place = $this->openPlace();
        $location = InventoryLocation::find($place->location_id);
        $account = $this->trendyolAccount();
        $this->stockListing($account, self::PRODUCT, $location, 'T-1');
        $mapping = $this->ingestOrder($account, 'TY-1', 'T-1', 2);

        $this->hear($place);
        $this->assertSame(8, $this->inTheStore());
        $this->assertSame(8, app(PoolNet::class)->for($location, self::PRODUCT)->net());

        $this->sellInOdoo(units: 2, of: Refs::channelOrder($mapping->id));
        $this->hear($place);
        $this->assertSame(8, $this->inTheStore());
        $this->assertSame(8, app(PoolNet::class)->for($location, self::PRODUCT)->net());

        // Shipped at the marketplace, and Odoo still holds the units: they stay counted once whatever the time says.
        $this->ingestOrder($account, 'TY-1', 'T-1', 2, updatedAt: '2026-11-10 11:00:00', status: ChannelOrderStatus::Shipped);
        $this->travel(5)->minutes();
        $this->hear($place);
        $this->assertSame(8, app(PoolNet::class)->for($location, self::PRODUCT)->net());
    }

    public function test_each_variant_has_its_own_figure_and_the_total_is_their_sum(): void
    {
        $this->storeProduct(60, provider: null, stock: 3, variation: json_encode([['type' => 'S', 'price' => 10, 'qty' => 1], ['type' => 'M', 'price' => 10, 'qty' => 2]]));
        $this->tieProduct(60, 601, 'S');
        $this->tieProduct(60, 602, 'M');
        $this->odoo->quant(product: 601, location: self::STOCK, units: 4);
        $this->odoo->quant(product: 602, location: self::STOCK, units: 5);

        $place = $this->openPlace();
        $this->sell(orderId: 100, units: 1, productId: 60, variant: 'M');
        $this->hear($place);

        $this->assertSame(8, $this->inTheStore(60));
        $this->assertSame([4, 4], array_column(json_decode(DB::table('products')->where('id', 60)->value('variation'), true), 'qty'));
    }

    public function test_orders_that_were_on_the_shelf_at_the_opening_come_off_and_older_ones_do_not(): void
    {
        $this->sell(orderId: 90, units: 1);
        $this->sell(orderId: 91, units: 2);
        DB::table('orders')->where('id', 91)->update(['order_status' => 'delivered']);
        $this->travel(1)->days();

        $this->openPlace();

        $this->assertSame(9, $this->inTheStore());
    }

    public function test_nobody_types_a_number_odoo_keeps_and_closing_gives_the_shelf_back(): void
    {
        $location = $this->ownLocation();
        InventoryLocationBalance::create(['location_id' => $location->id, 'product_id' => self::PRODUCT, 'variant_key' => '', 'sku' => 'SKU50', 'available' => 7, 'quality' => StockAvailability::MANUAL, 'source_synced_at' => now()]);
        $place = $this->openPlace();
        $this->assertSame(['ok' => false, 'reason' => 'stock_is_set_by_the_warehouse_sync'], app(InventoryService::class)->adjust(productId: self::PRODUCT, delta: 5, reason: 'count'));

        app(StockPlaceDesk::class)->close($place);

        $this->assertSame([7, 'manual', InventoryLocation::TRUTH_MANUAL], [...array_values(InventoryLocationBalance::first()->only(['available', 'quality'])), $location->fresh()->source_of_truth]);
        $this->assertTrue(app(InventoryService::class)->adjust(productId: self::PRODUCT, delta: 5, reason: 'count')['ok']);
    }

    public function test_a_place_opens_only_with_every_owner_named_and_one_shelf_for_each_location(): void
    {
        foreach ([
            'say_first_that_odoo_keeps_this_balance' => ['balance_owner' => KeptBy::Undecided],
            'name_who_does_each_stage_first' => ['shipping_owner' => KeptBy::Undecided],
            'say_first_how_old_a_balance_may_be' => ['longest_age_minutes' => null],
        ] as $why => $values) {
            $this->assertRefused($why, fn () => $this->openPlace($values));
        }
        $this->assertRefused('this_shelf_is_counted_by_a_provider_or_a_marketplace', fn () => $this->openPlace(locationId: $this->torodLocation()->id));
        $this->openPlace();

        $second = InventoryLocation::create(['code' => 'second', 'name' => 'Second', 'type' => InventoryLocation::TYPE_OWN, 'source_of_truth' => InventoryLocation::TRUTH_MANUAL, 'storefront_sellable' => false, 'is_active' => true]);
        $other = $this->openOdooScope(account: SalesChannelAccount::find($this->scope->accountId), channel: 'other');
        $this->setOdooPolicy($other, OdooDomain::Stock, SyncDirection::Both);
        $this->tieProduct(self::PRODUCT, self::REMOTE_PRODUCT, scope: $other);
        $this->assertRefused('another_shelf_sells_from_this_location_of_odoo', fn () => $this->openPlace(['scope_id' => $other->id], locationId: $second->id));
    }

    public function test_a_shop_that_opened_nothing_asks_odoo_nothing_and_writes_nothing(): void
    {
        $this->sell(orderId: 100, units: 2);
        $calls = count($this->odoo->calls);

        $this->artisan('odoo:read-stock')->assertSuccessful();
        app(StorefrontStockRefresher::class)->writeFor([self::PRODUCT]);

        $this->assertSame([0, 8], [count($this->odoo->calls) - $calls, $this->inTheStore()]);
        foreach (['odoo_stock_places', 'odoo_counted_units', 'odoo_deliveries', 'odoo_set_aside', 'odoo_stock_holds'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
    }

    public function test_a_cut_while_a_figure_is_written_leaves_the_earlier_figure_with_its_own_evidence(): void
    {
        $place = $this->openPlace();
        $this->sell(orderId: 100, units: 2);
        $this->sellInOdoo(units: 2, of: Refs::order(100));
        $isCut = true;
        DB::listen(static function ($query) use (&$isCut): void {
            if ($isCut && preg_match('/^insert into .odoo_counted_units./', $query->sql) === 1) {
                throw new RuntimeException('the line went dead');
            }
        });

        try {
            $this->hear($place);
            $this->fail('It was not cut.');
        } catch (RuntimeException $cut) {
            $this->assertStringContainsString('the line went dead', $cut->getMessage());
        }
        $isCut = false;
        $this->assertSame([10, 0, 8], [InventoryLocationBalance::first()->available, DB::table('odoo_counted_units')->count(), $this->inTheStore()]);

        $this->hear($place);
        $this->assertSame([8, 1, 8], [InventoryLocationBalance::first()->available, DB::table('odoo_counted_units')->count(), $this->inTheStore()]);
    }

    public function test_an_order_cancelled_before_odoo_had_it_is_taken_off_no_longer(): void
    {
        $place = $this->openPlace();
        $this->sell(orderId: 100, units: 2);
        $this->hear($place);
        $this->assertSame(8, $this->inTheStore());

        DB::table('order_details')->update(['is_stock_decreased' => 0]);
        $this->hear($place);
        $this->odoo->quant(product: self::REMOTE_PRODUCT, location: self::STOCK, units: 1);
        $this->hear($place);
        $this->assertSame(InventoryLocationBalance::first()->available, $this->inTheStore());
    }

    public function test_an_answer_asked_for_earlier_does_not_write_over_a_later_one(): void
    {
        $place = $this->openPlace();
        InventoryLocationBalance::query()->update(['available' => 7, 'source_synced_at' => now()->addSeconds(5)]);
        $this->hear($place);
        $this->assertSame(7, InventoryLocationBalance::first()->available);

        $this->travel(6)->seconds();
        $this->hear($place);
        $this->assertSame(10, InventoryLocationBalance::first()->available);
    }

    private function assertRefused(string $why, callable $opening): void
    {
        try {
            $opening();
            $this->fail('It was opened: ' . $why);
        } catch (PlaceRefused $refused) {
            $this->assertSame($why, $refused->getMessage());
        }
    }
}
