<?php

namespace Tests\Feature\Pos;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Security\BuildsSellerApiPosWorld;
use Tests\TestCase;

/**
 * What the SELLER APP's till charges: the server's own total, from the shelf.
 *
 * `Tests\Feature\Pos\PosTillServerTotalTest` pins that rule for the admin and the vendor till -- "the figure was the browser's" -- and
 * its `tills()` provider reaches those two only. `DEFERRED_RISKS.md` row DR-7 (SEC-E20-04) files the third till as a TEST GAP. It was
 * not a test gap. Measured here at the base of this change, by posting it:
 *
 *  - two units of a product whose shelf price is **100.00**, with `discounted_price: 1`, were sold for **2.00** -- `orders.order_amount`
 *    2, `orders.paid_amount` 2, status 200, the stock taken and the receipt printed;
 *  - the same cart posting a LARGER figure was charged the larger figure;
 *  - and `order_details.price`, `.discount` and `.tax` were the posted figures too, so the lines agreed with the wrong total.
 *
 * Every money figure of the sale came out of the request body. `cartRefusalResponse()` asked whether the product existed, whose it was,
 * whether there was stock, whether the order mixed selling companies and whether the market may still sell -- and nothing asked what the
 * goods cost.
 *
 * The repair is {@see \App\Services\Pos\SellerApiCartPrice}: the apportioning the PRICING endpoint already did, moved out whole so the
 * SALE does it too. The seller app does not edit a priced line -- it stores the server's own answer and posts it straight back -- so
 * nothing is taken away from the till; the echo is simply no longer believed.
 *
 * Driven through `api/v3/seller/pos/place-order` with the body the app's own `PlaceOrderBody` sends, in the world
 * `SellerApiPosOwnershipTest` drives. What is read back is the order row, the order lines and the shelf.
 */
class TheSellerApiTillChargesTheShelfsFigureTest extends TestCase
{
    use BuildsSellerApiPosWorld;

    /** The shelf price of every product this world holds. */
    private const SHELF = 100.0;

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

    // ---- the figure the sale is charged -------------------------------------------------------------------------------

    public function test_a_cart_posting_a_price_below_the_shelfs_is_charged_the_shelfs(): void
    {
        $this->sell(quantity: 2, postedPrice: 1.0, tendered: 500.0)->assertOk();

        self::assertSame(200.0, $this->orderAmount(), 'two units of a 100.00 product cost 200.00, whatever the body said');
    }

    public function test_a_cart_posting_a_price_above_the_shelfs_is_charged_the_shelfs(): void
    {
        $this->sell(quantity: 2, postedPrice: 5000.0, tendered: 20000.0)->assertOk();

        self::assertSame(200.0, $this->orderAmount(), 'a client cannot charge a customer more than the goods cost either');
    }

    public function test_a_cart_posting_the_shelfs_own_price_is_charged_exactly_what_it_always_was(): void
    {
        $this->sell(quantity: 2, postedPrice: self::SHELF, tendered: 500.0)->assertOk();

        self::assertSame(200.0, $this->orderAmount(), 'an honest body must still be sold at the same figure');
    }

    /** The cash gate reads the server's total now, so a till tendering what the CLIENT said the cart costs is refused. */
    public function test_cash_short_of_the_shelfs_total_is_refused_and_writes_no_order(): void
    {
        $response = $this->sell(quantity: 2, postedPrice: 1.0, tendered: 2.0);

        self::assertSame(403, $response->status());
        self::assertSame(0, DB::table('orders')->count(), 'an order was written for a sale the cash did not cover');
        self::assertSame(50, $this->shelfStock(), 'stock was taken for a refused sale');
    }

    // ---- and the figures on the lines ---------------------------------------------------------------------------------

    public function test_the_lines_record_the_shelfs_price_and_discount_and_not_the_posted_ones(): void
    {
        $this->sell(quantity: 2, postedPrice: 1.0, tendered: 500.0)->assertOk();

        $line = DB::table('order_details')->first();
        self::assertNotNull($line, 'the sale wrote no line');
        self::assertSame(self::SHELF, (float) $line->price, "the line's own price is the shelf's");
        self::assertSame(0.0, (float) $line->discount, 'the product carries no discount in this world, and the body cannot invent one');
        self::assertSame(0.0, (float) $line->tax, 'tax is included in this world, so the charged tax is nil whatever the body said');
    }

    public function test_a_wallet_sale_debits_the_shelfs_total_and_not_the_posted_one(): void
    {
        $response = $this->sell(quantity: 2, postedPrice: 1.0, tendered: 2.0, customerId: self::CUSTOMER, paymentMethod: 'wallet');

        $response->assertOk();
        self::assertSame(200.0, $this->orderAmount());
        self::assertSame(
            800.0,
            (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'),
            'a wallet customer with 1000.00 who bought 200.00-worth is left with 800.00',
        );
    }

    /** A balance that covers the posted figure and not the real one is refused, and nothing is taken. */
    public function test_a_wallet_too_small_for_the_shelfs_total_is_refused(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 2]);

        $this->sell(quantity: 2, postedPrice: 1.0, tendered: 2.0, customerId: self::CUSTOMER, paymentMethod: 'wallet');

        self::assertSame(0, DB::table('orders')->count(), 'a sale was written against a wallet that cannot pay for it');
        self::assertSame(2.0, (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'));
        self::assertSame(50, $this->shelfStock());
    }

    // ---- the world ----------------------------------------------------------------------------------------------------

    private function sell(int $quantity, float $postedPrice, float $tendered, int $customerId = 0, string $paymentMethod = 'cash'): TestResponse
    {
        $line = [
            'id' => self::OWN_PRODUCT, 'quantity' => $quantity, 'variant' => null, 'variant_key' => null,
            'digital_variation_price' => 0, 'variation' => [],
            // Every one of these four is a MONEY figure the sale used to believe.
            'price' => $postedPrice, 'discounted_price' => $postedPrice, 'discount' => 0, 'applied_tax_amount' => 0,
        ];

        return $this->sellerApi('POST', 'pos/place-order', [
            'customer_id' => $customerId, 'payment_method' => $paymentMethod, 'paid_amount' => $tendered,
            'cart' => [$line], 'modified_cart' => [$line],
            'coupon_discount_amount' => 0, 'extra_discount' => 0, 'extra_discount_type' => 'amount',
        ]);
    }

    private function orderAmount(): float
    {
        return (float) DB::table('orders')->value('order_amount');
    }

    private function shelfStock(): int
    {
        return (int) DB::table('products')->where('id', self::OWN_PRODUCT)->value('current_stock');
    }
}
