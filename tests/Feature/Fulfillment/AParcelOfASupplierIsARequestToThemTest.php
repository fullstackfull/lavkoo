<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\BusinessSetting;
use App\Models\DirectOrder;
use App\Models\ProviderFulfillment;
use App\Models\SupplierClaim;
use App\Services\DirectSupply\SupplyAgreements;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsPlatformProcurementSchema;
use Tests\Support\BuildsSalesChannelSchema;

/** A parcel that the service of a supplier took on is written down as the request to that supplier, once, and never sent by two sides. */
class AParcelOfASupplierIsARequestToThemTest extends FulfillmentTestCase
{
    use BuildsPlatformProcurementSchema;
    use BuildsSalesChannelSchema;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['suppliers', 'purchase_orders', 'purchase_order_items', 'stock_movements', 'warehouses', 'warehouse_stock', 'product_batches'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->runSalesChannelMigrations();
        $this->buildPlatformProcurementSchema();
        (require database_path('migrations/2027_07_05_100000_create_goods_sent_by_the_supplier.php'))->up();
        $this->enableProvider(ProviderCode::M5azn);
        $this->enableProvider(ProviderCode::TorodPoint);
    }

    private function turnOn(string ...$switches): void
    {
        foreach ($switches as $switch) {
            BusinessSetting::updateOrCreate(['type' => $switch], ['value' => '1']);
        }
        clearWebConfigCacheKeys();
    }

    private function agreement(string $sentBy = 'shop'): int
    {
        $supplier = $this->supplier('The one behind the service');
        $agreements = app(SupplyAgreements::class);
        $agreements->approve($agreements->draft(['supplier_id' => $supplier->id, 'provider_code' => 'm5azn', 'role' => 'buys_and_sells', 'starts_on' => '2020-01-01', 'request_sent_by' => $sentBy], adminId: 1), adminId: 2);

        return $supplier->id;
    }

    private function parcel(): ProviderFulfillment
    {
        $this->makeOrder(100);
        $this->addLine(100, 1, 1, 40, ProviderCode::M5azn);
        $this->addLine(100, 2, 1, 35, ProviderCode::TorodPoint);
        app(FulfillmentRouter::class)->route(100);

        return $this->fulfillmentFor(100, ProviderCode::M5azn);
    }

    public function test_the_parcel_writes_the_request_its_number_and_the_way_of_the_goods(): void
    {
        $this->turnOn(SupplySwitches::SOURCES, SupplySwitches::PARCELS);
        $supplierId = $this->agreement();
        $parcel = $this->parcel();
        $this->assertSame(0, DirectOrder::query()->count(), 'A parcel nobody sent yet is no request.');
        $this->m5azn->submitQueue = [SubmissionResult::accepted('MZ-9', trackingNumber: 'TRK1')];
        app(ProviderOrderDispatcher::class)->dispatch($parcel->id);
        app(ProviderOrderDispatcher::class)->dispatch($this->fulfillmentFor(100, ProviderCode::TorodPoint)->id);

        $order = DirectOrder::query()->sole();
        $this->assertSame([$supplierId, 'accepted', 'MZ-9', $parcel->id], [$order->supplier_id, $order->state, $order->supplier_order_number, $order->provider_fulfillment_id]);
        $this->assertSame(1, $order->lines()->count(), 'Only what was in that parcel; the other one is of our own goods.');

        foreach ([FulfillmentStatus::InTransit, FulfillmentStatus::InTransit, FulfillmentStatus::Delivered, FulfillmentStatus::Returned] as $status) {
            $parcel->fresh()->forceFill(['status' => $status, 'delivered_at' => $status === FulfillmentStatus::InTransit ? null : now()])->save();
        }
        $this->assertSame(['shipped', 'delivered', 'returned'], DB::table('direct_deliveries')->orderBy('id')->pluck('kind')->all());
        $this->assertSame('returned', SupplierClaim::query()->sole()->reason);
        $this->assertSame(0, DB::table('stock_movements')->count());
    }

    public function test_where_odoo_asks_the_supplier_nothing_is_sent_from_here_even_by_hand(): void
    {
        $this->turnOn(SupplySwitches::SOURCES, SupplySwitches::PARCELS, SupplySwitches::ODOO_SENDS);
        $this->agreement(sentBy: 'odoo');
        $parcel = $this->parcel();
        app(ProviderOrderDispatcher::class)->dispatch($parcel->id);
        app(ProviderOrderDispatcher::class)->dispatch($parcel->id, manual: true);

        $this->assertSame([], $this->m5azn->calls);
        $this->assertSame([FulfillmentStatus::Held, HoldReason::ODOO_SENDS_THE_REQUEST], [$parcel->fresh()->status, $parcel->fresh()->hold_reason]);
        app(ProviderOrderDispatcher::class)->dispatch($this->fulfillmentFor(100, ProviderCode::TorodPoint)->id);
        $this->assertCount(1, $this->torod->calls, 'The parcel of our own goods goes as it always did.');
    }

    public function test_off_the_parcel_goes_as_it_did_and_nothing_is_written(): void
    {
        $parcel = $this->parcel();
        app(ProviderOrderDispatcher::class)->dispatch($parcel->id);

        $this->assertSame(FulfillmentStatus::Submitted, $parcel->fresh()->status);
        $this->assertSame([0, 0], [DirectOrder::query()->count(), DB::table('supply_sources')->count()]);
    }
}
