<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The tables of running come and go without touching what stood before them, and what ran before runs without them. */
class TheUpgradeGoesBackTest extends OwnGoodsTestCase
{
    private const TABLES = [
        'carrier_parcels', 'carrier_parcel_units', 'carrier_goods_clearances', 'carrier_parcel_steps', 'carrier_returned_units',
        'stock_place_rules', 'carrier_statements', 'carrier_statement_lines', 'carrier_transfer_parts',
    ];

    public function test_down_and_up_again_leaves_the_orders_and_the_shipments_as_they_were(): void
    {
        $this->release($this->direct($this->orderOf([1 => [1, 100.0]]), $this->runningAccount()));
        $before = [DB::table('orders')->get()->toJson(), DB::table('provider_fulfillments')->get()->toJson()];
        $files = glob(database_path('migrations/2027_09_14_*.php'));

        foreach (array_reverse($files) as $file) {
            (require $file)->down();
        }
        $this->assertSame([], array_filter(self::TABLES, Schema::hasTable(...)));
        $this->assertFalse(Schema::hasColumn('carrier_desks', 'makes_parcels'));
        $this->assertSame($before, [DB::table('orders')->get()->toJson(), DB::table('provider_fulfillments')->get()->toJson()]);

        foreach ([...$files, ...$files] as $file) {
            (require $file)->up();
        }
        $this->assertSame(self::TABLES, array_filter(self::TABLES, Schema::hasTable(...)));
        $this->assertTrue(Schema::hasColumn('carrier_desks', 'makes_parcels'));
    }

    public function test_without_the_tables_a_booked_parcel_is_still_followed(): void
    {
        $parcel = $this->release($this->direct($this->orderOf([1 => [1, 100.0]]), $this->runningAccount()));
        foreach (array_reverse(glob(database_path('migrations/2027_09_14_*.php'))) as $file) {
            (require $file)->down();
        }
        CarrierParcelSchema::flush();

        $this->release($parcel);

        $this->assertSame([FulfillmentStatus::Submitted, 1], [$parcel->refresh()->status, ProviderFulfillment::count()]);
    }
}
