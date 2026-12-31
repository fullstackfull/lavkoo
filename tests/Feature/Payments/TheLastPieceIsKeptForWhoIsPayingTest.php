<?php

namespace Tests\Feature\Payments;

use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\User;
use App\Services\Checkout\UnitsHeldWhilePaying;
use App\Utils\CartManager;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;

/** Two customers and one last piece: the first who starts to pay has it, and the other is told before paying. */
final class TheLastPieceIsKeptForWhoIsPayingTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use KeepsOrderDebugLogClean;
    use PaysAtAnHonestGateway {
        BuildsStorefrontMoneyWorld::inStorefront insteadof PaysAtAnHonestGateway;
    }

    private User $first;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2027_04_03_100100_create_checkout_holds_table.php'))->up();
        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->openTheGateways();

        [$this->first, $this->second] = [$this->makeCustomer(), $this->makeCustomer(['email' => 'second@example.com', 'phone' => '+966500000777'])];
        foreach ([$this->first, $this->second] as $customer) {
            $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1);
        }
        DB::table('products')->where('id', 1)->update(['current_stock' => 1]);
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    public function test_the_second_customer_is_told_before_paying_and_the_first_is_served(): void
    {
        $start = $this->startsToPay($this->first)->assertOk();
        $this->startsToPay($this->second)->assertStatus(403);
        $this->assertFalse(CartManager::product_stock_check($this->basketOf($this->second)));
        $this->assertFalse(app(UnitsHeldWhilePaying::class)->hold(lines: $this->basketOf($this->second)));
        $this->assertTrue(CartManager::product_stock_check($this->basketOf($this->first)));

        $this->theCustomerPaysAt(self::PAYTABS, $start);

        $this->assertSame(0, $this->stockOf('SA'));
        $this->assertSame(0, DB::table('checkout_holds')->count());
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_an_order_that_is_not_paid_online_does_not_take_a_piece_somebody_is_paying_for(): void
    {
        $this->startsToPay($this->first)->assertOk();

        $this->expectException(InsufficientStockException::class);
        OrderManager::addOrderDetailsData(orderId: 1, vendorCart: ['cart_list' => $this->basketOf($this->second), 'applied_tax_cart_list' => []]);
    }

    public function test_a_payment_that_failed_or_ran_out_of_time_gives_the_piece_back(): void
    {
        $this->startsToPay($this->first)->assertOk();
        digital_payment_fail(['payment_method' => 'paytabs', 'additional_data' => json_encode(['customer_id' => $this->first->id, 'is_guest' => 0])]);
        $this->startsToPay($this->second)->assertOk();

        $this->travel(UnitsHeldWhilePaying::MINUTES + 1)->minutes();
        $this->startsToPay($this->first)->assertOk();
        $this->assertSame([$this->first->id], DB::table('checkout_holds')->pluck('customer_id')->map(intval(...))->all());
    }

    public function test_a_customer_who_starts_again_holds_the_basket_once(): void
    {
        $this->startsToPay($this->first)->assertOk();
        $this->startsToPay($this->first)->assertOk();

        $this->assertSame(1, (int) DB::table('checkout_holds')->sum('quantity'));
    }

    public function test_a_shop_that_keeps_nothing_sells_as_before(): void
    {
        $this->setSetting(UnitsHeldWhilePaying::SETTING, '0');

        $this->startsToPay($this->first)->assertOk();
        $this->startsToPay($this->second)->assertOk();
        $this->assertSame(0, DB::table('checkout_holds')->count());
    }

    private function startsToPay(User $customer): TestResponse
    {
        auth()->forgetGuards();

        return $this->theAppStartsAPayment($customer, 'SA', self::PAYTABS);
    }

    private function basketOf(User $customer): mixed
    {
        return Cart::with('product')->where('customer_id', $customer->id)->get();
    }
}
