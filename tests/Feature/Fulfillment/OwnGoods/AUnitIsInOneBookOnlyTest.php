<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectParcel;
use App\Models\DirectParcelUnit;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Providers\Direct\DirectSchema;
use App\Services\Fulfillment\Providers\Direct\DirectUnits;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fulfillment\OpensDirectAccounts;

/** OTO, Aramex with Mylerz, and every other company each write their parcels down in a book; what one holds is not free in another. */
class AUnitIsInOneBookOnlyTest extends OwnGoodsTestCase
{
    use OpensDirectAccounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directTables();
        DirectSchema::flush();
    }

    protected function tearDown(): void
    {
        DirectSchema::flush();
        parent::tearDown();
    }

    public function test_what_aramex_holds_is_not_free_for_another_company_and_its_cash_is_not_asked_again(): void
    {
        $order = $this->orderOf([1 => [1, 600.0], 2 => [1, 400.0]], overrides: $this->partPaid());
        $held = $this->heldByAramex($order, product: 1, worth: 600, cash: 420);
        $swift = $this->carrierAccount();

        $this->assertNotDone(fn () => $this->direct($order, $swift, [1 => 1]));
        $this->assertNotDone(fn () => $this->direct($order, $swift, [2 => 1]));
        config(['fulfillment.cod.allow_mixed' => true]);
        $this->assertSame(280.0, (float) $this->direct($order, $swift, [2 => 1])->cod_amount);

        $held->forceFill(['status' => FulfillmentStatus::Cancelled])->save();
        $this->assertSame(1, app(UnitsOfAnOrder::class)->linesOf($order)->first()->left, 'a cancelled parcel gives its units back');
    }

    public function test_what_another_company_holds_is_not_free_for_aramex(): void
    {
        $order = $this->orderOf([1 => [2, 100.0]]);
        $this->direct($order, $this->carrierAccount(), [1 => 1]);

        $this->assertSame([1, 1], [app(DirectUnits::class)->linesOf($order)->first()->left, app(UnitsOfAnOrder::class)->linesOf($order)->first()->left]);
    }

    private function heldByAramex(Order $order, int $product, float $worth, float $cash): ProviderFulfillment
    {
        $account = $this->aramexAccount(open: self::everythingOfAramex(), settings: ['cod_verified' => true], roads: ['SA:SA'])->config;
        $shipment = app(FulfillmentRouter::class)->parcelOfOwnGoods($order, $account->provider, $account, 'made up', null);
        $shipment->forceFill(['status' => FulfillmentStatus::Submitted, 'cod_amount' => $cash, 'total_amount' => $worth])->save();
        $parcel = DirectParcel::query()->forceCreate([
            'provider_fulfillment_id' => $shipment->id, 'order_id' => $order->id, 'channel' => DirectParcel::DIRECT, 'provider' => 'aramex', 'account_id' => $account->accountId, 'environment' => 'test',
            'carrier' => 'aramex', 'reference' => 'AX-1', 'place_code' => 'MAIN', 'origin_country' => 'SA', 'destination_country' => 'SA', 'city_word' => 'Riyadh', 'weight_kg' => 1,
        ]);
        DirectParcelUnit::query()->forceCreate([
            'direct_parcel_id' => $parcel->id, 'provider_fulfillment_id' => $shipment->id, 'order_id' => $order->id, 'product_id' => $product, 'quantity' => 1, 'sku' => 'SKU', 'title' => 'made up', 'line_total' => $worth,
            'order_detail_id' => DB::table('order_details')->where('order_id', $order->id)->where('product_id', $product)->value('id'),
        ]);

        return $shipment;
    }
}
