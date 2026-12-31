<?php

namespace Tests\Feature\Wallet;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsWhatAHandedOverSaleBooks;

/**
 * The seller app's point of sale taking payment from the customer's wallet, through the real route and its middleware.
 *
 * The wallet is debited before the order is written, so a debit that is not positive has to be refused before anything at all: a negative
 * one would turn the debit into a credit of the customer's wallet, and a zero one would write an empty ledger row. The debit is the server's
 * total of the lines (PR 35, gcc/p0-pos-wallet-server-total), never the amount the client says it was paid, so a negative or zero amount
 * from the client cannot reach the wallet, and the guard refuses a sale whose own lines total nothing.
 */
class V3PosPaidAmountGuardTest extends ApiAddressTestCase
{
    use BuildsWhatAHandedOverSaleBooks;

    private const SELLER_TOKEN = 'seller-pos-token-0123456789abcdefghijklmnop';
    private const SELLER_ID = 5;
    private const CUSTOMER_ID = 7;
    private const WALK_IN_CUSTOMER_ID = 0;
    private const PRODUCT_ID = 1;
    private const STOCK = 10;
    private const WALLET_BALANCE = 100.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->createWhatAHandedOverSaleBooks();
        Schema::table('sellers', static function (Blueprint $table): void {
            $table->text('auth_token')->nullable();
        });
        Schema::create('wallet_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('transaction_id')->nullable();
            $table->decimal('credit', 24, 3)->default(0);
            $table->decimal('debit', 24, 3)->default(0);
            $table->decimal('admin_bonus', 24, 3)->default(0);
            $table->decimal('balance', 24, 3)->default(0);
            $table->string('transaction_type')->nullable();
            $table->string('reference')->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });
        DB::table('business_settings')->insert(['type' => 'wallet_status', 'value' => '1']);
        Cache::flush();
        $this->useTaxIncludedPrices();

        DB::table('sellers')->insert(['id' => self::SELLER_ID, 'f_name' => 'Pharmacy', 'status' => 'approved', 'auth_token' => self::SELLER_TOKEN]);
        DB::table('users')->insert(['id' => self::CUSTOMER_ID, 'f_name' => 'Sara', 'phone' => '0551234567', 'wallet_balance' => self::WALLET_BALANCE]);
        DB::table('products')->insert([
            'id' => self::PRODUCT_ID, 'name' => 'Paracetamol', 'added_by' => 'seller', 'user_id' => self::SELLER_ID, 'unit_price' => 40, 'current_stock' => self::STOCK,
        ]);
    }

    private function placeOrder(mixed $paymentMethod, float|int $paidAmount, int $customerId = self::CUSTOMER_ID, float|int $linePrice = 40): TestResponse
    {
        $cartLine = [
            'id' => self::PRODUCT_ID, 'quantity' => 1, 'variant' => null, 'variation' => [], 'price' => $linePrice, 'discounted_price' => $linePrice,
            'discount' => 0, 'applied_tax_amount' => 0,
        ];

        return $this->withHeader('Authorization', 'Bearer ' . self::SELLER_TOKEN)->postJson('/api/v3/seller/pos/place-order', [
            'customer_id' => $customerId, 'cart' => [$cartLine], 'modified_cart' => [$cartLine], 'fulfillment' => 'instant',
            'payment_method' => $paymentMethod, 'paid_amount' => $paidAmount,
        ]);
    }

    private function walletBalance(): float
    {
        return (float) DB::table('users')->where('id', self::CUSTOMER_ID)->value('wallet_balance');
    }

    private function stock(): int
    {
        return (int) DB::table('products')->where('id', self::PRODUCT_ID)->value('current_stock');
    }

    private function assertNothingWasWritten(): void
    {
        $this->assertSame(0, DB::table('orders')->count(), 'no order');
        $this->assertSame(0, DB::table('order_details')->count(), 'no order line');
        $this->assertSame(self::STOCK, $this->stock(), 'no stock taken');
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'no ledger row');
        $this->assertSame(self::WALLET_BALANCE, $this->walletBalance(), 'the wallet is untouched');
    }

    /** One order, one unit of stock taken, and one debit of the server total (40) in the store currency: no credit, whatever the client said. */
    private function assertTheServerTotalWasDebitedOnce(): void
    {
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(self::STOCK - 1, $this->stock());
        $this->assertSame(self::WALLET_BALANCE - currencyConverter(amount: 40), $this->walletBalance());
        $entry = DB::table('wallet_transactions')->sole();
        $this->assertSame(['order_place', 40.0, 0.0], [$entry->transaction_type, (float) $entry->debit, (float) $entry->credit]);
    }

    private function assertRefusedAsAWrongPaidAmount(TestResponse $response): void
    {
        $response->assertStatus(403);
        $this->assertSame('paid_amount', $response->json('errors.0.code'));
        $this->assertNotEmpty($response->json('errors.0.message'));
    }

    public function test_a_wallet_payment_is_charged_the_server_total_even_when_the_client_says_it_paid_a_negative_amount(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'wallet', paidAmount: -50);

        $response->assertOk();
        $this->assertTheServerTotalWasDebitedOnce();
    }

    public function test_a_wallet_payment_is_charged_the_server_total_even_when_the_client_says_it_paid_nothing(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'wallet', paidAmount: 0);

        $response->assertOk();
        $this->assertTheServerTotalWasDebitedOnce();
    }

    /**
     * The lines total nothing because THE SHELF says nothing, which since DR-7(a) is the only way they can.
     *
     * This case used to post `discounted_price: 0` against a product priced 40 and the server believed it. It no longer does: the v3 till
     * prices every line from the product it names (`App\Services\Pos\SellerApiCartPrice`), which is what stopped two units of a 100.00
     * product being sold for 2.00. So a posted zero reaches no total any more, and the condition this guard is about -- a sale whose own
     * lines total nothing -- is produced here by putting the product itself at nothing. A free item is a real row, and a wallet payment for
     * one is still a debit that is not positive, which is the refusal being proven.
     */
    public function test_a_wallet_payment_for_lines_that_total_nothing_is_refused_before_anything_is_written(): void
    {
        DB::table('products')->where('id', self::PRODUCT_ID)->update(['unit_price' => 0, 'discount' => 0]);

        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'wallet', paidAmount: 40, linePrice: 0);

        $this->assertRefusedAsAWrongPaidAmount($response);
        $this->assertNothingWasWritten();
    }

    public function test_a_positive_wallet_payment_places_the_order_and_debits_the_converted_amount(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'wallet', paidAmount: 40);

        $response->assertOk();
        $this->assertTheServerTotalWasDebitedOnce();
    }

    public function test_a_cash_payment_with_a_negative_paid_amount_is_refused_as_below_the_total_before_anything_is_written(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'cash', paidAmount: -50);

        $response->assertStatus(403);
        $this->assertNotEmpty($response->json('message'));
        $this->assertNothingWasWritten();
    }

    public function test_a_wallet_payment_method_in_another_case_debits_the_wallet_and_is_stored_as_wallet(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'Wallet', paidAmount: 40);

        $response->assertOk();
        $this->assertSame('wallet', DB::table('orders')->sole()->payment_method);
        $this->assertSame(self::WALLET_BALANCE - currencyConverter(amount: 40), $this->walletBalance());
        $entry = DB::table('wallet_transactions')->sole();
        $this->assertSame(['order_place', 40.0], [$entry->transaction_type, (float) $entry->debit]);
    }

    public function test_a_wallet_payment_method_in_another_case_with_a_negative_paid_amount_is_charged_the_server_total(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'Wallet', paidAmount: -50);

        $response->assertOk();
        $this->assertSame('wallet', DB::table('orders')->sole()->payment_method);
        $this->assertTheServerTotalWasDebitedOnce();
    }

    public function test_a_wallet_payment_method_with_surrounding_spaces_is_treated_as_wallet(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: ' wallet ', paidAmount: 40);

        $response->assertOk();
        $this->assertSame('wallet', DB::table('orders')->sole()->payment_method);
        $this->assertSame(self::WALLET_BALANCE - currencyConverter(amount: 40), $this->walletBalance());
        $this->assertSame(1, DB::table('wallet_transactions')->count());
    }

    public function test_a_payment_method_that_is_not_text_is_refused_before_anything_is_written(): void
    {
        foreach ([true, ['wallet'], 1] as $paymentMethod) {
            $response = $this->placeOrder(paymentMethod: $paymentMethod, paidAmount: 40);

            $response->assertStatus(422);
            $this->assertSame('payment_method', $response->json('errors.0.code'));
            $this->assertNotEmpty($response->json('errors.0.message'));
            $this->assertNothingWasWritten();
        }
    }

    /**
     * `offline_payment` and `cash_on_delivery` are the website's words. A counter sale stored under either was settled on its delivery as
     * money the platform had been given, and the shop could withdraw it: both are paid for at a checkout this till has nothing to do with.
     */
    public function test_a_payment_method_the_till_does_not_offer_is_refused_before_anything_is_written(): void
    {
        foreach (['offline_payment', 'cash_on_delivery', ' Offline_Payment ', 'mada'] as $paymentMethod) {
            $response = $this->placeOrder(paymentMethod: $paymentMethod, paidAmount: 40);

            $response->assertStatus(422);
            $this->assertSame('payment_method', $response->json('errors.0.code'));
            $this->assertNotEmpty($response->json('errors.0.message'));
            $this->assertNothingWasWritten();
        }
    }

    public function test_every_payment_method_the_sellers_app_offers_is_taken(): void
    {
        foreach (['cash', 'card', 'wallet'] as $sale => $paymentMethod) {
            $this->placeOrder(paymentMethod: $paymentMethod, paidAmount: 40)->assertOk();

            $this->assertSame($sale + 1, DB::table('orders')->count());
            $this->assertSame($paymentMethod, DB::table('orders')->latest('id')->value('payment_method'));
        }
    }

    public function test_a_wallet_payment_for_a_walk_in_customer_is_refused_before_anything_is_written(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'wallet', paidAmount: 40, customerId: self::WALK_IN_CUSTOMER_ID);

        $response->assertStatus(403);
        $this->assertSame('customer_id', $response->json('errors.0.code'));
        $this->assertNotEmpty($response->json('errors.0.message'));
        $this->assertNothingWasWritten();
    }

    public function test_a_cash_payment_for_a_walk_in_customer_is_placed_as_before(): void
    {
        $this->assertNothingWasWritten();

        $response = $this->placeOrder(paymentMethod: 'cash', paidAmount: 40, customerId: self::WALK_IN_CUSTOMER_ID);

        $response->assertOk();
        $order = DB::table('orders')->sole();
        $this->assertSame(['cash', 'paid'], [$order->payment_method, $order->payment_status]);
        $this->assertSame(self::STOCK - 1, $this->stock());
        $this->assertSame(0, DB::table('wallet_transactions')->count());
        $this->assertSame(self::WALLET_BALANCE, $this->walletBalance());
    }
}
