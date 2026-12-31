<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Http\Controllers\Admin\POS\POSOrderController as AdminPanelTill;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorPanelTill;
use App\Models\User;
use App\Services\Money\MoneyRules;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsWhatAHandedOverSaleBooks;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/**
 * DEF-SHOP-37: a sale over the counter is delivered as it is written in the till of the seller app and notes the first day of its returns. Where the owner
 * switched it on, it also books with itself what a click on "delivered" would have booked a request later, once. In the till of either panel it is paid and waits, and a person says when it was handed over (the owner's word of 2026-12-30).
 *
 * The figures are worked by hand. Two units at 100.55 are 201.10; the coupon of 10.00 leaves 191.10. Every till is given the same goods and the same coupon.
 */
class ASaleOverTheCounterIsClosedAsItIsRungUpTest extends ApiAddressTestCase
{
    use BuildsLedgerTables;
    use BuildsWhatAHandedOverSaleBooks;
    use FollowsASaleThroughTheSellersAccounts;

    private const APP = 'the seller app';

    private const VENDOR = 'the vendor panel';

    private const ADMIN = 'the admin panel';

    private const PRICE = 100.55;

    private const COUPON = 'TENOFF';

    private const PAID = 191.10;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createWhatAHandedOverSaleBooks();
        $this->createTheTablesOfATill();
        $this->setSetting(type: MoneyRules::A_SALE_HANDED_OVER_IS_BOOKED, value: '1');
        $this->customer = $this->makeCustomer(['wallet_balance' => 1000, 'email' => 'counter@example.test', 'phone' => '+966500000001']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function tills(): array
    {
        return [self::APP => [self::APP], self::VENDOR => [self::VENDOR], self::ADMIN => [self::ADMIN]];
    }

    /** @return array<string, array{string}> */
    public static function tillsThatWait(): array
    {
        return array_diff_key(self::tills(), self::tillsThatClose());
    }

    /** @return array<string, array{string}> */
    public static function tillsThatClose(): array
    {
        return [self::APP => [self::APP]];
    }

    /** A customer nobody named is no hindrance: the status of their sale is changed by hand as well. */
    #[DataProvider('tillsThatWait')]
    public function test_a_sale_of_a_panel_is_paid_and_waits_until_a_person_says_it_was_handed_over(string $till): void
    {
        $walking = User::query()->forceCreate(['email' => User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT, 'f_name' => 'walking', 'phone' => '0']);
        DB::table('users')->where('id', $walking->id)->update(['id' => 0]);

        foreach ([null, 0] as $sales => $customerId) {
            DB::table('transactions')->delete();
            $order = $this->sell($till, 'instant', 'cash', customerId: $customerId);

            $this->assertSame(['pending', 'paid', 'cash', self::PAID], [$order->order_status, $order->payment_status, $order->payment_method, $this->figure($order->order_amount)]);
            $this->assertSame([[], 0], [$this->expenses(), DB::table('order_status_histories')->where('status', 'delivered')->count() - $sales]);

            $this->openTheAdminPanel();
            $this->postJson(route('admin.orders.status'), ['id' => $order->id, 'order_status' => 'delivered'])->assertOk();

            $books = $this->theBooksOf($order);
            $this->assertSame([['delivered', 'paid'], $this->theCouponIsWrittenOff($till), 1], [array_slice($books['order'], 0, 2), $this->expenses(), $books['history']]);
            $this->assertSame([['delivered', 'paid', '2026-12-10 09:00:00']], $this->linesOf($order));
        }
    }

    #[DataProvider('tillsThatClose')]
    public function test_as_shipped_it_moves_no_money_and_stands_in_no_report_of_it(string $till): void
    {
        $this->setSetting(type: MoneyRules::A_SALE_HANDED_OVER_IS_BOOKED, value: '0');
        $friend = $this->makeCustomer(['wallet_balance' => 0, 'email' => 'friend@example.test', 'phone' => '+966500000002']);
        DB::table('users')->where('id', $this->customer->id)->update(['referred_by' => $friend->id]);
        $this->setSetting(type: 'ref_earning_status', value: '1');
        $this->setSetting(type: 'ref_earning_exchange_rate', value: '15');
        $rowsOfMoney = static fn (): array => array_map(static fn (string $table): int => DB::table($table)->count(), ['transactions', 'order_transactions', 'seller_wallets', 'admin_wallets', 'wallet_transactions']);
        $before = $rowsOfMoney();

        $order = $this->sell($till, 'instant', 'cash');

        $this->assertSame([$before, 0.0], [$rowsOfMoney(), $this->figure(DB::table('users')->where('id', $friend->id)->value('wallet_balance'))]);
        $this->assertSame([['delivered', 'paid', '2026-12-10 09:00:00']], $this->linesOf($order));
        $this->assertSame(['delivered'], DB::table('order_status_histories')->where('order_id', $order->id)->pluck('status')->all());
    }

    #[DataProvider('tillsThatClose')]
    public function test_the_sale_is_delivered_and_paid_and_everything_of_it_is_booked_once(string $till): void
    {
        $order = $this->sell($till, 'instant', 'cash');

        $this->assertSame(['delivered', 'paid', 'cash', self::PAID], [$order->order_status, $order->payment_status, $order->payment_method, $this->figure($order->order_amount)]);
        $this->assertSame([['delivered', 'paid', '2026-12-10 09:00:00']], $this->linesOf($order));
        $this->assertSame([98, [-2]], $this->stock());
        $this->assertSame($this->theCouponIsWrittenOff($till), $this->expenses());
        $this->assertSame([], DB::table('order_transactions')->get()->all(), 'the drawer holds the money already');
        $this->assertSame([0.0, 0.0], $this->commissions(), 'no till charges one');
        $this->assertSame(['delivered'], DB::table('order_status_histories')->where('order_id', $order->id)->pluck('status')->all());
        $this->assertSame(0, DB::table('loyalty_point_transactions')->count(), 'a sale of a till records no points on its lines');
    }

    /** What the panel books when somebody marks a sale delivered is measured on one that was sold for delivery and paid by card. */
    #[DataProvider('tillsThatClose')]
    public function test_it_books_what_marking_it_delivered_would_have_booked(string $till): void
    {
        $sentHome = $this->sell($till, 'delivery', 'card');
        $this->assertSame([], $this->expenses());
        $this->deliverTheOrder($sentHome);
        $marked = $this->theBooksOf($sentHome);
        $wallets = $this->wallets();

        $handedOver = $this->sell($till, 'instant', 'card');

        $this->assertSame($marked, $this->theBooksOf($handedOver));
        $this->assertSame($wallets, $this->wallets(), 'neither way of closing it moves a wallet for a sale paid at the counter');
        $this->assertCount(count($this->theCouponIsWrittenOff($till)) * 2, $this->expenses());
    }

    /** The button is still on the list of the orders, and pressing it on a closed sale must not book it again. */
    #[DataProvider('tillsThatClose')]
    public function test_marking_a_closed_sale_delivered_books_nothing_more(string $till): void
    {
        $order = $this->sell($till, 'instant', 'cash');
        $before = [$this->theBooksOf($order), $this->wallets(), $this->stock(), $this->expenses()];

        $this->openTheAdminPanel();
        $this->postJson(route('admin.orders.status'), ['id' => $order->id, 'order_status' => 'delivered']);

        $this->assertSame($before, [$this->theBooksOf($order), $this->wallets(), $this->stock(), $this->expenses()]);
    }

    #[DataProvider('tills')]
    public function test_the_wallet_of_the_customer_is_debited_once(string $till): void
    {
        $order = $this->sell($till, 'instant', 'wallet');

        $this->assertSame([$till === self::APP ? 'delivered' : 'pending', 'paid'], [$order->order_status, $order->payment_status]);
        $this->assertSame([self::PAID], DB::table('wallet_transactions')->pluck('debit')->map($this->figure(...))->all());
        $this->assertSame(808.9, $this->figure(DB::table('users')->where('id', $this->customer->id)->value('wallet_balance')), '1000.00 less 191.10');
    }

    /** Nobody could mark the sale of a nameless customer delivered, so it stayed open for good. */
    #[DataProvider('tillsThatClose')]
    public function test_a_sale_to_nobody_in_particular_is_closed_too(string $till): void
    {
        $order = $this->sell($till, 'instant', 'cash', customerId: 0);

        $this->assertSame([0, 'delivered', 'paid'], [(int) $order->customer_id, $order->order_status, $order->payment_status]);
        $this->assertSame([['delivered', 'paid', '2026-12-10 09:00:00']], $this->linesOf($order));
    }

    #[DataProvider('tillsThatClose')]
    public function test_whoever_brought_the_customer_is_thanked_on_their_first_sale_and_not_on_the_second(string $till): void
    {
        $friend = $this->makeCustomer(['wallet_balance' => 0, 'email' => 'friend@example.test', 'phone' => '+966500000002']);
        DB::table('users')->where('id', $this->customer->id)->update(['referred_by' => $friend->id]);
        $this->setSetting(type: 'ref_earning_status', value: '1');
        $this->setSetting(type: 'ref_earning_exchange_rate', value: '15');

        $this->sell($till, 'instant', 'cash');
        $this->sell($till, 'instant', 'cash');

        $this->assertSame(15.0, $this->figure(DB::table('users')->where('id', $friend->id)->value('wallet_balance')));
    }

    /** Only a sale over the counter is closed: one that goes to a door is pending, and its cash is collected there. */
    #[DataProvider('tills')]
    public function test_a_sale_for_delivery_starts_pending(string $till): void
    {
        $order = $this->sell($till, 'delivery', 'cash');

        $this->assertSame(['pending', 'unpaid', 'cash_on_delivery'], [$order->order_status, $order->payment_status, $order->payment_method]);
        $this->assertSame([['pending', 'unpaid', null]], $this->linesOf($order));
        $this->assertSame([98, [-2]], $this->stock());
        $this->assertSame([[], 0], [$this->expenses(), DB::table('order_status_histories')->where('status', 'delivered')->count()]);
    }

    // ---- the tills -------------------------------------------------------------------------------------------------------------------

    private function sell(string $till, string $fulfillment, string $payment, ?int $customerId = null): object
    {
        $customerId ??= (int) $this->customer->id;
        $before = DB::table('orders')->max('id') ?? 0;
        $this->giveTheTillItsOwnStock(productId: self::SAUDI_PRODUCT);
        DB::table('products')->where('id', self::SAUDI_PRODUCT)->update([
            'unit_price' => self::PRICE, 'discount' => 0, 'current_stock' => 100,
            ...($till === self::ADMIN ? ['added_by' => 'admin', 'user_id' => 1] : []),
        ]);
        DB::table('stock_movements')->delete();

        $till === self::APP
            ? $this->ringUpInTheApp($fulfillment, $payment, $customerId)
            : $this->ringUpInAPanel($till === self::ADMIN ? AdminPanelTill::class : VendorPanelTill::class, $fulfillment, $payment, $customerId);

        return DB::table('orders')->where('id', '>', $before)->sole();
    }

    private function ringUpInTheApp(string $fulfillment, string $payment, int $customerId): void
    {
        $line = [
            'id' => self::SAUDI_PRODUCT, 'quantity' => 2, 'price' => self::PRICE, 'discount' => 0, 'variant' => '', 'variant_key' => null,
            'digital_variation_price' => 0, 'variation' => [],
        ];

        $this->sellerApp('post', 'pos/place-order', [
            'cart' => [$line], 'modified_cart' => [$line], 'customer_id' => $customerId, 'payment_method' => $payment, 'paid_amount' => self::PAID,
            'coupon_code' => self::COUPON, 'coupon_discount_amount' => 10, 'extra_discount' => 0, 'extra_discount_type' => 'amount', 'fulfillment' => $fulfillment,
        ])->assertOk();
    }

    /** @param class-string $panel */
    private function ringUpInAPanel(string $panel, string $fulfillment, string $payment, int $customerId): void
    {
        $cartId = $customerId === 0 ? 'walking-customer-1' : 'saved-customer-' . $customerId;
        session([
            SessionKey::CURRENT_USER => $cartId, SessionKey::CART_NAME => [$cartId],
            $cartId => [[
                'id' => self::SAUDI_PRODUCT, 'customerId' => $customerId, 'customerOnHold' => false, 'quantity' => 2, 'price' => self::PRICE, 'name' => 'A till line',
                'productType' => 'physical', 'image' => null, 'discount' => 0, 'variant' => '', 'variations' => [],
            ], 'coupon_code' => self::COUPON, 'coupon_discount' => 10, 'coupon_bearer' => $panel === AdminPanelTill::class ? 'inhouse' : 'seller'],
        ]);
        $this->signInAtTheTillOf(tillClass: $panel, sellerId: self::TILL_SELLER);

        app($panel)->placeOrder(Request::create('/pos/order-place', 'POST', [
            'amount' => self::PAID, 'type' => $payment, 'fulfillment' => $fulfillment, 'paid_amount' => self::PAID,
        ]));
    }

    // ---- what is read ----------------------------------------------------------------------------------------------------------------

    /** The shop bears its own coupon, so it pays the platform nothing and the expense says so. A coupon of the platform's own goods is no expense of a shop. */
    private function theCouponIsWrittenOff(string $till): array
    {
        return $till === self::ADMIN ? [] : [['coupon_discount', 'seller', 'admin', 10.0]];
    }

    /** @return list<array{string, string, string, float}> */
    private function expenses(): array
    {
        return DB::table('transactions')->orderBy('id')->get()
            ->map(fn (object $row): array => [$row->payment_for, $row->paid_by, $row->paid_to, $this->figure($row->amount)])->all();
    }

    /** @return list<array{string, string, ?string}> */
    private function linesOf(object $order): array
    {
        return DB::table('order_details')->where('order_id', $order->id)->get()
            ->map(static fn (object $line): array => [$line->delivery_status, $line->payment_status, $line->refund_started_at])->all();
    }

    /** Everything the closing of an order writes, without what names the order. */
    private function theBooksOf(object $order): array
    {
        $row = DB::table('orders')->where('id', $order->id)->sole();

        return [
            'order' => [$row->order_status, $row->payment_status, $this->figure($row->order_amount), $this->figure($row->admin_commission ?? 0)],
            'lines' => $this->linesOf($order),
            'expenses' => DB::table('transactions')->where('order_id', $order->id)->get()
                ->map(fn (object $expense): array => [$expense->payment_for, $expense->paid_by, $expense->paid_to, $this->figure($expense->amount)])->all(),
            'transactions' => DB::table('order_transactions')->where('order_id', $order->id)->count(),
            'history' => DB::table('order_status_histories')->where(['order_id' => $order->id, 'status' => 'delivered'])->count(),
        ];
    }

    /** @return array{int, list<int>} what is left on the shelf, and what the sale took */
    private function stock(): array
    {
        return [
            (int) DB::table('products')->where('id', self::SAUDI_PRODUCT)->value('current_stock'),
            DB::table('stock_movements')->where('product_id', self::SAUDI_PRODUCT)->pluck('qty_change')->map(intval(...))->all(),
        ];
    }

    /** @return array{float, float} */
    private function commissions(): array
    {
        return [$this->figure(DB::table('seller_wallets')->sum('commission_given')), $this->figure(DB::table('admin_wallets')->sum('commission_earned'))];
    }

    private function wallets(): array
    {
        return [
            $this->figure(DB::table('seller_wallets')->sum('total_earning')), $this->figure(DB::table('seller_wallets')->sum('collected_cash')),
            $this->figure(DB::table('admin_wallets')->sum('inhouse_earning')), $this->figure(DB::table('admin_wallets')->sum('pending_amount')),
        ];
    }

    private function figure(mixed $amount): float
    {
        return round((float) $amount, 6) + 0.0;
    }

    // ---- the tables ------------------------------------------------------------------------------------------------------------------

    private function createTheTablesOfATill(): void
    {
        if (!Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', static fn (Blueprint $table) => $table->string('category_id')->nullable());
        }
        if (!Schema::hasTable('pos_sale_idempotency_keys')) {
            (require database_path('migrations/2026_11_23_110000_create_pos_sale_idempotency_keys_table.php'))->up();
        }
        $this->createWalletAndLoyaltyLedgers();
        (require database_path('migrations/2026_11_23_100000_create_referral_reward_grants_table.php'))->up();
        Schema::table('users', static fn (Blueprint $table) => $table->integer('referred_by')->nullable());
        $this->setSetting(type: 'wallet_status', value: '1');
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        DB::table('coupons')->insert([
            'code' => self::COUPON, 'title' => 'Ten off', 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'seller', 'added_by' => 'seller',
            'seller_id' => self::TILL_SELLER, 'customer_id' => 0, 'discount' => 10, 'discount_type' => 'amount', 'min_purchase' => 0, 'max_discount' => 0,
            'limit' => 100, 'status' => 1, 'start_date' => '2026-12-01', 'expire_date' => '2026-12-31', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
