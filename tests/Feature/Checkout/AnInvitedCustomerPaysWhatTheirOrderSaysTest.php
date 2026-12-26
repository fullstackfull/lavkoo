<?php

namespace Tests\Feature\Checkout;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;
use Tests\Support\Wallet\WalletTables;

/**
 * The first order of an invited customer is written with the discount of the invitation off it, and cash was collected so. A card and a wallet
 * were charged the total before that discount, and the order said they had paid less. On MariaDB in eight markets:
 * tests/Browser/validation/m-races-payments.js, case `invited`.
 */
class AnInvitedCustomerPaysWhatTheirOrderSaysTest extends ApiAddressTestCase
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        Schema::table('referral_customers', function (Blueprint $table): void {
            $table->unsignedBigInteger('refer_by')->default(0);
            $table->decimal('customer_discount_amount', 40, 20)->default(0);
            $table->string('customer_discount_amount_type')->nullable();
            $table->integer('customer_discount_validity')->default(0);
            $table->string('customer_discount_validity_type')->nullable();
            $table->boolean('ordered_notify')->default(false);
        });
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    public function test_a_card_is_charged_the_total_of_the_order(): void
    {
        $this->openTheGateways();
        $customer = $this->anInvitedCustomerWithABasket();

        $start = $this->theAppStartsAPayment(customer: $customer, country: 'SA', gateway: self::PAYTABS);
        $this->assertEquals(90.0, (float) DB::table('payment_requests')->value('payment_amount'));

        $this->theCustomerPaysAt(gateway: self::PAYTABS, start: $start);
        $this->assertTheOrderIs(total: 90.0, discount: 10.0);
    }

    public function test_a_wallet_is_debited_the_total_of_the_order_and_may_hold_no_more_than_that(): void
    {
        WalletTables::createLedger();
        WalletTables::setSetting('wallet_status', '1');
        $customer = $this->anInvitedCustomerWithABasket(walletBalance: 90);

        $this->asCustomer($customer)->getJson('/api/v1/customer/order/place-by-wallet')->assertOk();

        $this->assertTheOrderIs(total: 90.0, discount: 10.0);
        $this->assertEquals([90.0], DB::table('wallet_transactions')->pluck('debit')->all());
        $this->assertEquals(0.0, (float) DB::table('users')->where('id', $customer->id)->value('wallet_balance'));
    }

    private function anInvitedCustomerWithABasket(float $walletBalance = 0): User
    {
        $customer = $this->makeCustomer(['wallet_balance' => $walletBalance]);
        DB::table('products')->where('id', 1)->update(['unit_price' => 100]);
        $this->fillTheCartFrom(customer: $customer, country: 'SA', productId: 1, shippingCost: 0);
        DB::table('referral_customers')->insert([
            'user_id' => $customer->id, 'refer_by' => 99, 'customer_discount_amount' => 10, 'customer_discount_amount_type' => 'percentage',
            'customer_discount_validity' => 30, 'customer_discount_validity_type' => 'day', 'is_used' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $customer;
    }

    private function assertTheOrderIs(float $total, float $discount): void
    {
        $order = DB::table('orders')->sole();
        $this->assertEquals([$total, $discount], [(float) $order->order_amount, (float) $order->refer_and_earn_discount]);
    }
}
