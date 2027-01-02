<?php

namespace Tests\Feature\Wholesale;

use App\Models\Order;
use App\Models\Product;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Invoicing\PaidOrderReader;
use App\Services\Odoo\StockAndOrders\Orders\SaleLine;
use App\Services\Odoo\StockAndOrders\Orders\SalesOfTheShop;
use App\Services\Odoo\Taxes\Data\TaxQuestion;
use App\Services\Odoo\Taxes\Sources\OrderTaxes;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Orders\DiscountsOfAnOrder;
use App\Services\Payments\PricesAPaymentStartedWith;
use App\Utils\OrderManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RouteOfTheShop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\Wholesale\SellsWholesale;
use Tests\TestCase;

/**
 * One basket of a member of a group: two lamps of the shop at the price of the group (70 for 100) with 15 in a hundred of tax, one other lamp of the shop at
 * 98 with 5, and one of a seller at 98 with 15. An invitation takes a tenth off the goods, and the delivery of 12 is free. By hand, for the shop:
 * 140 + 98 = 238, less 23.80 makes 126 + 88.20, and the tax is 18.90 + 4.41.
 */
class OneBasketHasOnePriceOnEveryPaperTest extends TestCase
{
    use SellsWholesale;

    private const ANOTHER_OF_THE_SHOP = 19;

    private const PAID_TO_THE_SHOP = 237.51;

    private const PAID_TO_THE_SELLER = 101.43;

    private const COMPANY = 1;

