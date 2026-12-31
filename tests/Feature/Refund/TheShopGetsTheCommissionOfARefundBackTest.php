<?php

namespace Tests\Feature\Refund;

use App\Services\DiscountShares\OrderDiscountShares;
use App\Services\Marketplace\TheLedgerFollowsAnEdit;
use App\Services\Refund\TheCommissionOfARefund;
use App\Services\Storefront\CouponCountry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\ReadsEveryRowOfTheBooks;

/**
 * `gcc.refunds.the_shop_gets_the_commission_back`: a sale of two lines through the real checkout, delivered and given back line by line. After every step the
 * wallet of the shop holds what its ledger says and the tax of what is still sold, and the platform has earned the commission of that and no more.
 */
class TheShopGetsTheCommissionOfARefundBackTest extends ApiAddressTestCase
{
    use BuildsStorefrontCouponWorld;
    use BuildsTheSettlementTables;
    use FollowsASaleThroughTheSellersAccounts;
    use ReadsEveryRowOfTheBooks;

    /** A riyal commission is recorded for a line with four places and charged to an order with two, so between a sale and its last refund they stand this close. */
    private const HALF_A_HALALA = 0.005;

    private const MIGRATION = 'migrations/2027_03_02_101600_add_commission_given_back_to_refund_transactions_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheLedgerOfTheCustomersWallet();
        // products.category_id is a column of the dump; the shelf of this world leaves it out.
        foreach (array_diff(['category_id', 'sub_category_id', 'sub_sub_category_id'], Schema::getColumnListing('products')) as $level) {
            Schema::table('products', static fn (Blueprint $table) => $table->string($level)->nullable());
        }
        if (is_file(database_path(self::MIGRATION))) {
            (require database_path(self::MIGRATION))->up();
        }
        config([TheCommissionOfARefund::SETTING => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, int, float, float, int}> the storefront, its product, the price of a unit, what is off it and its tax */
    public static function sales(): iterable
    {
        yield 'dinars' => ['KW', self::KUWAITI_PRODUCT, 12.345, 0.125, self::MUNICIPALITY_FEE];
        yield 'riyals' => ['SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT];
    }

    #[DataProvider('sales')]
    public function test_a_sale_given_back_whole_leaves_the_shop_where_it_was(string $country, int $productId, float $price, float $discount, int $tax): void
    {
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: $price, discount: $discount, tax: $tax);
        $this->deliverTheOrder($order);
        $this->assertTheBooksAgree($order);
        $commission = $this->commissionOf($order);
        $this->assertGreaterThan(0, $commission);
        $this->assertSame([$commission, $commission], $this->commissionInTheWallets());

        $this->returnTheGoodsOf($order);

        $this->assertTheBooksAgree($order);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->onTheLedger()]);
        $this->assertSame([0.0, 0.0], $this->commissionInTheWallets());
        $this->assertSame([$commission], $this->givenBack());
    }

    #[DataProvider('sales')]
    public function test_a_sale_given_back_line_by_line_agrees_after_each_and_ends_where_it_began(
        string $country, int $productId, float $price, float $discount, int $tax,
    ): void {
        $order = $this->sellThreeLines($country, $productId, $price, $discount, $tax);
        $this->deliverTheOrder($order);
        $this->assertTheBooksAgree($order);
        $commission = $this->commissionOf($order);

        foreach (DB::table('order_details')->where('order_id', $order->id)->orderByDesc('id')->pluck('id') as $line) {
            $this->giveBackTheLine($order, $line);
            $this->assertTheBooksAgree($order);
        }

        $this->assertCount(3, $this->givenBack());
        $this->assertSame($commission, round(array_sum($this->givenBack()), 4));
        $this->assertSame([[0.0, 0.0], [0.0, 0.0]], [[$this->earned(), $this->onTheLedger()], $this->commissionInTheWallets()]);
    }

    /** An order that was edited is charged another commission than its lines record: the same share of it comes back, and the last refund clears it. */
    public function test_what_comes_back_is_a_share_of_what_the_wallet_was_charged(): void
    {
        $order = $this->sellThreeLines('SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT);
        $charged = round(2 * $this->commissionOf($order), 4);
        DB::table('orders')->where('id', $order->id)->update(['admin_commission' => $charged]);
        $this->deliverTheOrder($order);
        $this->assertSame([$charged, $charged], $this->commissionInTheWallets());

        $lines = DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->pluck('id');
        $this->giveBackTheLine($order, $lines[0]);
        $first = DB::table('order_item_commissions')->where('order_details_id', $lines[0])->value('commission_amount');
        $this->assertEqualsWithDelta(2 * $first, $this->givenBack()[0], self::HALF_A_HALALA);

        $this->giveBackTheLine($order, $lines[1]);
        $this->giveBackTheLine($order, $lines[2]);
        $this->assertSame([$charged, 0.0], [round(array_sum($this->givenBack()), 4), $this->earned()]);
    }

    /** @return iterable<string, array{string, int}> */
    public static function storefronts(): iterable
    {
        yield 'dinars' => ['KW', self::KUWAITI_PRODUCT];
        yield 'riyals' => ['SA', self::SAUDI_PRODUCT];
    }

    /** A line that an edit added while the ledger did not follow edits has no commission recorded, and is part of the sale all the same. */
    #[DataProvider('storefronts')]
    public function test_a_line_nothing_is_recorded_of_is_part_of_what_was_sold(string $country, int $productId): void
    {
        config([TheLedgerFollowsAnEdit::SETTING => false]);
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: 10);
        $added = $this->anotherProductLike($productId, price: 90);
        $this->saveTheOrderAs($order, [$productId => 10, $added => 90]);
        $this->deliverTheOrder($order);
        $this->assertSame([7.5, 7.5], $this->commissionInTheWallets());
        $this->assertSame(1, DB::table('order_item_commissions')->where('order_id', $order->id)->count());

        $lines = DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->pluck('id', 'product_id');
        $this->giveBackTheLine($order, $lines[$productId]);
        $this->assertSame([[0.75], [6.75, 6.75]], [$this->givenBack(), $this->commissionInTheWallets()], 'a tenth of the sale went back');
        $this->assertSame(83.25, $this->earned(), 'the line that is still sold, less its own commission');

        $this->giveBackTheLine($order, $lines[$added]);
        $this->assertSame([[0.75, 6.75], 0.0, [0.0, 0.0]], [$this->givenBack(), $this->earned(), $this->commissionInTheWallets()]);
    }

    /** A line that an edit made larger is charged more than is recorded of it, so what is recorded does not say what share of the order it is. */
    public function test_a_line_that_is_worth_more_than_is_recorded_gives_back_what_it_is_worth(): void
    {
        config([TheLedgerFollowsAnEdit::SETTING => false]);
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 10);
        $other = $this->anotherProductLike(self::SAUDI_PRODUCT, price: 10);
        DB::table('order_item_commissions')->update(['commissionable_amount' => 2, 'commission_amount' => 0.15]);
        $this->saveTheOrderAs($order, [self::SAUDI_PRODUCT => 10, $other => 10]);
        DB::table('order_item_commissions')->insert(
            ['order_details_id' => DB::table('order_details')->max('id'), 'product_id' => $other]
            + array_diff_key(['commissionable_amount' => 10, 'commission_amount' => 0.75] + (array) DB::table('order_item_commissions')->sole(), ['id' => 0]),
        );
        $this->deliverTheOrder($order);

        $this->giveBackTheLine($order, DB::table('order_details')->min('id'));

        $this->assertSame([0.75], $this->givenBack(), 'half of what the order was charged');
    }

    /** The customer paid less than the shop's price because of a coupon. All of what they paid went back, so all of the commission does, in both books. */
    #[DataProvider('storefronts')]
    public function test_a_sale_with_a_coupon_of_the_shops_given_back_whole_leaves_nothing_in_either(string $country, int $productId): void
    {
        $order = $this->sellWithACoupon($country, $productId, bearer: 'seller');
        $this->assertSame([90.0, 6.75], [$this->paidFor($order), $this->commissionOf($order)]);
        $this->deliverTheOrder($order);
        $this->assertSame(83.25, $this->earned());

        $this->returnTheGoodsOf($order);

        $this->assertSame([[0.0, 0.0], [0.0, 0.0]], [[$this->earned(), $this->onTheLedger()], $this->commissionInTheWallets()]);
        $this->assertSame([6.75], $this->givenBack());
    }

    #[DataProvider('storefronts')]
    public function test_the_lines_of_a_sale_with_a_coupon_give_back_their_own_part_of_the_commission(string $country, int $productId): void
    {
        $code = $this->aCouponOfTen($country, bearer: 'seller');
        $order = $this->sellThreeLines($country, $productId, 40.5, 0, null, $code);
        $this->deliverTheOrder($order);
        $commission = $this->commissionOf($order);
        $recorded = DB::table('order_item_commissions')->where('order_id', $order->id)->pluck('commission_amount', 'order_details_id');

        foreach ($recorded->keys() as $given => $line) {
            $this->giveBackTheLine($order, $line);
            $this->assertEqualsWithDelta($commission * $recorded[$line] / $recorded->sum(), $this->givenBack()[$given], self::HALF_A_HALALA);
        }

        $this->assertSame([[0.0, 0.0], [0.0, 0.0]], [[$this->earned(), $this->onTheLedger()], $this->commissionInTheWallets()]);
        $this->assertSame($commission, round(array_sum($this->givenBack()), 4));
    }

    /**
     * What the platform took off the price it paid the shop itself, and a refund leaves that with the shop. The two books say so alike. This is the rule of
     * 2026-12-23, and the rule still of every order that has no record of who paid for its discounts.
     */
    #[DataProvider('storefronts')]
    public function test_a_sale_with_a_discount_of_the_platforms_given_back_whole_ends_at_one_figure(string $country, int $productId): void
    {
        $order = $this->sellWithACoupon($country, $productId, bearer: 'inhouse');
        $this->deliverTheOrder($order);
        $this->returnTheGoodsOf($order);
        $this->assertSame([[10.0, 10.0], [0.0, 0.0]], [[$this->earned(), $this->onTheLedger()], $this->commissionInTheWallets()], 'a coupon');

        DB::table('seller_wallets')->update(['total_earning' => 1000]);
        DB::table('vendor_ledger_entries')->delete();
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: 100);
        DB::table('orders')->where('id', $order->id)->update(['refer_and_earn_discount' => 10, 'order_amount' => $order->order_amount - 10]);
        $this->deliverTheOrder($order);
        $this->returnTheGoodsOf($order);
        $this->assertSame([[10.0, 10.0], [0.0, 0.0]], [[$this->earned(), $this->onTheLedger()], $this->commissionInTheWallets()], 'a referral');
    }

    /** The rule of 2026-12-26, beside it: the same sale with its referral discount on record leaves the shop nothing of it. */
    #[DataProvider('storefronts')]
    public function test_a_referral_discount_on_record_goes_back_to_the_platform(string $country, int $productId): void
    {
        $this->createTheSettlementTables();
        (require database_path('migrations/2027_03_25_100000_say_who_pays_for_a_discount.php'))->up();
        $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: 100);
        DB::table('orders')->where('id', $order->id)->update(['refer_and_earn_discount' => 10, 'order_amount' => $order->order_amount - 10]);
        app(OrderDiscountShares::class)->recordAPlacement(orderId: $order->id, lines: []);
        $this->deliverTheOrder($order);
        $this->returnTheGoodsOf($order);

        $this->assertSame([[0.0, 0.0], [0.0, 0.0]], [[$this->earned(), $this->onTheLedger()], $this->commissionInTheWallets()]);
    }

    /** A refund paid while the setting was off gave no commission back, and the refunds after it do not make up for it. */
    #[DataProvider('sales')]
    public function test_a_refund_paid_before_the_setting_was_on_is_not_touched(string $country, int $productId, float $price, float $discount, int $tax): void
    {
        $order = $this->sellThreeLines($country, $productId, $price, $discount, $tax);
        $this->deliverTheOrder($order);
        $commission = $this->commissionOf($order);
        $recorded = DB::table('order_item_commissions')->where('order_id', $order->id)->orderByDesc('commission_amount')->pluck('commission_amount', 'order_details_id');

        config([TheCommissionOfARefund::SETTING => false]);
        $this->giveBackTheLine($order, $recorded->keys()[0]);
        config([TheCommissionOfARefund::SETTING => true]);
        $this->giveBackTheLine($order, $recorded->keys()[1]);
        $this->giveBackTheLine($order, $recorded->keys()[2]);

        $ofTheFirst = (float) $recorded->first();
        $this->assertNull(DB::table('refund_transactions')->orderBy('id')->value('commission_given_back'));
        $this->assertEqualsWithDelta([0.0, ...$recorded->slice(1)->map(floatval(...))->values()], $this->givenBack(), self::HALF_A_HALALA);
        $this->assertEqualsWithDelta($commission - $ofTheFirst, array_sum($this->givenBack()), 0.0001);
        $this->assertEqualsWithDelta([-$ofTheFirst, 0.0], [$this->earned(), $this->onTheLedger()], 0.0001);
        $this->assertEqualsWithDelta([$ofTheFirst, $ofTheFirst], $this->commissionInTheWallets(), 0.0001, 'the platform keeps what it kept then');
    }

    /** A refund of a sale the shop is not paid for yet has nothing to give back, so the last refund after it was paid gives back that part as well. */
    public function test_a_refund_paid_before_the_shop_was_is_made_up_for_by_the_last(): void
    {
        $order = $this->sellThreeLines('SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT);
        $this->deliverTheOrder($order);
        $lines = DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->pluck('id');

        DB::table('order_transactions')->update(['status' => 'hold']);
        $this->giveBackTheLine($order, $lines[0]);
        $this->assertSame([0.0], $this->givenBack());
        DB::table('order_transactions')->update(['status' => 'disburse']);
        $this->giveBackTheLine($order, $lines[1]);
        $this->giveBackTheLine($order, $lines[2]);

        $this->assertSame([$this->commissionOf($order), 0.0], [round(array_sum($this->givenBack()), 4), $this->earned()]);
    }

    /** An order placed before commissions were recorded line by line: the share is that of the money of the sale that went back. */
    public function test_an_order_with_no_recorded_commission_gives_back_the_share_of_the_money(): void
    {
        $order = $this->sellThreeLines('SA', self::SAUDI_PRODUCT, 100.55, 2.15, self::VAT);
        DB::table('order_item_commissions')->delete();
        DB::table('vendor_ledger_entries')->delete();
        $charged = $this->commissionOf($order);
        $this->deliverTheOrder($order);

        foreach (DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->pluck('id') as $line) {
            $this->giveBackTheLine($order, $line);
        }

        $this->assertCount(3, array_filter($this->givenBack()));
        $this->assertSame([$charged, 0.0], [round(array_sum($this->givenBack()), 4), $this->earned()]);
    }

    /** The shop collected this cash itself: its earnings never held the sale or the commission, which is only counted as given. */
    public function test_cash_the_shop_collected_itself_has_only_its_count_put_right(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: 2.15, tax: self::VAT);
        DB::table('orders')->where('id', $order->id)->update(['shipping_responsibility' => 'sellerwise_shipping']);
        $this->deliverTheOrder($order);
        $before = $this->earned();
        $refund = $this->fileRefundOn(order: $order, customer: $order->customer);

        $this->approveTheRefund($refund);

        $this->assertSame([0.0, 0.0], $this->commissionInTheWallets());
        $this->assertSame(round($before - (float) $refund->amount, 4), $this->earned(), 'no more than the refund itself moves it');
    }

    /** No commission is invented: a sale that was charged none gives none back. */
    public function test_a_sale_that_was_charged_no_commission_gives_none_back(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: 2.15, tax: self::VAT);
        DB::table('orders')->where('id', $order->id)->update(['admin_commission' => 0]);
        $this->deliverTheOrder($order);

        $this->returnTheGoodsOf($order);

        $this->assertSame([[0.0, 0.0], [0.0]], [$this->commissionInTheWallets(), $this->givenBack()]);
    }

    /** The seller's own screens record what became of a refund and move no money, in the wallet or on the ledger, so the two still agree. */
    public function test_a_refund_closed_by_the_seller_moves_neither(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125);
        $this->deliverTheOrder($order);
        $refund = $this->fileRefundOn(order: $order, customer: $order->customer);
        $books = [$this->earned(), $this->onTheLedger(), $this->commissionInTheWallets()];

        $this->sellerApp('post', 'refund/refund-status-update', ['refund_status' => 'refunded', 'refund_request_id' => $refund->id])->assertOk();

        $this->assertSame('refunded', DB::table('refund_requests')->where('id', $refund->id)->value('status'));
        $this->assertSame($books, [$this->earned(), $this->onTheLedger(), $this->commissionInTheWallets()]);
        $this->assertTheBooksAgree($order);
    }

    public function test_before_its_migration_has_run_a_refund_is_what_it_was(): void
    {
        (require database_path(self::MIGRATION))->down();
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125);
        $this->deliverTheOrder($order);

        $this->returnTheGoodsOf($order);

        $this->assertSame(999.083, round(1000 + $this->earned(), 4));
    }

    public function test_the_migration_is_not_rolled_back_while_a_refund_says_what_it_gave_back(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125);
        $this->deliverTheOrder($order);
        $this->returnTheGoodsOf($order);

        $this->expectException(\RuntimeException::class);
        (require database_path(self::MIGRATION))->down();
    }

    /** As it ships: every row is the row of before, and the wallet of 1000 still ends at 999.083 dinars, or at 992.62 riyals. */
    public function test_as_shipped_every_row_is_the_row_of_before(): void
    {
        config([TheCommissionOfARefund::SETTING => (require base_path('config/gcc.php'))['refunds']['the_shop_gets_the_commission_back']]);

        $books = [];
        $ends = [];
        foreach (self::sales() as $money => [$country, $productId, $price, $discount, $tax]) {
            DB::table('seller_wallets')->update(['total_earning' => 1000]);
            $order = $this->sellThroughTheCheckout(country: $country, productId: $productId, price: $price, discount: $discount, tax: $tax);
            $this->deliverTheOrder($order);
            $this->returnTheGoodsOf($order);
            $ends[$money] = round(1000 + $this->earned(), 4);
            $books["{$money}, given back whole"] = $this->everyRowOfTheBooks();

            $order = $this->sellThreeLines($country, $productId, $price, $discount, $tax);
            $this->deliverTheOrder($order);
            $this->giveBackTheLine($order, DB::table('order_details')->where('order_id', $order->id)->max('id'));
            $books["{$money}, one line of three given back"] = $this->everyRowOfTheBooks();
        }

        $this->assertSame(['dinars' => 999.083, 'riyals' => 992.62], $ends);
        $this->assertTheBooksAreAsTheyWereRecorded('the-books-of-a-refund-as-shipped', $books);
    }

    /** What the wallet holds of the sales is what the ledger says of them and the tax of what is still sold, and the platform earned their commission. */
    private function assertTheBooksAgree(object $order): void
    {
        $taxStillCollected = DB::table('order_details')->where('order_id', $order->id)->where('refund_request', '!=', 4)->sum('tax');
        $slack = DB::table('orders')->where('id', $order->id)->value('currency_code') === 'KWD' ? 0.00001 : self::HALF_A_HALALA;
        $this->assertEqualsWithDelta($this->onTheLedger(), $this->earned() - $taxStillCollected, $slack, 'the wallet and the ledger');

        $kept = round($this->commissionOf($order) - array_sum($this->givenBack()), 4);
        $this->assertSame([$kept, $kept], $this->commissionInTheWallets(), 'the commission of what is still sold');

        $statement = $this->sellerApp('get', 'seller-center/statement')->assertOk()->json('summary.buckets.balance');
        $this->assertEqualsWithDelta($this->onTheLedger(), $statement, $slack, 'the statement');
    }

    /** Three lines of one shop in one order, at the price, at three times it and at one that leaves a part of a coin in the commission. */
    private function sellThreeLines(string $country, int $productId, float $price, float $discount, ?int $tax, ?string $coupon = null): object
    {
        $customer = $this->makeCustomer();
        $this->putTheLineInTheCartOf($customer, $country, $productId, $price, $discount, $tax);
        $product = (array) DB::table('products')->where('id', $productId)->sole();
        $line = (array) DB::table('carts')->where('customer_id', $customer->id)->sole();
        foreach ([['id' => $productId + 40, 'price' => 3 * $price], ['id' => $productId + 80, 'price' => $price - 1.11]] as $other) {
            $theSame = ['id' => $other['id'], 'slug' => 'line-' . $other['id'], 'code' => 'LINE' . $other['id'], 'unit_price' => $other['price']];
            DB::table('products')->updateOrInsert(['id' => $other['id']], $theSame + $product);
            foreach (DB::table('taxables')->where('taxable_id', $productId)->get() as $taxable) {
                DB::table('taxables')->insertOrIgnore(['taxable_id' => $other['id']] + array_diff_key((array) $taxable, ['id' => 0]));
            }
            DB::table('carts')->insert(['product_id' => $other['id'], 'price' => $other['price']] + array_diff_key($line, ['id' => 0]));
        }

        $this->asTheApp(customer: $customer, country: $country)->getJson('/api/v1/customer/order/place?coupon_code=' . $coupon)->assertOk();
        $order = $this->theOrderJustPlacedBy($customer);
        $this->assertSame(3, DB::table('order_details')->where('order_id', $order->id)->count());

        return $order;
    }

    /** One line of a hundred, with ten taken off by a coupon the customer typed. */
    private function sellWithACoupon(string $country, int $productId, string $bearer): object
    {
        $code = $this->aCouponOfTen($country, $bearer);
        $customer = $this->makeCustomer();
        $this->putTheLineInTheCartOf($customer, $country, $productId, 100);
        $this->asTheApp(customer: $customer, country: $country)->getJson('/api/v1/customer/order/place?coupon_code=' . $code)->assertOk();
        $order = $this->theOrderJustPlacedBy($customer);
        $this->assertSame([10.0, $bearer], [round((float) $order->discount_amount, 4), $order->coupon_discount_bearer]);

        return $order;
    }

    private function aCouponOfTen(string $country, string $bearer): string
    {
        // The settlement writes who paid for a coupon.
        $this->createTheSettlementTables();
        $this->runCouponCountryMigration();
        CouponCountry::flush();
        $code = "TEN-{$country}-{$bearer}";
        // The checkout asks the server's own clock for the day, which this world does not hold still.
        $this->giveCoupon(code: $code, country: $country, attributes: [
            'coupon_bearer' => $bearer, 'seller_id' => self::TILL_SELLER, 'discount' => 10, 'start_date' => '2020-01-01', 'expire_date' => '2099-12-31',
        ]);

        return $code;
    }

    private function paidFor(object $order): float
    {
        return round((float) $order->order_amount - (float) $order->shipping_cost, 4);
    }

    private function giveBackTheLine(object $order, int $line): void
    {
        $this->asCustomer($order->customer)
            ->postJson('/api/v1/customer/order/refund-store', ['order_details_id' => $line, 'amount' => 1, 'refund_reason' => 'Damaged on arrival'])
            ->assertOk();
        $this->flushHeaders();
        $this->approveTheRefund(DB::table('refund_requests')->where('order_details_id', $line)->sole());
        $this->flushHeaders();
    }

    private function commissionOf(object $order): float
    {
        return round((float) DB::table('orders')->where('id', $order->id)->value('admin_commission'), 4);
    }

    private function earned(): float
    {
        return round((float) DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->value('total_earning') - 1000, 4) + 0.0;
    }

    private function onTheLedger(): float
    {
        return round((float) DB::table('vendor_ledger_entries')->sum(DB::raw('credit - debit')), 4) + 0.0;
    }

    /** @return array{float, float} what the shop is counted to have given and what the platform is counted to have earned */
    private function commissionInTheWallets(): array
    {
        return [
            round((float) DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->value('commission_given'), 4) + 0.0,
            round((float) DB::table('admin_wallets')->where('admin_id', 1)->sum('commission_earned'), 4) + 0.0,
        ];
    }

    /** @return list<float> what each refund gave back of the commission */
    private function givenBack(): array
    {
        return DB::table('refund_transactions')->orderBy('id')->pluck('commission_given_back')->map(static fn (mixed $amount): float => round((float) $amount, 4))->all();
    }
}
