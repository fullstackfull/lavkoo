<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Enums\Fulfillment\DeliveryShare;
use App\Models\Order;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Parcels\GoodsLine;
use App\Services\Fulfillment\Decision\Parcels\ParcelsOfAnOrder;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\Decision\Prices\DeliveryOfSeveralParcels;
use App\Services\Fulfillment\Decision\Prices\KeptPrices;
use App\Services\Fulfillment\Decision\Prices\MoneyOfAParcel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Fulfillment\FulfillmentTestCase;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensCarrierAccounts;

/** One delivery price, goods in several parcels: the parts are always the price again, and stay what they were when the order was placed. */
class OneDeliveryOfSeveralParcelsTest extends FulfillmentTestCase
{
    use AsksWhoShips;
    use OpensCarrierAccounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->carrierAccountTables();
        foreach (['700007_create_warehouses_table', '700008_create_warehouse_stock_table'] as $table) {
            (require database_path("installation-tables/2026_08_09_{$table}.php"))->up();
        }
        (require database_path('migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php'))->up();
        $this->rulesAreOn();
        foreach ([1, 2, 3] as $id) {
            $this->makeProduct($id);
            DB::table('warehouses')->insert(['id' => $id, 'name' => 'W' . $id, 'country_code' => 'SA', 'is_default' => $id === 1]);
            DB::table('warehouse_stock')->insert(['warehouse_id' => $id, 'product_id' => $id, 'quantity' => 9]);
        }
        $this->makeOrder(100);
        $this->addLine(100, 1, 1, 30);
        $this->addLine(100, 2, 1, 30);
        $this->addLine(100, 3, 1, 40);
        DB::table('orders')->where('id', 100)->update(['shipping_cost' => 20]);
    }

    /** @param list<string|null> $shares */
    #[TestWith([DeliveryShare::NotDecided, [null, null, null]])]
    #[TestWith([DeliveryShare::ByValue, ['6', '6', '8']])]
    #[TestWith([DeliveryShare::ByParcels, ['6.67', '6.67', '6.66']])]
    #[TestWith([DeliveryShare::OnTheFirst, ['20', '0', '0']])]
    #[TestWith([DeliveryShare::ByWeight, [null, null, null]])]
    public function test_each_way_shares_the_price_of_the_order(DeliveryShare $way, array $shares): void
    {
        $this->choose($way);

        $this->assertSame($shares, $this->paid());
    }

    public function test_an_order_keeps_the_way_it_was_shared_by(): void
    {
        $this->choose(DeliveryShare::ByValue);
        $before = $this->paid();
        $this->choose(DeliveryShare::OnTheFirst);

        $this->assertSame($before, $this->paid());
    }

    public function test_a_delivery_the_shop_gave_away_was_paid_by_nobody(): void
    {
        $this->choose(DeliveryShare::ByParcels);
        Schema::table('orders', static function (Blueprint $table): void {
            $table->boolean('is_shipping_free')->default(false);
            $table->decimal('extra_discount', 18, 12)->default(0);
        });
        DB::table('orders')->where('id', 100)->update(['is_shipping_free' => 1, 'extra_discount' => 20]);

        $this->assertSame(['0', '0', '0'], $this->paid());
    }

    #[TestWith([10000.0, 0, ['3334', '3333', '3333']])]
    #[TestWith([1.0, 3, ['0.334', '0.333', '0.333']])]
    #[TestWith([0.002, 3, ['0.001', '0.001', '0']])]
    public function test_the_parts_are_the_amount_again_in_the_coins_of_its_currency(float $amount, int $decimals, array $parts): void
    {
        $this->assertSame($parts, array_values(app(DeliveryOfSeveralParcels::class)->share(DeliveryShare::ByParcels, $amount, $decimals, ['a' => collect(), 'b' => collect(), 'c' => collect()])));
    }

    public function test_by_weight_every_piece_counts_and_a_missing_one_leaves_it_unknown(): void
    {
        $line = static fn (?int $grams, int $units): GoodsLine => new GoodsLine(id: 1, group: 'g', product: (object) ['id' => 1, 'weight_grams' => $grams], quantity: $units, sellerId: 0, holder: null, accountId: null, isPlaced: false, stored: 1.0);
        $share = static fn (GoodsLine $other): ?array => app(DeliveryOfSeveralParcels::class)->share(DeliveryShare::ByWeight, 10.0, 2, ['w1' => collect([$line(100, 3)]), 'w2' => collect([$other])]);

        $this->assertSame(['w1' => '7.5', 'w2' => '2.5'], $share($line(50, 2)));
        $this->assertNull($share($line(null, 2)));
    }

    public function test_a_shipment_of_all_the_goods_keeps_what_was_paid_and_one_of_a_part_does_not_know(): void
    {
        $this->choose(DeliveryShare::ByValue);
        DB::table('order_details')->where('product_id', 3)->update(['qty' => 2]);
        $order = Order::query()->findOrFail(100);
        $parcels = app(ParcelsOfAnOrder::class);
        $whole = $parcels->of($order, new Collection())['w3'];
        $paidOf = static fn (int $units): ?string => $parcels->part($whole, $order, [$whole->lines[0]->id => $units], 's1', cash: '0', currency: 'SAR', choice: null)->asked->customerPays;

        $this->assertNotNull($whole->asked->customerPays);
        $this->assertSame([$whole->asked->customerPays, null], [$paidOf(2), $paidOf(1)]);
    }

    public function test_a_market_that_is_not_there_is_refused(): void
    {
        $this->expectException(NotAllowed::class);
        app(DeliveryOfSeveralParcels::class)->write('XX', DeliveryShare::ByValue);
    }

    private function choose(DeliveryShare $way): void
    {
        app(DeliveryOfSeveralParcels::class)->write('SA', $way);
    }

    /** @return list<string|null> */
    private function paid(): array
    {
        app(WhoShipsAnOrder::class)->ask(100);

        return app(KeptPrices::class)->ofOrder(100)->map(static fn (MoneyOfAParcel $money): ?string => $money->customerPays)->values()->all();
    }
}
