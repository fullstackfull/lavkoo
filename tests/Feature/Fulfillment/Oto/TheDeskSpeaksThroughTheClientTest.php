<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Models\CarrierMoneyLine;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\CountsToldToACarrier;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Depots\GoodsOfACarrier;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\Fulfillment\Depots\StockInPlaces;
use App\Services\Fulfillment\Depots\StockPlaces;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class TheDeskSpeaksThroughTheClientTest extends OtoTestCase
{
    public function test_goods_stock_and_money_go_through_the_accounts_tokens_and_switches(): void
    {
        foreach ([database_path('migrations/2026_11_07_100200_create_inventory_and_routing_tables.php'), ...glob(database_path('migrations/2027_09_05_*.php'))] as $file) {
            (require $file)->up();
        }
        DB::table('products')->insert(['id' => 1, 'name' => 'Product 1', 'code' => 'SKU1', 'added_by' => 'admin', 'product_type' => 'physical', 'current_stock' => 5, 'variation' => '[]', 'status' => 1]);
        $account = $this->otoAccount(open: [OtoSwitch::Reading, OtoSwitch::Storage, OtoSwitch::Collecting]);
        $other = $this->otoAccount(refreshToken: 'sim-refresh-two');
        $stock = 10;
        $this->oto->on('productList', static fn () => ['success' => true, 'productCount' => 1, 'products' => [['sku' => 'SKU1', 'productName' => 'Product 1']]]);
        $this->oto->on('checkInventoryStock', static function () use (&$stock) { return ['success' => true, 'stock' => ['SKU1' => [['sku' => 'SKU1', 'pickupLocationCode' => 'RUH', 'quantityOnHand' => $stock]]]]; });
        $this->oto->on('updateStockQuantity', static function (&$of, array $with) use (&$stock) { $stock = $with['qty']; return ['success' => true, 'transactionID' => 'T1']; });
        $key = (string) $account->id;
        app(CarrierDesks::class)->save('oto', $key, ['matches_goods' => true, 'reads_stock' => true, 'writes_stock' => true, 'reads_money' => true, 'money_currency' => 'SAR', 'owner' => OwnerOfTheCount::Shop], by: 1);
        $this->assertSame(1, app(GoodsOfACarrier::class)->readTheList('oto', $key));
        app(GoodsOfACarrier::class)->match('oto', $key, by: 1);
        $desk = app(CarrierDesks::class)->of('oto', $key);
        app(CarrierDesks::class)->learnWarehouseSystem($desk, hasOne: true);
        $place = app(StockPlaces::class)->save('oto', $key, ['place_code' => 'RUH', 'name' => 'Riyadh', 'pattern' => PatternOfAPlace::WarehouseSystem->value], by: 1);
        $this->assertSame(1, app(StockInPlaces::class)->read($place)['read']);

        // Their switch for writing stock is shut: nothing left, and the change may be told again.
        $shut = app(CountsToldToACarrier::class)->tell($place, 1, '', 7, by: 1);
        $this->assertSame(StateOfAnAsk::Refused, $shut->state);
        $this->assertSame(10, $stock);
        $this->accounts()->save(id: $account->id, settings: ['switches' => [OtoSwitch::StockWriting->value => true]]);
        $this->assertSame(StateOfAnAsk::Done, app(CountsToldToACarrier::class)->tell($place, 1, '', 7, by: 1)->state);
        $this->oto->loseAnswerOf('updateStockQuantity');
        $this->assertSame(StateOfAnAsk::Unknown, app(CountsToldToACarrier::class)->tell($place, 1, '', 6, by: 1)->state);
        $this->assertSame(6, $stock);

        $this->oto->on('creditTransactions', static fn () => ['success' => true, 'transactions' => [['ID' => 1, 'orderID' => 'X', 'transactionType' => 'dcFee', 'chargingType' => 'charge', 'amount' => 20, 'status' => 'booked', 'transactionDate' => '2026-12-10 10:00:00']]]);
        $this->oto->on('shipmentTransactions', static fn () => ['success' => true, 'shipments' => []]);
        $this->oto->on('codTransactions', static fn () => ['success' => true, 'transactions' => []]);
        app(MoneyOfACarrier::class)->read('oto', $key, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));
        $this->assertSame($key, CarrierMoneyLine::query()->sole()->account_key);

        app(CarrierDesks::class)->save('oto', (string) $other->id, ['matches_goods' => true], by: 1);
        $this->expectException(DeskDidNotAnswer::class);
        app(GoodsOfACarrier::class)->readTheList('oto', (string) $other->id);
    }
}
