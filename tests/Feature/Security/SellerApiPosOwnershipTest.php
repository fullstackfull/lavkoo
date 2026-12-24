<?php

namespace Tests\Feature\Security;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The seller app's point of sale prices a cart and then sells it. Both steps take product ids from the app, so each must sell only the
 * caller's own products: another seller's product, and the in-house shop's product whose user_id equals this seller's id, are neither
 * priced nor sold, and no stock is taken from them. A sale that names one product that is not the caller's is refused as a whole, and a
 * refused sale writes nothing: a customer whose wallet pays for it is not charged.
 */
class SellerApiPosOwnershipTest extends TestCase
{
    use BuildsSellerApiPosWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();
        $this->createPosTables();
        $this->seedProducts();
        $this->seedCustomerWithWallet();

        Cache::put('tax_system_type_vendor_with_vat', [
            'SystemTaxVat' => null, 'SystemTaxVatType' => 'order_wise', 'is_included' => 1, 'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect([]),
        ], 3600);
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    // ---- placing the order ----

    public function test_a_sale_cannot_sell_and_take_stock_from_another_sellers_product(): void
    {
        $response = $this->placeOrder([$this->line(self::OTHER_SELLERS_PRODUCT, quantity: 40)]);

        $this->assertSame([50, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertTrue($response->json('product_not_available'));
    }

    public function test_a_sale_cannot_sell_and_take_stock_from_the_in_house_product_sharing_the_sellers_id(): void
    {
        $response = $this->placeOrder([$this->line(self::IN_HOUSE_PRODUCT, quantity: 40)]);

        $this->assertSame([50, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertTrue($response->json('product_not_available'));
    }

    public function test_a_sale_naming_an_own_and_another_sellers_product_sells_neither(): void
    {
        $response = $this->placeOrder([$this->line(self::OWN_PRODUCT, quantity: 2), $this->line(self::OTHER_SELLERS_PRODUCT, quantity: 2)]);

        $this->assertSame([50, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertTrue($response->json('product_not_available'));
    }

    public function test_the_seller_can_still_sell_their_own_product(): void
    {
        $response = $this->placeOrder([$this->line(self::OWN_PRODUCT, quantity: 3)]);

        $this->assertSame(200, $response->getStatusCode());
        $orderId = $response->json('order_id');
        $this->assertNotNull($orderId);
        $this->assertSame([47, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([1, 1], $this->orderAndLineCounts());
        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame([self::SELLER, 'seller', 'POS'], [(int) $order->seller_id, $order->seller_is, $order->order_type]);
        $line = DB::table('order_details')->where('order_id', $orderId)->first();
        $this->assertSame([self::OWN_PRODUCT, self::SELLER, 3], [(int) $line->product_id, (int) $line->seller_id, (int) $line->qty]);
    }

    // ---- the quantity the stock allows ----

    /** @return iterable<string, array{string}> */
    public static function paymentMethods(): iterable
    {
        yield 'cash' => ['cash'];
        yield 'the customer\'s wallet' => ['wallet'];
    }

    #[DataProvider('paymentMethods')]
    public function test_a_sale_of_exactly_the_stock_on_hand_is_sold_and_one_more_is_refused(string $paymentMethod): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['current_stock' => 3]);

        $refused = $this->placeOrderPaidBy($paymentMethod, [$this->line(self::OWN_PRODUCT, quantity: 4)]);

        $this->assertTrue($refused->json('product_not_available'));
        $this->assertSame([3, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'a wallet debit was recorded');

        $sold = $this->placeOrderPaidBy($paymentMethod, [$this->line(self::OWN_PRODUCT, quantity: 3)]);

        $this->assertSame(200, $sold->getStatusCode());
        $this->assertNotNull($sold->json('order_id'));
        $this->assertSame([0, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([1, 1], $this->orderAndLineCounts());
    }

    // ---- the shapes of the cart the app sends ----

    /** @return iterable<string, array{array<string, mixed>}> a sale with no cart the app has priced */
    public static function salesWithoutAPricedCart(): iterable
    {
        yield 'no modified_cart' => [[]];
        yield 'a null modified_cart' => [['modified_cart' => null]];
        yield 'an empty modified_cart' => [['modified_cart' => []]];
    }

    /** @param array<string, mixed> $cart */
    #[DataProvider('salesWithoutAPricedCart')]
    public function test_a_cash_sale_without_a_priced_cart_is_refused_and_writes_nothing(array $cart): void
    {
        $response = $this->sellerApi('POST', 'pos/place-order', ['customer_id' => 0, 'payment_method' => 'cash', 'paid_amount' => 500, 'cart' => [$this->line(self::OWN_PRODUCT, quantity: 2)]] + $cart);

        // This used to be answered with an ORDER: the line block was skipped and a row was stored with no lines,
        // order_amount 0 and paid_amount whatever was posted -- 500 here. The till now refuses a sale with no lines, so
        // the assertion that an order exists becomes the assertion that none does. What the test was really about, that
        // no line is written and no stock is taken, is unchanged and now strictly stronger.
        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->json('product_not_available'));
        $this->assertNull($response->json('order_id'));
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertSame([50, 50, 50], $this->stockOfEachProduct());
    }

    public function test_an_element_of_the_priced_cart_that_is_not_a_line_is_skipped(): void
    {
        $response = $this->placeOrder(['not a line', $this->line(self::OWN_PRODUCT, quantity: 2)]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotNull($response->json('order_id'));
        $this->assertSame([1, 1], $this->orderAndLineCounts());
        $this->assertSame([48, 50, 50], $this->stockOfEachProduct());
    }

    // ---- a sale paid from the customer's wallet ----

    public function test_a_wallet_sale_naming_another_sellers_product_is_refused_before_the_customer_is_charged(): void
    {
        $response = $this->placeWalletOrder([$this->line(self::OTHER_SELLERS_PRODUCT, quantity: 2)]);

        $this->assertWalletUntouched();
        $this->assertSame([50, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertTrue($response->json('product_not_available'));
    }

    public function test_a_wallet_sale_naming_the_in_house_product_sharing_the_sellers_id_is_refused_before_the_customer_is_charged(): void
    {
        $response = $this->placeWalletOrder([$this->line(self::IN_HOUSE_PRODUCT, quantity: 2)]);

        $this->assertWalletUntouched();
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertTrue($response->json('product_not_available'));
    }

    public function test_a_wallet_sale_naming_an_own_and_another_sellers_product_is_refused_before_the_customer_is_charged(): void
    {
        $response = $this->placeWalletOrder([$this->line(self::OWN_PRODUCT, quantity: 2), $this->line(self::OTHER_SELLERS_PRODUCT, quantity: 2)], paidAmount: 400);

        $this->assertWalletUntouched();
        $this->assertSame([50, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertTrue($response->json('product_not_available'));
    }

    public function test_a_wallet_sale_of_more_than_the_stock_is_refused_before_the_customer_is_charged(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['current_stock' => 1]);

        $response = $this->placeWalletOrder([$this->line(self::OWN_PRODUCT, quantity: 2)]);

        $this->assertWalletUntouched();
        $this->assertSame([1, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([0, 0], $this->orderAndLineCounts());
        $this->assertTrue($response->json('product_not_available'));
    }

    public function test_the_seller_can_still_sell_their_own_product_for_the_customers_wallet_which_is_debited_once(): void
    {
        $response = $this->placeWalletOrder([$this->line(self::OWN_PRODUCT, quantity: 2)]);

        $this->assertSame(200, $response->getStatusCode());
        $orderId = $response->json('order_id');
        $this->assertNotNull($orderId);
        $this->assertEqualsWithDelta(800.0, $this->walletBalanceOfTheCustomer(), 0.001);
        $transactions = DB::table('wallet_transactions')->get();
        $this->assertCount(1, $transactions);
        $this->assertSame([self::CUSTOMER, 'order_place_in_pos'], [(int) $transactions[0]->user_id, $transactions[0]->reference]);
        $this->assertEqualsWithDelta(200.0, (float) $transactions[0]->debit, 0.001);
        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame([self::SELLER, self::CUSTOMER, 'wallet', 'POS'], [(int) $order->seller_id, (int) $order->customer_id, $order->payment_method, $order->order_type]);
        $this->assertSame([48, 50, 50], $this->stockOfEachProduct());
        $this->assertSame([1, 1], $this->orderAndLineCounts());
    }

    public function test_a_wallet_sale_the_balance_cannot_pay_still_asks_for_balance_and_writes_nothing(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 100]);

        $response = $this->placeWalletOrder([$this->line(self::OWN_PRODUCT, quantity: 2)]);

        $this->assertTrue($response->json('need_balance'));
        $this->assertEqualsWithDelta(100.0, $this->walletBalanceOfTheCustomer(), 0.001);
        $this->assertSame(0, DB::table('wallet_transactions')->count());
        $this->assertSame([0, 0], $this->orderAndLineCounts());
    }

    // ---- pricing the cart ----

    public function test_the_cart_of_another_sellers_product_is_not_priced(): void
    {
        $response = $this->sellerApi('POST', 'pos/get-tax-amount', $this->cart([self::OTHER_SELLERS_PRODUCT]));

        $this->assertNull($response->json('modified_cart'), 'the other seller\'s product was priced');
        $this->assertNotFound($response, code: 'product');
    }

    public function test_the_cart_of_the_in_house_product_sharing_the_sellers_id_is_not_priced(): void
    {
        $response = $this->sellerApi('POST', 'pos/get-tax-amount', $this->cart([self::IN_HOUSE_PRODUCT]));

        $this->assertNull($response->json('modified_cart'), 'the in-house product was priced');
        $this->assertNotFound($response, code: 'product');
    }

    public function test_the_seller_can_still_price_a_cart_of_their_own_product(): void
    {
        $response = $this->sellerApi('POST', 'pos/get-tax-amount', $this->cart([self::OWN_PRODUCT]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([self::OWN_PRODUCT], array_column($response->json('modified_cart'), 'id'));
        $this->assertEqualsWithDelta(100.0, (float) $response->json('modified_cart.0.price'), 0.001);
    }

    // ---- helpers ----

    private function assertNotFound(TestResponse $response, string $code): void
    {
        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame($code, $response->json('errors.0.code'));
    }

    /** @param list<array<string, mixed>|string> $lines */
    private function placeOrder(array $lines): TestResponse
    {
        return $this->sellerApi('POST', 'pos/place-order', ['customer_id' => 0, 'payment_method' => 'cash', 'paid_amount' => 500, 'cart' => $lines, 'modified_cart' => $lines]);
    }

    /** @param list<array<string, mixed>> $lines */
    private function placeOrderPaidBy(string $paymentMethod, array $lines): TestResponse
    {
        return $paymentMethod === 'wallet' ? $this->placeWalletOrder($lines) : $this->placeOrder($lines);
    }

    /** @param list<array<string, mixed>> $lines */
    private function placeWalletOrder(array $lines, float $paidAmount = 200): TestResponse
    {
        return $this->sellerApi('POST', 'pos/place-order', ['customer_id' => self::CUSTOMER, 'payment_method' => 'wallet', 'paid_amount' => $paidAmount, 'cart' => $lines, 'modified_cart' => $lines]);
    }

    private function assertWalletUntouched(): void
    {
        $this->assertEqualsWithDelta(1000.0, $this->walletBalanceOfTheCustomer(), 0.001, 'the customer was charged');
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'a wallet debit was recorded');
    }

    private function walletBalanceOfTheCustomer(): float
    {
        return (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance');
    }

    /** @return array<string, mixed> */
    private function line(int $productId, int $quantity): array
    {
        return [
            'id' => $productId, 'quantity' => $quantity, 'variant' => null, 'variant_key' => null, 'digital_variation_price' => 0,
            'price' => 100, 'discounted_price' => 100, 'discount' => 0, 'applied_tax_amount' => 0, 'variation' => [],
        ];
    }

    /**
     * `extra_discount_type` is a closed pair of two values and nothing else. The seller app's till offers them from a
     * literal list -- `DropdownButton<String>(items: <String>['amount','percent'] ...)` in
     * `lavkooappseller/lib/features/pos/widgets/extra_discount_and_coupon_dialog_widget.dart:49`, defaulting to
     * `'amount'` in `coupon_discount_controller.dart:30` -- and hands whatever the seller picked to
     * `PlaceOrderBody.extraDiscountType` (`pos_screen.dart:823`), which is the body of this very endpoint. The panel's
     * own till offers the same two in a `<select>` (`_add-discount.blade.php:14,18`, admin and vendor alike). This
     * fixture said `'flat'` while nothing was validated, and `2f3e669b` then wrote the pair down as a rule.
     *
     * @param list<int> $productIds
     * @return array<string, mixed>
     */
    private function cart(array $productIds): array
    {
        return [
            'cart' => array_map(fn (int $productId) => $this->line($productId, quantity: 1), $productIds),
            'coupon_discount_amount' => 0, 'extra_discount' => 0, 'extra_discount_type' => 'amount',
        ];
    }

    /** @return array{0: int, 1: int, 2: int} stock of the own, the other seller's and the in-house product */
    private function stockOfEachProduct(): array
    {
        return array_map(
            fn (int $productId) => (int) DB::table('products')->where('id', $productId)->value('current_stock'),
            [self::OWN_PRODUCT, self::OTHER_SELLERS_PRODUCT, self::IN_HOUSE_PRODUCT],
        );
    }

    /** @return array{0: int, 1: int} orders and order lines written */
    private function orderAndLineCounts(): array
    {
        return [DB::table('orders')->count(), DB::table('order_details')->count()];
    }

}
