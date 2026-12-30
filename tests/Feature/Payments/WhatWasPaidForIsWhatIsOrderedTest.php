<?php

namespace Tests\Feature\Payments;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\DigitalFileAddressService;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\WhatAPaymentCovered;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;

/** A payment is started, the shop and the basket move on, and the gateway comes back: what was paid for is what is ordered, and nothing else is. */
class WhatWasPaidForIsWhatIsOrderedTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use DrivesTheWebsitesPaymentPage;
    use KeepsOrderDebugLogClean;
    use PaysAtAnHonestGateway {
        BuildsStorefrontMoneyWorld::inStorefront insteadof PaysAtAnHonestGateway;
    }

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->openTheGateways();

        $this->customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $this->customer, country: 'SA', productId: 1);
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    public function test_a_line_added_while_the_customer_pays_stays_in_the_basket_for_the_next_order(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->aSecondProductIsPutInTheBasket();

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
        $this->assertSame([7], $this->productsInTheCart());
        $this->assertSame(1, DB::table('cart_shippings')->count(), 'and the group that still holds something keeps its delivery');
    }

    public function test_units_added_while_the_customer_pays_stay_in_the_basket(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        DB::table('carts')->update(['quantity' => 3]);

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
        $this->assertSame(2, (int) DB::table('carts')->value('quantity'));
        $this->assertSame(9, $this->stockOf('SA'));
    }

    public function test_an_emptied_basket_is_still_ordered(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        DB::table('carts')->delete();
        DB::table('cart_shippings')->delete();

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
    }

    public function test_a_new_price_a_new_discount_a_new_delivery_cost_and_an_empty_shelf_change_nothing(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        DB::table('products')->where('id', 1)->update(['unit_price' => 400, 'discount' => 10, 'discount_type' => 'flat', 'current_stock' => 0]);
        DB::table('carts')->update(['price' => 400]);
        DB::table('cart_shippings')->update(['shipping_cost' => 90]);

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $order = $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
        $this->assertEquals(25.0, (float) $order->shipping_cost);
        $this->assertEquals([100.0, 0.0], array_map(floatval(...), array_values((array) DB::table('order_details')->first(['price', 'discount']))));
    }

    public function test_a_product_taken_off_sale_while_the_customer_pays_is_still_sold_to_them(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        DB::table('products')->where('id', 1)->update(['status' => 0]);

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
    }

    public function test_the_order_keeps_the_address_as_it_was_when_the_customer_paid(): void
    {
        $address = $this->makeLegacyAddress(customerId: $this->customer->id, overrides: ['address' => 'The old street']);
        $start = $this->theAppStartsAPaymentTo($address->id);
        DB::table('shipping_addresses')->where('id', $address->id)->update(['address' => 'Another street']);

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $order = $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
        $this->assertSame('The old street', json_decode($order->shipping_address_data, true)['address']);
        $this->assertSame('The old street', json_decode($order->billing_address_data, true)['address']);
    }

    public function test_the_order_keeps_an_address_the_customer_has_deleted_since(): void
    {
        $address = $this->makeLegacyAddress(customerId: $this->customer->id, overrides: ['address' => 'The old street']);
        $start = $this->theAppStartsAPaymentTo($address->id);
        DB::table('shipping_addresses')->delete();

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $order = $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
        $this->assertSame('The old street', json_decode($order->shipping_address_data, true)['address']);
    }

    public function test_a_payment_that_was_started_before_baskets_were_kept_is_settled_from_the_basket_as_it_is(): void
    {
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->forgetTheKeptBasket();

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
        $this->assertSame([], $this->productsInTheCart());
    }

    public function test_an_order_that_costs_more_than_was_paid_is_written_and_waits_unpaid(): void
    {
        (require database_path('migrations/2027_03_02_143000_create_order_payment_shares_table.php'))->up();
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->forgetTheKeptBasket();
        $this->aSecondProductIsPutInTheBasket();

        $this->theBrowserGoesToTheGatewayAndBack(self::PAYTABS, $start);

        $order = $this->assertTheOrderIs(total: 185.0, products: [1, 7], status: 'unpaid');
        $this->assertSame('pending', $order->order_status);
        $this->assertSame('TST1', $order->transaction_ref);
        $this->assertSame(['pending'], DB::table('order_status_histories')->pluck('status')->all());
        $this->assertEquals([125.0], app(WhatAPaymentCovered::class)->of($order->id)->pluck('covered_amount')->map(floatval(...))->all());

        $this->assertSame(125.0, app(WhatAPaymentCovered::class)->ofAnOrderThatCostsMore(order: Order::query()->sole()));
        $page = view('partials.order._paid-less-than-it-costs', ['order' => Order::query()->sole()])->render();
        $this->assertMatchesRegularExpression('/data-paid-in-part>.*60\.00.*125\.00/s', $page, 'the page of the order names what is due and what was paid');

        // An edit adds its own due beside the amount of the order, or takes a part of that amount away: the sixty are missing either way.
        foreach ([[15, 0, '60\.00'], [0, 25, '35\.00'], [0, 60, null]] as [$due, $toReturn, $missing]) {
            $edited = Order::query()->sole()->forceFill(['edited_status' => 1, 'edit_due_amount' => $due, 'edit_return_amount' => $toReturn]);
            $page = view('partials.order._paid-less-than-it-costs', ['order' => $edited])->render();
            $missing === null ? $this->assertStringNotContainsString('data-paid-in-part', $page) : $this->assertMatchesRegularExpression("/data-paid-in-part>.*{$missing}.*125\.00/s", $page);
        }

        digital_payment_place_orders(PaymentRequest::firstOrFail());
        $this->assertSame(1, DB::table('orders')->count(), 'a second word of the gateway finds the order that waits');
    }

    public function test_the_orders_of_every_seller_in_the_basket_are_written_as_they_were_paid_for(): void
    {
        DB::table('sellers')->insert(['id' => 5, 'f_name' => 'A seller']);
        $this->setSetting('sales_commission', '10');
        DB::table('shops')->insert(['id' => 5, 'seller_id' => 5, 'name' => 'A shop', 'author_type' => 'vendor']);
        $this->aSecondProductIsPutInTheBasket(sellerId: 5, group: 'the-group-of-the-seller');
        DB::table('shipping_methods')->insert(['id' => 1, 'title' => 'By hand', 'creator_type' => 'admin', 'status' => 1]);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'the-group-of-the-seller', 'shipping_method_id' => 1, 'shipping_cost' => 0]);
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        DB::table('carts')->where('product_id', 7)->delete();
        DB::table('products')->update(['unit_price' => 900]);

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $orders = DB::table('orders')->orderBy('seller_is')->get();
        $this->assertEquals([['admin', 125.0], ['seller', 60.0]], $orders->map(static fn (object $order): array => [$order->seller_is, (float) $order->order_amount])->all());
        $this->assertEquals([0.0, 6.0], $orders->map(static fn (object $order): float => (float) $order->admin_commission)->all());
        $this->assertSame(['paid'], $orders->pluck('payment_status')->unique()->all());
    }

    public function test_a_coupon_that_was_used_up_while_the_customer_pays_still_counts_for_them(): void
    {
        DB::table('coupons')->insert([
            'id' => 1, 'code' => 'TWENTY', 'coupon_type' => 'discount_on_purchase', 'discount' => 20, 'discount_type' => 'amount', 'min_purchase' => 1, 'max_discount' => 20,
            'limit' => 5, 'status' => 1, 'customer_id' => 0, 'seller_id' => 0, 'start_date' => now()->subDay(), 'expire_date' => now()->addDay(),
        ]);
        $start = $this->asCustomer($this->customer)->withHeader('X-Storefront', 'SA')->postJson('/api/v1/digital-payment', [
            'payment_method' => self::PAYTABS, 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $this->customer->id, 'is_guest' => 0,
            'coupon_code' => 'TWENTY', 'coupon_discount' => 20,
        ]);
        $this->assertEquals(105.0, (float) DB::table('payment_requests')->value('payment_amount'));
        DB::table('coupons')->update(['status' => 0, 'limit' => 0, 'expire_date' => now()->subHour()]);

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $order = $this->assertTheOrderIs(total: 105.0, products: [1], status: 'paid');
        $this->assertEquals(['TWENTY', 20.0], [$order->coupon_code, (float) $order->discount_amount]);
    }

    public function test_a_guest_gets_what_they_paid_for(): void
    {
        $guest = 9001;
        $address = $this->makeLegacyAddress(customerId: $guest, isGuest: true, overrides: ['email' => 'guest@example.test', 'phone' => '0551234567']);
        DB::table('carts')->update(['customer_id' => $guest, 'is_guest' => 1]);
        $this->flushHeaders();
        auth()->forgetGuards();
        $start = $this->withHeader('X-Storefront', 'SA')->postJson('/api/v1/digital-payment', [
            'payment_method' => self::PAYTABS, 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $guest, 'guest_id' => $guest, 'is_guest' => 1,
            'address_id' => $address->id, 'billing_address_id' => $address->id,
        ]);
        DB::table('carts')->update(['quantity' => 4, 'price' => 1]);

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $order = $this->assertTheOrderIs(total: 125.0, products: [1], status: 'paid');
        $this->assertSame([$guest, 1], [(int) $order->customer_id, (int) $order->is_guest]);
        $this->assertSame(3, (int) DB::table('carts')->value('quantity'));
    }

    public function test_the_files_of_an_order_that_costs_more_than_was_paid_stay_shut_until_it_is_paid(): void
    {
        $this->setSetting('digital_product', '1');
        $file = ['product_type' => 'digital', 'digital_product_type' => 'ready_product', 'digital_file_ready' => 'guide.pdf'];
        $start = $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS);
        $this->forgetTheKeptBasket();
        DB::table('products')->where('id', 1)->update($file);
        DB::table('carts')->update(['product_type' => 'digital', 'quantity' => 2]);

        $this->theBrowserGoesToTheGatewayAndBack(self::PAYTABS, $start);

        $this->assertSame('unpaid', DB::table('orders')->sole()->payment_status);
        $line = OrderDetail::query()->sole();
        $this->assertSame('unpaid', $line->payment_status);
        $this->assertNull(app(DigitalFileAddressService::class)->answerForTheBuyer(orderDetail: $line)['path']);
        $this->asCustomer($this->customer)->getJson('/api/v1/customer/order/digital-product-download/' . $line->id)->assertExactJson(['status' => 0, 'message' => translate('Payment_must_be_confirmed_first') . ' !!']);

        DB::table('orders')->update(['payment_status' => 'paid']);
        $this->assertTrue($line->fresh()->isOfAPaidOrder());
    }

    public function test_the_basket_is_kept_with_the_amount_the_gateway_was_asked_for(): void
    {
        $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk();
        $kept = json_decode(DB::table('payment_requests')->value('additional_data'), true)[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS];

        $this->assertEquals([125.0, 125.0], [$kept['total'], $kept['charged']]);
        $this->assertSame([1], array_column(array_column($kept['groups'][0]['cart_list'], 'row'), 'product_id'));
    }

    private function theAppStartsAPaymentTo(int $addressId): TestResponse
    {
        return $this->asCustomer($this->customer)->withHeader('X-Storefront', 'SA')->postJson('/api/v1/digital-payment', [
            'payment_method' => self::PAYTABS, 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $this->customer->id, 'is_guest' => 0,
            'address_id' => $addressId, 'billing_address_id' => $addressId,
        ]);
    }

    private function aSecondProductIsPutInTheBasket(?int $sellerId = null, ?string $group = null): void
    {
        $product = (array) DB::table('products')->find(1);
        DB::table('products')->insert(['id' => 7, 'slug' => 'seven', 'unit_price' => 60, 'added_by' => $sellerId ? 'seller' : 'admin', 'user_id' => $sellerId ?? 1] + $product);
        $line = (array) DB::table('carts')->first();
        unset($line['id']);
        DB::table('carts')->insert(['product_id' => 7, 'price' => 60, 'seller_id' => $sellerId ?? $line['seller_id'], 'seller_is' => $sellerId ? 'seller' : 'admin', 'cart_group_id' => $group ?? $line['cart_group_id']] + $line);
    }

    /** As a payment looks that was started before the update. */
    private function forgetTheKeptBasket(): void
    {
        $kept = json_decode(DB::table('payment_requests')->value('additional_data'), true);
        unset($kept[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS]);
        DB::table('payment_requests')->update(['additional_data' => json_encode($kept)]);
    }

    /** @param list<int> $products */
    private function assertTheOrderIs(float $total, array $products, string $status): object
    {
        $order = DB::table('orders')->sole();
        $this->assertEquals($total, (float) $order->order_amount);
        $this->assertSame($products, DB::table('order_details')->orderBy('product_id')->pluck('product_id')->map(intval(...))->all());
        $this->assertSame($status, $order->payment_status);

        return $order;
    }
}
