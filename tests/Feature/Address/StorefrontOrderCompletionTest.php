<?php

namespace Tests\Feature\Address;

use App\Services\Address\AddressSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsApiAddressSchema;
use Tests\Support\Wallet\WalletTables;

/**
 * The three places the website completes an order (cash on delivery, offline payment, wallet) judge the addresses of the session
 * before anything is written: an address that is another customer's, one a guest of another session saved, or an old Saudi address
 * while the structured address is on, sends the shopper back to the address step with the reason, and no order, stock movement or
 * wallet movement happens.
 */
class StorefrontOrderCompletionTest extends StorefrontTestCase
{
    private const WALLET_BALANCE = 500;
    private const OFFERED_METHOD = 1;
    private const SWITCHED_OFF_METHOD = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createCheckoutPageTables();
        Schema::create('offline_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('method_name')->nullable();
            $table->text('method_fields')->nullable();
            $table->text('method_informations')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('offline_payments', function (Blueprint $table) {
            $table->id();
            $table->integer('order_id');
            $table->json('payment_info')->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('taxables');
        Schema::dropIfExists('taxes');
        $this->artisan('migrate', ['--path' => 'Modules/TaxModule/database/migrations', '--force' => true])->run();
        Schema::create('referral_customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('ref_by')->nullable();
            $table->decimal('ref_by_earning_amount', 16, 2)->default(0);
            $table->decimal('customer_discount_amount', 16, 2)->default(0);
            $table->string('customer_discount_amount_validity')->nullable();
            $table->string('customer_discount_validity_type')->nullable();
            $table->boolean('is_used')->default(false);
            $table->timestamps();
        });
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->boolean('status')->default(true);
            $table->date('start_date')->nullable();
            $table->date('expire_date')->nullable();
            $table->timestamps();
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('coupon_code')->nullable();
            $table->string('order_group_id')->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('wallet_balance', 16, 2)->default(0);
        });
        $this->setBusinessSetting('guest_checkout', 1);
        $this->setAddressMode(AddressSchema::MODE_SOFT);
    }

    public function test_offline_payment_naming_a_method_the_platform_does_not_offer_places_nothing(): void
    {
        $shopperId = $this->aShopperWithAFullWallet();
        $mine = $this->makeStructuredAddress($this->ids, $shopperId);
        $this->insertOfflinePaymentMethods();

        foreach (['switched off' => self::SWITCHED_OFF_METHOD, 'no such row' => 9999, 'not an id' => '1 OR 1=1'] as $what => $methodId) {
            $this->withSession($this->sessionOf($mine->id))
                ->post(route('offline-payment-checkout-complete'), ['payment_method' => 'offline_payment', 'method_id' => $methodId])
                ->assertRedirect();

            $this->assertNothingWasPlaced($shopperId);
            $this->assertSame(0, DB::table('offline_payments')->count(), $what . ': a payment record was written');
        }
    }

    private function insertOfflinePaymentMethods(): void
    {
        $fields = json_encode([['customer_input' => 'transaction_number', 'customer_placeholder' => 'Number', 'is_required' => 1]]);

        DB::table('offline_payment_methods')->insert([
            ['id' => self::OFFERED_METHOD, 'method_name' => 'Bank transfer', 'status' => 1, 'method_informations' => $fields],
            ['id' => self::SWITCHED_OFF_METHOD, 'method_name' => 'Counter deposit', 'status' => 0, 'method_informations' => $fields],
        ]);
    }

    private function sessionOf(int $addressId): array
    {
        return ['address_id' => $addressId, 'billing_address_id' => $addressId];
    }

    private function completeCashOnDelivery(int $addressId): TestResponse
    {
        return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->withSession($this->sessionOf($addressId))
            ->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery']);
    }

    private function assertNothingWasPlaced(int $customerId): void
    {
        $this->assertSame(0, DB::table('orders')->count(), 'no order');
        $this->assertSame(1, DB::table('carts')->where('customer_id', $customerId)->where('is_checked', 1)->count(), 'the cart is as it was');
        $this->assertEquals(self::WALLET_BALANCE, DB::table('users')->where('id', $customerId)->value('wallet_balance'), 'the wallet is as it was');
    }

    private function aShopperWithAFullWallet(): int
    {
        $customer = $this->signIn($this->makeCustomer(['wallet_balance' => self::WALLET_BALANCE]));
        $this->putOneProductInTheCart($customer->id);

        return $customer->id;
    }

    public function test_cash_on_delivery_another_customers_address_sends_the_shopper_back_to_the_address_step_and_places_nothing(): void
    {
        $shopperId = $this->aShopperWithAFullWallet();
        $foreign = $this->makeStructuredAddress($this->ids, $this->makeCustomer()->id);

        $this->completeCashOnDelivery(addressId: $foreign->id)
            ->assertOk()
            ->assertExactJson([
                'status' => 0,
                'message' => 'The selected address was not found. Choose one of your saved addresses.',
                'redirect' => route('checkout-details'),
            ]);

        $this->assertNothingWasPlaced($shopperId);
    }

    public function test_cash_on_delivery_an_old_saudi_address_has_to_be_completed_first(): void
    {
        $shopperId = $this->aShopperWithAFullWallet();
        $old = $this->makeLegacyAddress($shopperId);

        $response = $this->completeCashOnDelivery(addressId: $old->id)->assertOk();

        $this->assertSame(0, $response->json('status'));
        $this->assertSame(route('checkout-details'), $response->json('redirect'));
        $this->assertStringContainsString('region', mb_strtolower($response->json('message')));
        $this->assertNothingWasPlaced($shopperId);
    }

    public function test_cash_on_delivery_without_ajax_goes_back_to_the_address_step_with_the_reason(): void
    {
        $shopperId = $this->aShopperWithAFullWallet();
        $foreign = $this->makeStructuredAddress($this->ids, $this->makeCustomer()->id);

        $this->withSession($this->sessionOf($foreign->id))
            ->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'])
            ->assertRedirect(route('checkout-details'));

        $this->assertNothingWasPlaced($shopperId);
    }

    public function test_cash_on_delivery_a_guest_cannot_order_to_the_address_of_another_guest(): void
    {
        $this->withSession(['guest_id' => 77]);
        $this->putOneProductInTheCart(77, isGuest: true);
        $othersAddress = $this->makeStructuredAddress($this->ids, 78, isGuest: true);

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->withSession(['guest_id' => 77] + $this->sessionOf($othersAddress->id))
            ->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'])
            ->assertOk()
            ->assertJson(['status' => 0, 'redirect' => route('checkout-details')]);

        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(0, DB::table('users')->count(), 'refused before an account is made for the guest');
    }

    public function test_offline_payment_another_customers_address_sends_the_shopper_back_to_the_address_step_and_places_nothing(): void
    {
        $shopperId = $this->aShopperWithAFullWallet();
        $foreign = $this->makeStructuredAddress($this->ids, $this->makeCustomer()->id);

        $this->withSession($this->sessionOf($foreign->id))
            ->post(route('offline-payment-checkout-complete'), ['payment_method' => 'offline_payment'])
            ->assertRedirect(route('checkout-details'));

        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(1, DB::table('carts')->where('customer_id', $shopperId)->count());
    }

    public function test_wallet_an_old_saudi_address_has_to_be_completed_first_and_the_wallet_is_not_touched(): void
    {
        $shopperId = $this->aShopperWithAFullWallet();
        $old = $this->makeLegacyAddress($shopperId);

        $this->withSession($this->sessionOf($old->id))
            ->post(route('checkout-complete-wallet'))
            ->assertRedirect(route('checkout-details'));

        $this->assertNothingWasPlaced($shopperId);
    }

    /**
     * The wallet path all the way to the order writer, with its ledger: the shopper's session still says WALLET_BALANCE while the
     * database holds $storedBalance. The order writer needs the fuller order, product and cart tables of the order-placement tests.
     */
    private function aShopperWhoseWalletWasDrainedTo(float $storedBalance): int
    {
        Schema::drop('orders');
        Schema::drop('products');
        Schema::drop('carts');
        $orderPipeline = new class {
            use BuildsApiAddressSchema {
                createApiStoreTables as public;
                createOrderPipelineTables as public;
                useTaxIncludedPrices as public;
                putOneProductInTheCart as public;
            }
        };
        $orderPipeline->createApiStoreTables();
        $orderPipeline->createOrderPipelineTables();
        $orderPipeline->useTaxIncludedPrices();
        WalletTables::createLedger();
        $this->setBusinessSetting('wallet_status', 1);

        $shopper = $this->signIn($this->makeCustomer(['wallet_balance' => self::WALLET_BALANCE]));
        $orderPipeline->putOneProductInTheCart($shopper->id);
        DB::table('users')->where('id', $shopper->id)->update(['wallet_balance' => $storedBalance]);

        return $shopper->id;
    }

    public function test_wallet_a_balance_drained_after_the_check_sends_the_shopper_back_to_the_cart_and_takes_nothing(): void
    {
        $shopperId = $this->aShopperWhoseWalletWasDrainedTo(storedBalance: 40);
        $address = $this->makeStructuredAddress($this->ids, $shopperId);

        $this->withSession($this->sessionOf($address->id))
            ->post(route('checkout-complete-wallet'))
            ->assertRedirect(route('shop-cart'));

        $this->assertSame(
            [['type' => 'warning', 'message' => translate('Inefficient_balance_in_your_wallet_to_pay_for_this_order') . '!!']],
            array_map(fn (array $toast): array => ['type' => $toast['type'], 'message' => $toast['message']], session('toastr::messages', [])),
        );
        $this->assertSame(0, DB::table('orders')->count(), 'no order');
        $this->assertSame(10, (int) DB::table('products')->where('id', 1)->value('current_stock'), 'no stock was taken');
        $this->assertEquals(40, DB::table('users')->where('id', $shopperId)->value('wallet_balance'), 'the wallet is as it was');
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'no ledger row');
    }

    public function test_wallet_an_order_the_balance_covers_is_placed_with_its_debit(): void
    {
        $shopperId = $this->aShopperWhoseWalletWasDrainedTo(storedBalance: self::WALLET_BALANCE);
        $address = $this->makeStructuredAddress($this->ids, $shopperId);

        $this->withSession($this->sessionOf($address->id))
            ->post(route('checkout-complete-wallet'))
            ->assertRedirect(route('account-oder'));

        $this->assertSame(1, DB::table('orders')->count());
        $this->assertEquals(self::WALLET_BALANCE - 100, DB::table('users')->where('id', $shopperId)->value('wallet_balance'));
        $this->assertSame(1, DB::table('wallet_transactions')->where('transaction_type', 'order_place')->count());
    }
}