    private const PLACE = '/api/v1/customer/order/place';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopThatSellsWholesale();
        $this->signInAsMember();
        $product = (array) DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->first();
        DB::table('products')->insert(['id' => self::ANOTHER_OF_THE_SHOP, 'slug' => 'another-lamp', 'code' => 'ANOTHER'] + $product);
        $this->switch(settings: ['free_delivery_status' => true]);
        foreach (['free_delivery_responsibility' => 'admin', 'free_delivery_over_amount' => '10', 'free_delivery_over_amount_seller' => '10'] as $setting => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => $value]);
        }
        // An invitation counts for a first order only.
        DB::table('orders')->where('customer_id', WholeShop::CUSTOMER_ID)->update(['order_status' => 'pending']);
        DB::table('referral_customers')->delete();
        DB::table('referral_customers')->insert(['user_id' => WholeShop::CUSTOMER_ID, 'refer_by' => WholeShop::STRANGER_ID, 'customer_discount_amount' => 10, 'customer_discount_amount_type' => 'percentage',
            'customer_discount_validity' => 30, 'customer_discount_validity_type' => 'day', 'is_used' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->taxEachProduct(rates: [WholeShop::IN_HOUSE_PRODUCT => 15, self::ANOTHER_OF_THE_SHOP => 5, WholeShop::PRODUCT => 15]);
        Cache::flush();
    }

    /** @param array<int, int> $rates by product */
    private function taxEachProduct(array $rates): void
    {
        DB::table('system_tax_setups')->update(['tax_type' => 'product_wise', 'is_active' => 1, 'is_included' => 0]);
        DB::table('taxables')->delete();
        foreach ($rates as $product => $rate) {
            $tax = DB::table('taxes')->insertGetId(['name' => "VAT $rate for $product", 'tax_rate' => $rate, 'is_default' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('taxables')->insert(['taxable_type' => Product::class, 'taxable_id' => $product, 'tax_id' => $tax, 'system_tax_setup_id' => DB::table('system_tax_setups')->value('id'), 'tax_for' => 'tax_for_orders']);
        }
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_price_the_tax_the_seller_and_the_units_are_the_same_from_the_basket_to_the_papers(): void
    {
        $stock = $this->stock();
        $this->fillTheBasket();
        $asked = $this->basket();
        $this->assertEqualsWithDelta(self::PAID_TO_THE_SHOP + self::PAID_TO_THE_SELLER, WhatTheCustomerPays::ofTheOrders($asked), 0.000001);
        $this->assertEqualsCanonicalizing([30.0, 2.0, 2.0], array_column(PricesAPaymentStartedWith::ofTheBasket($asked), 'discount'));

        [$ofTheShop, $ofTheSeller] = $this->place();

        $this->assertEqualsWithDelta(self::PAID_TO_THE_SHOP, $ofTheShop->order_amount, 0.000001);
        $this->assertEqualsWithDelta(self::PAID_TO_THE_SELLER, $ofTheSeller->order_amount, 0.000001);
        $this->assertSame(['seller', WholeShop::SHOP_ID], [$ofTheSeller->seller_is, (int) $ofTheSeller->seller_id]);
        $left = $this->stock();
        $this->assertSame(
            [WholeShop::IN_HOUSE_PRODUCT => 2, WholeShop::PRODUCT => 1, self::ANOTHER_OF_THE_SHOP => 1],
            collect($stock)->map(static fn (int $before, int $id): int => $before - $left[$id])->filter()->all(),
        );

        $parcel = app(UnitsOfAnOrder::class)->linesOf($ofTheShop);
        $this->assertSame([WholeShop::IN_HOUSE_PRODUCT => 2, self::ANOTHER_OF_THE_SHOP => 1], $parcel->pluck('left', 'product_id')->all());

        $invoice = collect(app(PaidOrderReader::class)->read((int) $ofTheShop->id)->lines)->keyBy('productId');
        $this->assertSame(['144.90', '92.61'], [(string) $invoice[WholeShop::IN_HOUSE_PRODUCT]->paid->toScale(2), (string) $invoice[self::ANOTHER_OF_THE_SHOP]->paid->toScale(2)]);
        $this->assertSame(['18.90', '4.41'], [(string) $invoice[WholeShop::IN_HOUSE_PRODUCT]->chargedTax->toScale(2), (string) $invoice[self::ANOTHER_OF_THE_SHOP]->chargedTax->toScale(2)]);
        $this->assertFalse($invoice->contains(static fn (PaidLine $line): bool => $line->kind === PaidLine::SHIPPING), 'a delivery that was free is on no line');

        $questions = collect(app(OrderTaxes::class)->questionsOf($ofTheShop));
        $this->assertSame(['126.00', '88.20'], $questions->map(static fn (TaxQuestion $question): string => Money::of($question->amount)->toScale(2))->all());
        $this->assertSame(['18.90', '4.41'], $questions->map(static fn (TaxQuestion $question): string => Money::of($question->chargedTax)->toScale(2))->all());

        $sale = app(SalesOfTheShop::class)->read(new LocalRef(type: 'order', id: (string) $ofTheShop->id));
        $net = Money::sum(array_map(static fn (SaleLine $line): Money => $line->unitPrice->times($line->quantity), $sale->lines));
        $this->assertSame('214.20', $net->toScale(2), 'the goods less what was taken off them, and no delivery');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<string>, 2: string}> what an order says, what comes off 150 and 50 of goods, and off the delivery */
    public static function discounts(): array
    {
        return [
            'a coupon and an invitation' => [['discount_amount' => 20, 'refer_and_earn_discount' => 10], ['22.50', '7.50'], '0.00'],
            'a delivery that is free over an amount' => [['extra_discount' => 12, 'extra_discount_type' => 'free_shipping_over_order_amount', 'is_shipping_free' => 1], ['0.00', '0.00'], '12.00'],
            'a cashier who types an amount' => [['order_type' => 'POS', 'extra_discount' => 20, 'extra_discount_type' => 'amount'], ['15.00', '5.00'], '0.00'],
            'a cashier who types a percentage' => [['order_type' => 'POS', 'discount_amount' => 20, 'extra_discount' => 10, 'extra_discount_type' => 'percent'], ['28.50', '9.50'], '0.00'],
            'a coupon worth more than the goods' => [['discount_amount' => 210], ['150.00', '50.00'], '10.00'],
        ];
    }

    /** @param array<string, mixed> $order @param list<string> $offTheGoods */
    #[DataProvider('discounts')]
    public function test_each_discount_lies_where_the_basket_took_it_off(array $order, array $offTheGoods, string $offTheDelivery): void
    {
        $taken = DiscountsOfAnOrder::of(order: (object) $order, details: collect([(object) ['id' => 7, 'price' => 80, 'qty' => 2, 'discount' => 10], (object) ['id' => 9, 'price' => 50, 'qty' => 1, 'discount' => 0]]));

        $this->assertSame([$offTheGoods, $offTheDelivery], [[$taken->offTheLine(7)->toScale(2), $taken->offTheLine(9)->toScale(2)], $taken->offTheDelivery->toScale(2)]);
    }

    private function fillTheBasket(): void
    {
        $this->price(price: 70);
        $this->putInTheBasket(quantity: 2);
        $second = $this->putInTheBasket(quantity: 1);
        DB::table('carts')->where('id', $second)->update(['product_id' => self::ANOTHER_OF_THE_SHOP]);
        $this->putInTheBasket(quantity: 1, productId: WholeShop::PRODUCT);
        $this->forgetWhoBuys();
    }

    /** @return array<int, array<string, mixed>> */
    private function basket(): array
    {
        // Who buys is known inside a request only, so the basket of the payment is read in one that passes the doors of the order.
        $ofTheOrder = collect(Route::getRoutes()->getRoutes())->first(static fn (RouteOfTheShop $route): bool => $route->uri() === ltrim(self::PLACE, '/'));
        $asked = [];
        Route::middleware($ofTheOrder->gatherMiddleware())->get('/the-basket-of-a-payment', static function (Request $request) use (&$asked): string {
            $asked = OrderManager::processOrderGenerateData(['requestObj' => $request]);

            return '';
        });
        $this->getJson('/the-basket-of-a-payment')->assertOk();

        return $asked;
    }

    /** @return array{Order, Order} of the shop and of the seller */
    private function place(): array
    {
        $this->forgetWhoBuys();
        $ids = $this->getJson(self::PLACE . '?' . http_build_query(['address_id' => WholeShop::CUSTOMER_ID * 10, 'billing_address_id' => WholeShop::CUSTOMER_ID * 10]))->assertOk()->json('order_ids');
        DB::table('orders')->whereIn('id', $ids)->update(['legal_entity_id' => self::COMPANY, 'currency_code' => 'SAR', 'currency_rate' => 1]);
        $orders = Order::query()->with('details')->whereIn('id', $ids)->get();

        return [$orders->firstWhere('seller_is', 'admin'), $orders->firstWhere('seller_is', 'seller')];
    }

    /** @return array<int, int> */
    private function stock(): array
    {
        return DB::table('products')->orderBy('id')->pluck('current_stock', 'id')->map(intval(...))->all();
    }
}
