<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorPanelTill;
use App\Models\Order;
use App\Models\Seller;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Monitoring\Panels\PaymentsPanel;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Settlement\AWalletSaleAtAShopsTill;
use App\Services\Settlement\WalletSalesOwedToShops;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\ReadsEveryRowOfTheBooks;
use Tests\Support\Wallet\HoldsMoneyInAMarketsWallet;

/**
 * `gcc.pos.a_wallet_sale_is_owed_to_the_shop`: a sale at each till of a shop paid from its customer's wallet, over the counter and for delivery, in riyals and
 * in dinars, to its delivery, its refund and its cancellation. What the platform holds and what the shop has earned are read after every step.
 *
 * And what no setting decides: the refund of a sale that never paid the shop is the platform's to bear.
 */
class AWalletSaleAtAShopsTillIsOwedToTheShopTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;
    use HoldsMoneyInAMarketsWallet;
    use ReadsEveryRowOfTheBooks;

    private const APP = 'soldInTheSellersApp';

    private const PANEL = 'soldAtTheVendorsTill';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheTablesOfATill();
        config([
            AWalletSaleAtAShopsTill::SETTING => true,
            'gcc.refunds.when_a_cancellation_refunds_the_wallet' => WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY,
        ]);
        // Dinars in Kuwait and riyals beside them, as much of each.
        $this->customer = $this->makeCustomer(['wallet_balance' => 2000, 'email' => 'till-buyer@example.test', 'phone' => '+966500000001']);
        $this->theCustomerHoldsInTheWalletOf('KW', customerId: $this->customer->id, amount: 1000);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, string, int, float, float, float}> the till, the storefront, its product, a unit's price, what is taken off two and what is paid */
    public static function sales(): iterable
    {
        foreach (['the seller app' => self::APP, 'the vendor panel' => self::PANEL] as $name => $till) {
            yield "{$name}, dinars" => [$till, 'KW', self::KUWAITI_PRODUCT, 12.345, 0.345, 24.345];
            yield "{$name}, riyals" => [$till, 'SA', self::SAUDI_PRODUCT, 100.55, 0.35, 200.75];
        }
    }

    #[DataProvider('sales')]
    public function test_a_sale_over_the_counter_pays_the_shop_at_once_and_its_refund_takes_no_more(
        string $till, string $country, int $productId, float $price, float $off, float $paid,
    ): void {
        $order = $this->{$till}($country, $productId, $price, 'instant', $off);

        if ($till === self::PANEL) {
            // A panel's till leaves its sale to be marked delivered, so until then the money is held.
            $this->assertTheRowSays($order, 'hold', $paid);
            $this->assertSame([0.0, $paid], [$this->earned(), $this->held()]);
            $this->deliverTheOrder($order);
        }
        $this->assertSame([$paid, 0.0], [$this->taken(), $this->held()]);
        $this->assertSame($paid, $this->earned());
        $this->assertTheRowSays($order, 'disburse', $paid);
        $this->assertSame([0.0, 0.0], $this->commissionInTheWallets(), 'no till charges one');
        $this->assertSame(0, app(WalletSalesOwedToShops::class)->rows()->count());

        $this->giveBack($order);

        $this->assertSame([0.0, 0.0], [$this->earned(), $this->held()]);
        $this->assertSame([[$paid, 'seller']], $this->refunds());
    }

    #[DataProvider('sales')]
    public function test_a_sale_for_delivery_is_held_until_it_is_delivered(string $till, string $country, int $productId, float $price, float $off, float $paid): void
    {
        $order = $this->{$till}($country, $productId, $price, 'delivery', $off);
        $this->assertTheRowSays($order, 'hold', $paid);
        $this->assertSame([0.0, $paid], [$this->earned(), $this->held()]);

        // What was recorded is what is paid, whatever the setting says by then.
        config([AWalletSaleAtAShopsTill::SETTING => false]);
        $this->deliverTheOrder($order);
        $this->assertTheRowSays($order, 'disburse', $paid);
        $this->assertSame([$paid, 0.0], [$this->earned(), $this->held()]);

        $this->giveBack($order);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->held()]);
    }

    #[DataProvider('sales')]
    public function test_a_sale_cancelled_before_it_is_delivered_is_paid_to_nobody(string $till, string $country, int $productId, float $price, float $off, float $paid): void
    {
        $order = $this->{$till}($country, $productId, $price, 'delivery', $off);

        $this->cancel($order);

        $this->assertTheRowSays($order, AWalletSaleAtAShopsTill::CLOSED, $paid);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->held()]);
        // How much is credited is the cancellation's own to say: it cuts the figure at the coin the panel shows.
        $this->assertEqualsWithDelta(2000.0, (float) DB::table('users')->where('id', $this->customer->id)->value('wallet_balance'), 0.0051);
    }

    public function test_a_sale_cancelled_after_it_was_delivered_is_taken_back_from_the_shop(): void
    {
        $order = $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'instant');

        $this->cancel($order);

        $this->assertTheRowSays($order, AWalletSaleAtAShopsTill::CLOSED, 24.345);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->held()]);
    }

    /** The cancellation gave the customer their money and took the sale back from the shop, so a refund asked for before it is not paid after it. */
    #[DataProvider('sales')]
    public function test_a_refund_asked_for_before_the_cancellation_is_not_paid_after_it(
        string $till, string $country, int $productId, float $price, float $off, float $paid,
    ): void {
        $order = $this->{$till}($country, $productId, $price, 'delivery', $off);
        $this->deliverTheOrder($order);
        $this->assertSame($paid, $this->earned());
        $request = $this->askForTheMoneyBack($order);

        $this->cancel($order);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->held()]);
        $this->approveTheRefund($request);

        $this->assertTheRowSays($order, AWalletSaleAtAShopsTill::CLOSED, $paid);
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->held()]);
        $this->assertSame([], $this->refunds(), 'the customer has the money already, so nobody pays it again');
        $this->assertSame('pending', DB::table('refund_requests')->where('id', $request->id)->value('status'));
    }

    /** A refund given while the sale is held came out of what the shop earned elsewhere, so a cancellation gives that back as well. */
    public function test_a_sale_refunded_while_it_is_held_and_then_cancelled_leaves_the_shop_where_it_was(): void
    {
        $order = $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'delivery');
        DB::table('refund_transactions')->insert(['order_id' => $order->id, 'amount' => 4.345, 'paid_by' => 'seller', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('seller_wallets')->decrement('total_earning', 4.345);

        $this->cancel($order);

        $this->assertSame([0.0, 0.0], [$this->earned(), $this->held()]);
    }

    /** Refunds in parts, and one too many: the shop never gives back more than the sale paid it. */
    public function test_refunds_take_no_more_from_the_shop_than_the_sale_paid_it(): void
    {
        $order = $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'instant');
        $sales = app(AWalletSaleAtAShopsTill::class);
        $order = Order::query()->findOrFail($order->id);

        $this->assertSame([20.0, 24.345], [$sales->whatTheShopPaysOfARefund($order, 20.0), $sales->whatTheShopPaysOfARefund($order, 30.0)]);
        DB::table('refund_transactions')->insert(['order_id' => $order->id, 'amount' => 20, 'paid_by' => 'seller', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(4.345, $this->figure($sales->whatTheShopPaysOfARefund($order, 20.0)));
    }

    /** A panel's till can take a part of a coin less than it stores the sale at. The platform pays out what it holds. */
    public function test_the_shop_is_owed_no_more_than_came_out_of_the_wallet(): void
    {
        config([AWalletSaleAtAShopsTill::SETTING => false]);
        $order = $this->soldAtTheVendorsTill('SA', self::SAUDI_PRODUCT, 100.55, 'delivery', 0.35);
        DB::table('orders')->where('id', $order->id)->update(['order_amount' => 200.755]);
        config([AWalletSaleAtAShopsTill::SETTING => true]);

        app(AWalletSaleAtAShopsTill::class)->record(orderId: $order->id, debit: WalletTransaction::query()->latest('id')->firstOrFail());
        $this->assertSame([0.0, 200.75], [$this->earned(), $this->held()]);

        $this->deliverTheOrder($order);

        $this->assertSame([200.75, 0.0], [$this->earned(), $this->held()]);
    }

    /** A sale that is not paid from a wallet, and one nobody can say who paid for, is what it was. */
    public function test_a_sale_paid_another_way_is_not_owed(): void
    {
        $order = $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'instant', body: ['payment_method' => 'card']);

        $this->assertSame(0, DB::table('order_transactions')->count());
        $this->assertSame([0.0, 0.0], [$this->earned(), $this->held()]);

        $sales = app(AWalletSaleAtAShopsTill::class);
        $order = Order::query()->findOrFail($order->id);
        $this->assertSame([24.345, false], [$sales->whatTheShopPaysOfARefund($order, 24.345), $sales->isBorneByThePlatform($order)], 'its shop took the money');
    }

    /** Sales made before the setting: the shop was not paid, so what its customer gets back is not taken from its other earnings. No setting decides this. */
    #[DataProvider('sales')]
    public function test_the_refund_of_a_sale_that_never_paid_the_shop_is_the_platforms(
        string $till, string $country, int $productId, float $price, float $off, float $paid,
    ): void {
        config([AWalletSaleAtAShopsTill::SETTING => false]);
        $order = $this->{$till}($country, $productId, $price, 'instant', $off);
        $this->assertSame([0.0, 0], [$this->earned(), DB::table('order_transactions')->count()]);

        $this->giveBack($order);

        $this->assertSame(0.0, $this->earned());
        $this->assertSame([[$paid, 'admin']], $this->refunds());
        $this->assertSame(0.0, (float) app(WalletSalesOwedToShops::class)->rows()->sole()['owed'], 'the money went back to the customer');
    }

    public function test_the_list_of_what_is_owed_is_one_row_per_shop_and_currency_and_writes_nothing(): void
    {
        config([AWalletSaleAtAShopsTill::SETTING => false]);
        $dinars = $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'instant');
        $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'instant');
        $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'delivery');
        $canceled = $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'delivery');
        $riyals = $this->soldInTheSellersApp('SA', self::SAUDI_PRODUCT, 100.55, 'instant', 0.35);
        $this->cancel($canceled);
        // A refund that was taken from the shop before that was put right.
        DB::table('refund_transactions')->insert(['order_id' => $dinars->id, 'amount' => 4.345, 'paid_by' => 'seller', 'created_at' => now(), 'updated_at' => now()]);
        $books = $this->everyRowOfTheBooks();

        $rows = app(WalletSalesOwedToShops::class)->rows();

        $this->assertSame([
            [self::TILL_SELLER, $dinars->currency_code, 4, 1, '48.690', '0.000', '4.345', '4.345', '48.690'],
            [self::TILL_SELLER, $riyals->currency_code, 1, 0, '200.75', '0.00', '0.00', '0.00', '200.75'],
        ], $rows->map(static fn (array $row): array => array_values($row))->all());

        $this->assertSame(0, Artisan::call('pos:wallet-sales-owed'));
        $printed = Artisan::output();
        $this->assertStringContainsString('48.690', $printed);
        $this->assertStringContainsString('200.75', $printed);
        $this->assertSame(0, Artisan::call('pos:wallet-sales-owed', ['--seller' => 999]));
        $this->assertStringNotContainsString('48.690', Artisan::output());
        $this->assertSame($books, $this->everyRowOfTheBooks());
    }

    /** The money page counts a shop's wallet sale as one that needs a settlement, so one nobody recorded is shown and one that was recorded is not. */
    public function test_the_payments_panel_shows_a_sale_the_shop_was_not_paid_for(): void
    {
        config([AWalletSaleAtAShopsTill::SETTING => false]);
        $old = $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'instant');
        config([AWalletSaleAtAShopsTill::SETTING => true]);
        $recorded = $this->soldInTheSellersApp('KW', self::KUWAITI_PRODUCT, 12.345, 'instant');
        Carbon::setTestNow(now()->addDay());
        $this->letThePanelAskHowLargeATableIs();

        $findings = app(PaymentsPanel::class)->data('24h', Request::create('/'))['findings'];

        $this->assertSame([(string) $old->id], array_column($findings['paid_without_settlement']['rows'], 'reference'));
        $this->assertNotSame($old->id, $recorded->id);
    }

    /**
     * As it ships: no row but the ones of before, for every till, step and money. The rows were recorded again when dinars came to be paid from the wallet
     * of Kuwait, and nothing differed but the balance a movement states and the country it names.
     */
    public function test_as_shipped_every_row_is_the_row_of_before(): void
    {
        config([AWalletSaleAtAShopsTill::SETTING => (require base_path('config/gcc.php'))['pos']['a_wallet_sale_is_owed_to_the_shop']]);

        DB::table('users')->where('id', $this->customer->id)->update(['wallet_balance' => 10000]);
        $books = [];
        $overTheCounter = [];
        foreach (self::sales() as $name => [$till, $country, $productId, $price, $off]) {
            $overTheCounter[$this->{$till}($country, $productId, $price, 'instant', $off)->id] = $till;
            $order = $this->{$till}($country, $productId, $price, 'delivery', $off);
            $books["{$name}, sold"] = $this->everyRowOfTheBooks();
            $this->deliverTheOrder($order);
            $books["{$name}, delivered"] = $this->everyRowOfTheBooks();
            $this->cancel($this->{$till}($country, $productId, $price, 'delivery', $off));
            $books["{$name}, cancelled"] = $this->everyRowOfTheBooks();
        }

        $this->assertTheBooksAreAsTheyWereRecorded(
            'the-books-of-a-wallet-sale-at-a-till-as-shipped',
            array_map(fn (array $written): array => $this->beforeTheAppNotedTheFirstDayOfItsReturns($written, $overTheCounter), $books),
        );
    }

    /**
     * The books were recorded when the till of the app did not note the first day of the returns of a sale over the counter. That is the only difference: it is
     * asserted here and then taken back, and every other field is held to the record.
     *
     * @param array<string, list<array<string, string>>> $books
     * @param array<int, string> $overTheCounter the till of each sale over the counter, by its order
     */
    private function beforeTheAppNotedTheFirstDayOfItsReturns(array $books, array $overTheCounter): array
    {
        foreach ($books['order_details'] as $row => $line) {
            if (($overTheCounter[(int) $line['order_id']] ?? self::PANEL) !== self::PANEL) {
                $this->assertSame('2026-12-10 09:00:00', $line['refund_started_at']);
                unset($books['order_details'][$row]['refund_started_at']);
            }
        }

        return $books;
    }

    // ---- the journey -----------------------------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $body */
    private function soldInTheSellersApp(string $country, int $productId, float $price, string $fulfillment, float $off = 0.345, array $body = []): object
    {
        $this->putOnTheShelf($productId, $price);
        $line = [
            'id' => $productId, 'quantity' => 2, 'price' => $price, 'discount' => 0, 'variant' => '', 'variant_key' => null, 'digital_variation_price' => 0,
            'variation' => [],
        ];

        $answer = $this->sellerApp('post', 'pos/place-order', $body + [
            'cart' => [$line], 'modified_cart' => [$line], 'customer_id' => $this->customer->id, 'payment_method' => 'wallet', 'paid_amount' => 0,
            'coupon_code' => null, 'coupon_discount_amount' => 0, 'extra_discount' => $off, 'extra_discount_type' => 'amount', 'fulfillment' => $fulfillment,
        ])->assertOk();
        $this->assertNotNull($answer->json('order_id'), $answer->getContent());

        return DB::table('orders')->where('id', $answer->json('order_id'))->sole();
    }

    private function soldAtTheVendorsTill(string $country, int $productId, float $price, string $fulfillment, float $off): object
    {
        $this->putOnTheShelf($productId, $price);
        $before = DB::table('orders')->max('id');
        $cartId = 'saved-customer-' . $this->customer->id;
        $line = [
            'id' => $productId, 'customerId' => $this->customer->id, 'customerOnHold' => false, 'quantity' => 2, 'price' => $price, 'name' => 'A till line',
            'productType' => 'physical', 'image' => null, 'discount' => 0, 'variant' => '', 'variations' => [],
        ];
        session([
            SessionKey::CURRENT_USER => $cartId, SessionKey::CART_NAME => [$cartId],
            $cartId => [$line, 'ext_discount' => $off, 'ext_discount_type' => 'amount'],
        ]);
        $this->actingAs((new Seller())->forceFill(['id' => self::TILL_SELLER, 'f_name' => 'Vendor']), 'seller');

        app(VendorPanelTill::class)->placeOrder(Request::create('/vendor/pos/order-place', 'POST', [
            'amount' => 2 * $price, 'type' => 'wallet', 'fulfillment' => $fulfillment, 'paid_amount' => 0,
        ]));

        return DB::table('orders')->where('id', '>', $before ?? 0)->sole();
    }

    private function putOnTheShelf(int $productId, float $price): void
    {
        $this->giveTheTillItsOwnStock(productId: $productId);
        DB::table('products')->where('id', $productId)->update(['unit_price' => $price, 'discount' => 0, 'current_stock' => 100]);
    }

    private function cancel(object $order): void
    {
        $this->openTheAdminPanel();
        $this->postJson(route('admin.orders.status'), ['id' => $order->id, 'order_status' => 'canceled'])->assertOk();
        $this->assertSame('canceled', DB::table('orders')->where('id', $order->id)->value('order_status'));
    }

    private function giveBack(object $order): void
    {
        $this->approveTheRefund($this->askForTheMoneyBack($order));
    }

    /** What a refund request holds is what the line gives back. */
    private function askForTheMoneyBack(object $order): object
    {
        $line = DB::table('order_details')->where('order_id', $order->id)->sole();
        $id = DB::table('refund_requests')->insertGetId([
            'order_details_id' => $line->id, 'customer_id' => $this->customer->id, 'status' => 'pending', 'product_id' => $line->product_id, 'order_id' => $order->id,
            'amount' => OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $line->id)['total_refundable_amount'], 'refund_reason' => 'Damaged',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('refund_requests')->where('id', $id)->sole();
    }

    // ---- what is read ----------------------------------------------------------------------------------------------------------------

    private function assertTheRowSays(object $order, string $status, float $paid): void
    {
        $row = DB::table('order_transactions')->where('order_id', $order->id)->sole();

        $this->assertSame([$status, $paid, $paid, 0.0], [
            $row->status, $this->figure($row->order_amount), $this->figure($row->seller_amount), $this->figure($row->admin_commission),
        ]);
        $this->assertSame([self::TILL_SELLER, 'seller', $order->currency_code], [(int) $row->seller_id, $row->seller_is, $row->currency_code]);
    }

    private function figure(mixed $amount): float
    {
        return round((float) $amount, 6) + 0.0;
    }

    private function earned(): float
    {
        return $this->figure(DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->value('total_earning') - 1000);
    }

    private function held(): float
    {
        return $this->figure(DB::table('admin_wallets')->sum('pending_amount'));
    }

    private function taken(): float
    {
        return $this->figure(DB::table('wallet_transactions')->sum('debit'));
    }

    /** @return array{float, float} */
    private function commissionInTheWallets(): array
    {
        return [$this->figure(DB::table('seller_wallets')->sum('commission_given')), $this->figure(DB::table('admin_wallets')->sum('commission_earned'))];
    }

    /** @return list<array{float, string}> */
    private function refunds(): array
    {
        return DB::table('refund_transactions')->orderBy('id')->get()->map(fn (object $row): array => [$this->figure($row->amount), $row->paid_by])->all();
    }

    /** The panel asks the server for a table's size before it reads it, and SQLite keeps no such list. */
    private function letThePanelAskHowLargeATableIs(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        DB::connection()->getPdo()->sqliteCreateFunction('DATABASE', static fn (): string => 'the-shop', 0);
        DB::statement("ATTACH DATABASE ':memory:' AS information_schema");
        DB::statement('CREATE TABLE information_schema.TABLES (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, TABLE_ROWS INTEGER)');
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            DB::insert('INSERT INTO information_schema.TABLES VALUES (?, ?, ?)', ['the-shop', $table, 10]);
        }
    }

    private function createTheTablesOfATill(): void
    {
        if (!Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', static fn (Blueprint $table) => $table->string('category_id')->nullable());
        }
        if (!Schema::hasTable('pos_sale_idempotency_keys')) {
            (require database_path('migrations/2026_11_23_110000_create_pos_sale_idempotency_keys_table.php'))->up();
        }
        if (!Schema::hasTable('wallet_transactions')) {
            Schema::create('wallet_transactions', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('transaction_id', 36)->nullable();
                $table->decimal('credit', 40, 20)->default(0);
                $table->decimal('debit', 40, 20)->default(0);
                $table->decimal('admin_bonus', 40, 20)->default(0);
                $table->decimal('balance', 40, 20)->default(0);
                $table->string('transaction_type')->nullable();
                $table->string('payment_method')->nullable();
                $table->string('reference')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasColumn('order_edit_histories', 'order_return_payment_method')) {
            Schema::table('order_edit_histories', static fn (Blueprint $table) => $table->string('order_return_payment_method')->nullable());
        }
        $this->setSetting(type: 'wallet_status', value: '1');
        // A shop of riyals keeps its prices in them.
        $this->setSetting(type: 'currency_model', value: 'single_currency');
    }
}
