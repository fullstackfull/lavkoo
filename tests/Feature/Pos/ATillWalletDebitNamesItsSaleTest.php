<?php

namespace Tests\Feature\Pos;

use App\Services\Checkout\PointOfSaleSaleRule;
use App\Services\Storefront\LedgerAttribution;
use App\Services\Storefront\LedgerOrigin;
use App\Enums\LedgerActor;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApprovesStorefrontTax;

/**
 * What a till's wallet debit says it was for (E-05), at all three tills, each driven through its own route.
 *
 * A sale paid from the wallet takes the money BEFORE the order is written, and on purpose: the sale's only ordered lock is the one
 * over its products, taking the customer's row first put two sales' locks in an order nothing else follows, and the debit's unlocked
 * read of the customer fixed the REPEATABLE READ snapshot the order id is then checked against. So the row the debit wrote could not
 * name the sale: it said "a seller debited 100" with nothing behind it, and a customer asking what a line on their statement was for,
 * or an accountant reconciling the ledger against the orders, had only the timestamp to go on. The criterion asks for the movement's
 * source, not for a plausible one.
 *
 * The order is stamped onto the row here instead, as soon as it exists, inside the transaction that writes both: a reader outside
 * that transaction never sees the unattributed state, and a sale that rolls back leaves neither the debit nor the stamp. Only columns
 * the row does not already carry are filled, so a writer that learns its source late can never overwrite what a writer that knew it
 * recorded.
 *
 * The seller app's till had a second hole of its own: it logs no guard in -- it carries a token the middleware resolves to a
 * principal -- so its debits named no actor either, and are driven here through the real route with a real token, middleware
 * included, because the principal is what the fix reads.
 *
 * Nothing below is read or written before the ledger migration has run, which is what the last two cases pin.
 */
class ATillWalletDebitNamesItsSaleTest extends PosTillTestCase
{
    use ApprovesStorefrontTax;

    private const PRODUCTS_MARKET_MIGRATION = 'migrations/2026_11_25_100000_add_storefront_country_to_products.php';

    private const MARKET = 'KW';

    private const LEDGER_MIGRATION = 'migrations/2026_12_05_100000_add_attribution_to_wallet_and_loyalty_ledgers.php';

    private const ORDERS_SNAPSHOT_MIGRATION = 'migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php';

    private const CUSTOMER = 70;

    private const PRODUCT = 770;

    private const SELLER_TOKEN = 'seller-app-till-token-0123456789abcdefghij';

    /** @return array<string, array{string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL]];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->runTheLedgerMigration();
        (require database_path(self::ORDERS_SNAPSHOT_MIGRATION))->up();
        app(LedgerAttribution::class)->flush();

        Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());
        DB::table('sellers')->where('id', self::SELLER_ID)->update(['auth_token' => self::SELLER_TOKEN]);
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    /**
     * One market the platform serves, selling in its own currency, with the goods on the counter belonging to it.
     *
     * The till's own market gate is switched off, not satisfied: whether a market may sell is {@see ThePanelTillsOfAStoppedMarketSellNothingTest}'s
     * question and not this one's, and leaving it on would mean a lifecycle record standing between this test and the row it reads.
     */
    private function switchOnTheMarketOfTheGoods(): void
    {
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            (require database_path(self::PRODUCTS_MARKET_MIGRATION))->up();
        }

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.' . self::MARKET . '.active' => true,
            'gcc.storefronts.countries.' . self::MARKET . '.currency' => 'KWD',
            PointOfSaleSaleRule::SETTING => false,
        ]);
        DB::table('currencies')->insertOrIgnore(['id' => 3, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1]);
        cache()->forget('active_currency_list');
        $this->approveNoTaxFor(self::MARKET);
        StorefrontCatalog::flush();
    }

    /** The shipped migration, so the columns the attribution writes are the columns the platform gets. */
    private function runTheLedgerMigration(): void
    {
        (require database_path(self::LEDGER_MIGRATION))->up();
        app(LedgerAttribution::class)->flush();
    }

    /** A wallet sale of one 100.00 unit, at whichever panel's till. */
    private function sellOneUnitFromTheWallet(string $till, float $balance = 300.0): TestResponse
    {
        $this->walletCustomer(id: self::CUSTOMER, balance: $balance);
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till);
        $this->givenCartAtTill($till, [self::PRODUCT => 1], customerId: self::CUSTOMER);

        return $this->placeSaleAtTill($till, amount: 100.0, extra: ['type' => 'wallet', 'customer_id' => self::CUSTOMER]);
    }

    /** The same sale at the seller app's till: the real route, the real token, the middleware that resolves it to a principal. */
    private function sellOneUnitFromTheWalletInTheApp(float $balance = 300.0): TestResponse
    {
        $this->walletCustomer(id: self::CUSTOMER, balance: $balance);
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: self::VENDOR_TILL);
        $line = [
            'id' => self::PRODUCT, 'quantity' => 1, 'price' => 100.0, 'discounted_price' => 100.0,
            'discount' => 0, 'applied_tax_amount' => 0, 'variant' => null, 'variation' => [],
        ];

        return $this->withHeader('Authorization', 'Bearer ' . self::SELLER_TOKEN)->postJson('/api/v3/seller/pos/place-order', [
            'customer_id' => self::CUSTOMER, 'cart' => [$line], 'modified_cart' => [$line],
            'payment_method' => 'wallet', 'paid_amount' => 100.0, 'fulfillment' => 'instant', 'total_tax_amount' => 0,
        ]);
    }

    /** What the newest ledger row says stands behind it: the seven columns the migration adds, and nothing else. */
    private function theDebitsRecord(): array
    {
        $row = (array) DB::table('wallet_transactions')->orderByDesc('id')->first();
        $record = array_intersect_key($row, array_flip(['source_type', 'source_id', 'actor_type', 'actor_id', 'storefront_country', 'currency_code', 'legal_entity_id']));

        foreach (['actor_id', 'legal_entity_id'] as $number) {
            $record[$number] = $record[$number] === null ? null : (int) $record[$number];
        }

        return $record;
    }

    private function newestOrderId(): string
    {
        return (string) DB::table('orders')->orderByDesc('id')->value('id');
    }

    #[DataProvider('tills')]
    public function test_the_debit_of_a_wallet_sale_names_the_order_it_paid_for(string $till): void
    {
        $this->sellOneUnitFromTheWallet($till);

        $this->assertSame(['success'], $this->toastTypes());
        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'one debit for one sale');
        $this->assertSame([
            'source_type' => 'order',
            'source_id' => $this->newestOrderId(),
            'actor_type' => $till === self::ADMIN_TILL ? 'admin' : 'seller',
            'actor_id' => $till === self::ADMIN_TILL ? 1 : self::SELLER_ID,
            'storefront_country' => null,
            'currency_code' => null,
            'legal_entity_id' => null,
        ], $this->theDebitsRecord(), 'the debit does not name the sale it paid for');
    }

    public function test_the_debit_at_the_seller_apps_till_names_the_order_and_the_shop_whose_token_took_it(): void
    {
        $this->sellOneUnitFromTheWalletInTheApp()->assertOk();

        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'one debit for one sale');
        $this->assertSame([
            'source_type' => 'order',
            'source_id' => $this->newestOrderId(),
            'actor_type' => 'seller',
            'actor_id' => self::SELLER_ID,
            'storefront_country' => null,
            'currency_code' => null,
            'legal_entity_id' => null,
        ], $this->theDebitsRecord(), 'the app logs no guard in, so its debit named nobody and nothing');
    }

    /**
     * A sale the wallet cannot cover leaves the ledger empty, so there is no half-attributed row to read.
     *
     * The stamp is inside the transaction the sale is written in: it is not a second step a failure can strand.
     */
    #[DataProvider('tills')]
    public function test_a_sale_the_wallet_cannot_cover_leaves_neither_a_debit_nor_a_stamp(string $till): void
    {
        $this->sellOneUnitFromTheWallet($till, balance: 10.0);

        $this->assertSame(['error'], $this->toastTypes());
        $this->assertSame(0, DB::table('orders')->count(), 'the refused sale wrote an order');
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'the refused sale wrote a ledger row');
        $this->assertSame(10.0, (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'));
    }

    /** A cash sale touches no wallet, so it writes no ledger row to attribute: unchanged, and pinned so the stamp cannot invent one. */
    #[DataProvider('tills')]
    public function test_a_cash_sale_writes_no_ledger_row_at_all(string $till): void
    {
        $this->walletCustomer(id: self::CUSTOMER, balance: 300.0);
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till);
        $this->givenCartAtTill($till, [self::PRODUCT => 1], customerId: self::CUSTOMER);

        $this->placeSaleAtTill($till, amount: 100.0, extra: ['customer_id' => self::CUSTOMER]);

        $this->assertSame(['success'], $this->toastTypes());
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(0, DB::table('wallet_transactions')->count());
        $this->assertSame(300.0, (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'));
    }

    /**
     * What a row already carries is left alone: the stamp FILLS, it does not correct.
     *
     * Asked of the service directly, because no till can produce the state -- a row that already names a payment -- and the
     * property is the one thing standing between a late writer and the record an early one made.
     */
    public function test_what_the_row_already_names_is_never_overwritten(): void
    {
        DB::table('wallet_transactions')->insert([
            'id' => 1, 'user_id' => self::CUSTOMER, 'transaction_id' => 'a-uuid', 'debit' => 100, 'balance' => 200,
            'transaction_type' => 'order_place', 'source_type' => 'payment', 'source_id' => '919',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('orders')->insert(['id' => 100001, 'customer_id' => self::CUSTOMER, 'order_amount' => 100, 'created_at' => now(), 'updated_at' => now()]);

        $written = app(LedgerAttribution::class)->nameTheSourceOf(
            table: 'wallet_transactions',
            rowId: 1,
            origin: LedgerOrigin::order(id: 100001, by: LedgerActor::Seller),
        );

        $this->assertFalse($written, 'a row that already names its source was written to again');
        $this->assertSame(['payment', '919'], [$this->theDebitsRecord()['source_type'], $this->theDebitsRecord()['source_id']]);
    }

    /**
     * The market the sale was made in is copied onto the debit, from the order's own record and nowhere else (E-04).
     *
     * Not from the request, which belongs to whoever is looking and is a panel's with no market at all; not from the settings, which may
     * have been changed by the time a statement is read. The order is stamped a line before the ledger row is, so the country and the
     * currency the debit carries are the ones the sale itself was written with. `legal_entity_id` stays empty because this world's orders
     * carry no selling company: that column has its own migration and its own criterion.
     */
    #[DataProvider('tills')]
    public function test_the_market_the_sale_was_made_in_is_copied_onto_the_debit(string $till): void
    {
        $this->switchOnTheMarketOfTheGoods();
        $this->walletCustomer(id: self::CUSTOMER, balance: 300.0);
        $this->theCustomerHoldsInTheWalletOf(self::MARKET, customerId: self::CUSTOMER, amount: 300);
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till);
        DB::table('products')->where('id', self::PRODUCT)->update([StorefrontCatalog::COLUMN => self::MARKET]);
        $this->givenCartAtTill($till, [self::PRODUCT => 1], customerId: self::CUSTOMER);

        $this->placeSaleAtTill($till, amount: 100.0, extra: ['type' => 'wallet', 'customer_id' => self::CUSTOMER]);

        $this->assertSame(['success'], $this->toastTypes());
        $this->assertSame(
            [self::MARKET, 'KWD'],
            [DB::table('orders')->orderByDesc('id')->value('storefront_country'), DB::table('orders')->orderByDesc('id')->value('currency_code')],
            'the order itself records no market, so there was nothing for the debit to copy',
        );
        $this->assertSame([
            'source_type' => 'order',
            'source_id' => $this->newestOrderId(),
            'actor_type' => $till === self::ADMIN_TILL ? 'admin' : 'seller',
            'actor_id' => $till === self::ADMIN_TILL ? 1 : self::SELLER_ID,
            'storefront_country' => self::MARKET,
            'currency_code' => 'KWD',
            'legal_entity_id' => null,
        ], $this->theDebitsRecord());
    }

    /**
     * The stamp writes the attribution and NOTHING else: every other column of the row, the money among them, is left as it was.
     *
     * This is the claim `tests/Unit/Customer/LedgerRowsAreAppendOnlyTest` accounts for this file on, and it is the reason an UPDATE is
     * safe on a ledger the platform otherwise only ever appends to. It holds by construction -- the columns written can only come from
     * the attribution's own list of seven -- and is measured here column by column, so widening that list cannot pass unnoticed.
     */
    public function test_the_stamp_writes_the_attribution_and_leaves_every_other_column_as_it_found_it(): void
    {
        DB::table('wallet_transactions')->insert([
            'id' => 1, 'user_id' => self::CUSTOMER, 'transaction_id' => 'a-uuid', 'credit' => 0, 'debit' => 100, 'admin_bonus' => 7,
            'balance' => 200, 'transaction_type' => 'order_place', 'reference' => 'order_place_in_pos', 'payment_method' => 'wallet',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('orders')->insert(['id' => 100001, 'customer_id' => self::CUSTOMER, 'order_amount' => 100, 'created_at' => now(), 'updated_at' => now()]);
        $before = (array) DB::table('wallet_transactions')->sole();

        app(LedgerAttribution::class)->nameTheSourceOf(
            table: 'wallet_transactions',
            rowId: 1,
            origin: LedgerOrigin::order(id: 100001, by: LedgerActor::Seller),
        );

        $after = (array) DB::table('wallet_transactions')->sole();
        $changed = array_keys(array_diff_assoc($after, $before));
        sort($changed);
        $this->assertSame(['source_id', 'source_type'], $changed, 'the stamp wrote a column that is not the attribution');
    }

    /** Before the ledger migration has run there are no columns to fill, and the sale is written exactly as it is today. */
    #[DataProvider('tills')]
    public function test_with_the_ledger_columns_absent_the_sale_is_written_exactly_as_it_is_today(string $till): void
    {
        (require database_path(self::LEDGER_MIGRATION))->down();
        app(LedgerAttribution::class)->flush();
        $this->assertFalse(Schema::hasColumn('wallet_transactions', 'source_type'), 'the pre-migration world');

        $this->sellOneUnitFromTheWallet($till);

        $this->assertSame(['success'], $this->toastTypes());
        $this->assertSame(1, DB::table('orders')->count());
        $row = DB::table('wallet_transactions')->sole();
        $this->assertSame(['order_place', 100.0, 0.0], [$row->transaction_type, (float) $row->debit, (float) $row->credit]);
        $this->assertSame(200.0, (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'));
    }
}
