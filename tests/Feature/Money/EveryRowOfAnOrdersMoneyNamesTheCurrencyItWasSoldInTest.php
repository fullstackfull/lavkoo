<?php

namespace Tests\Feature\Money;

use App\Models\Seller;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\OrderStorefrontSnapshot;
use CreateOrderTaxesTable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Wallet\WalletTables;

/**
 * The unit of an amount is on the row that holds it, and it is the unit the order was sold in (d:144).
 *
 * One order is followed through its whole life in a store that trades in riyals and in dinars, each step through the door a shop really uses:
 * the customer's app places it with a coupon and a tax, the seller's app edits it, the panel or the seller's app delivers it, which settles it,
 * the customer asks for the money back and the panel pays it. What is asked afterwards is asked of the DATABASE and not of a list: every table
 * that holds an amount beside this order's number is found by its columns, so a table that starts to hold an order's money tomorrow is asked too.
 *
 * Nothing here writes a currency. A writer that records none shows as a null and one that copies the wrong thing shows as the wrong code.
 */
class EveryRowOfAnOrdersMoneyNamesTheCurrencyItWasSoldInTest extends ApiAddressTestCase
{
    use BuildsStorefrontCouponWorld;
    use BuildsTheSettlementTables;
    use FollowsASaleThroughTheSellersAccounts;

    private const MIGRATION = 'migrations/2027_03_08_100000_add_order_currency_to_the_rest_of_the_order_money_rows.php';

    /** What that migration gives a currency to: the expenses of a settlement, the tax of a line, a line's share of a coupon, an edit. */
    private const TABLES = ['transactions', 'order_taxes', 'order_details_rewards', 'order_edit_histories'];

    /** The commission of a line has said its currency since it was built, in a column of its own name and with no rate beside it. */
    private const COMMISSIONS = 'order_item_commissions';

    /** A coupon of each storefront, typed in its own currency, given for this vendor's goods and borne by the platform. */
    private const COUPONS = ['SA' => ['RIYAL', 10], 'KW' => ['DINAR', 1.505]];

    /** Columns that hold no amount although their type could: a share, a rate, points. */
    private const NOT_AN_AMOUNT = '/_rate$|_percentage$|point/';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->runCouponCountryMigration();
        CouponCountry::flush();
        $this->createTheSettlementTables();
        $this->keepTheEditsOfAnOrderAsAShopDoes();
        // A refund that is paid asks the wallet's ledger first whether cancelling its order has paid the customer back.
        WalletTables::createLedger();
        $this->runTheMigration();

        foreach (self::COUPONS as $country => [$code, $discount]) {
            $this->giveCoupon(code: $code, country: $country === 'SA' ? null : $country, attributes: [
                'seller_id' => self::TILL_SELLER, 'coupon_bearer' => 'inhouse', 'discount' => $discount, 'min_purchase' => 10,
                // The checkout asks the machine's calendar for a coupon's days, not the clock this world stops.
                'start_date' => '2020-01-01', 'expire_date' => '2099-12-31',
            ]);
        }
    }

    protected function tearDown(): void
    {
        CouponCountry::flush();
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function runTheMigration(): void
    {
        (require database_path(self::MIGRATION))->up();
    }

    /** The table as its own migration declares it: the world's shared one was built for the pages that read it and lacks what two writers fill. */
    private function keepTheEditsOfAnOrderAsAShopDoes(): void
    {
        Schema::drop('order_edit_histories');
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
    }

    /** @return iterable<string, array{0: string}> */
    public static function whoDelivers(): iterable
    {
        yield 'the panel delivers it' => ['the panel'];
        yield "the seller's app delivers it" => ['the seller app'];
    }

    // ---------------------------------------------------------------- the whole life of an order

    #[DataProvider('whoDelivers')]
    public function test_every_row_an_order_leaves_from_its_checkout_to_its_refund_names_the_dinars_it_was_sold_in(string $whoDelivers): void
    {
        $order = $this->liveThrough(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005, whoDelivers: $whoDelivers);

        $this->assertSame(['KWD', 1.0], $this->theOrdersRecord($order), 'the premise: the order itself says dinars at the rate of one');
        $this->assertSame($this->everyTableSays('KWD'), $this->whatTheRowsSay($order), 'a table that holds money of this order does not say what the order says');
    }

    /** The same rows, one by one, are the amounts of that order: a label over somebody else's figure would be no label. */
    public function test_the_rows_that_were_given_a_currency_last_hold_the_amounts_of_that_order(): void
    {
        $order = $this->liveThrough(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005);

        $expenses = DB::table('transactions')->where('order_id', $order->id)->orderBy('id')->pluck('amount', 'payment_for');
        $this->assertSame(['coupon_discount' => 1.505, 'referral_discount' => 0.255], $expenses->map(static fn ($amount): float => (float) $amount)->all());

        $share = DB::table('order_details_rewards')->where(['order_id' => $order->id, 'reward_type' => 'coupon'])->sole();
        $this->assertSame(1.505, round((float) $share->reward_amount, 6), 'the one line of the order carries the whole coupon');

        $tax = DB::table('order_taxes')->where('order_id', $order->id)->sole();
        $this->assertSame(
            (float) DB::table('order_details')->where('order_id', $order->id)->value('tax'),
            round((float) $tax->tax_amount, 6),
            'the tax row is the tax of the line',
        );

        $edit = DB::table('order_edit_histories')->where('order_id', $order->id)->sole();
        $this->assertSame((float) DB::table('orders')->where('id', $order->id)->value('order_amount'), (float) $edit->order_amount);
    }

    /** Points are a number of points in every market. A reward of points stands in the same table as a share of a coupon, and names no currency. */
    public function test_a_reward_of_points_names_no_currency(): void
    {
        foreach (['loyalty_point_status' => '1', 'loyalty_point_for_each_order' => '1', 'loyalty_point_item_purchase_point' => '5'] as $setting => $value) {
            $this->setSetting(type: $setting, value: $value);
        }
        LoyaltyTables::adoptTheProgrammeIn(country: 'KW', currency: 'KWD');
        $rewards = static fn (object $order): array => DB::table('order_details_rewards')
            ->where('order_id', $order->id)->orderBy('reward_type')->pluck('currency_code', 'reward_type')->all();

        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005, coupon: 'DINAR');
        $this->assertSame(['coupon' => 'KWD', 'loyalty_point' => null], $rewards($order), 'as the checkout writes them');

        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $this->assertSame(['coupon' => 'KWD', 'loyalty_point' => null], $rewards($order), 'as an edit writes them again');
    }

    /** Two orders of two markets in one database: each says its own, and settling the second leaves the rows of the first as they are. */
    public function test_an_order_of_each_market_keeps_its_own_currency_beside_the_other(): void
    {
        $this->theStoreSellsInOneCurrencyInEachMarket();

        $saudi = $this->liveThrough(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55);
        $kuwaiti = $this->liveThrough(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005);

        $this->assertSame(['SAR', 1.0], $this->theOrdersRecord($saudi), 'the premise: a store of one currency records the riyal on a Saudi order');
        foreach (['SAR' => $saudi, 'KWD' => $kuwaiti] as $currency => $order) {
            $this->assertSame($this->everyTableSays($currency), $this->whatTheRowsSay($order));
        }
    }

    // ---------------------------------------------------------------- the other doors a sale or a row comes in by

    /** @return iterable<string, array{0: string}> */
    public static function tills(): iterable
    {
        yield "the seller app's till" => ['the seller app'];
        yield 'the till of the admin panel' => ['admin'];
        yield 'the till of the vendor panel' => ['vendor'];
    }

    #[DataProvider('tills')]
    public function test_the_tax_rows_of_a_counter_sale_name_what_the_till_sold_in(string $till): void
    {
        $this->openTheTaxSetup(taxIds: [self::VAT]);

        $order = $till === 'the seller app'
            ? $this->sellAtTheTill(productId: self::KUWAITI_PRODUCT)
            : $this->sellAtAPanelTill(till: $till, productId: self::KUWAITI_PRODUCT);

        $this->assertSame('KWD', $order->currency_code, 'the premise: the till stamps its order');
        $said = $this->whatTheRowsSay($order);
        $this->assertSame(['KWD at 1'], $said['order_taxes'], 'the tax of the line');
        $this->assertSame(['KWD at 1'], $said['order_details'], 'the line');
    }

    /** A vendor who records that what an edit left due was paid adds a row to the same table, without an edit. */
    public function test_a_due_amount_a_vendor_marks_as_paid_is_recorded_in_the_orders_currency(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005, coupon: 'DINAR');
        DB::table('orders')->where('id', $order->id)->update(['payment_status' => 'unpaid', 'edit_due_amount' => 2.505]);

        $this->asAFreshVisitor();
        $this->actingAs(Seller::findOrFail(self::TILL_SELLER), 'seller')
            ->post(route('vendor.orders.customer-due-amount-mark-as-paid'), ['order_id' => $order->id])
            ->assertRedirect();

        $this->assertSame(['paid'], DB::table('order_edit_histories')->where('order_id', $order->id)->pluck('order_due_payment_status')->all());
        $this->assertSame(['KWD at 1'], $this->whatTheRowsSay($order)['order_edit_histories']);
    }

    // ---------------------------------------------------------------- a store as it ships, and a database before the migration

    /** @return iterable<string, array{0: string}> */
    public static function currencyModels(): iterable
    {
        yield 'a store that sells in one currency' => ['single_currency'];
        yield 'a store that converts from a base currency' => ['multi_currency'];
    }

    /**
     * With the settings as they ship an order records no currency, so its rows say nothing either; and what they hold is, column by column, what
     * the same order leaves in a database whose four tables have not been given the columns.
     */
    #[DataProvider('currencyModels')]
    public function test_a_saudi_order_of_a_store_as_it_ships_leaves_the_rows_it_always_left_and_two_empty_columns(string $model): void
    {
        config(['gcc.storefronts.enabled' => false, 'gcc.storefronts.currency.enabled' => false]);
        $this->setSetting(type: 'currency_model', value: $model);
        $onTheShelf = DB::table('products')->where('id', self::SAUDI_PRODUCT)->value('current_stock');

        $withTheColumns = $this->liveThrough(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55);
        $this->assertSame([null, null], $this->theOrdersRecord($withTheColumns), 'the premise: such an order records nothing');
        foreach (self::TABLES as $table) {
            $rows = DB::table($table)->where('order_id', $withTheColumns->id)->get();
            $this->assertNotEmpty($rows, $table . ' holds no row of this order, so nothing is proved about it');
            $this->assertSame([], $rows->whereNotNull('currency_code')->all() + $rows->whereNotNull('currency_rate')->all(), $table . ' names a currency nobody recorded');
        }
        $rowsWithTheColumns = $this->theRowsOf($withTheColumns);

        $this->takeTheColumnsAway();
        DB::table('products')->where('id', self::SAUDI_PRODUCT)->update(['current_stock' => $onTheShelf]);
        $withoutThem = $this->liveThrough(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55);

        $this->assertSame($this->theRowsOf($withoutThem), $rowsWithTheColumns, 'a figure of a Saudi order moved with the new columns');
    }

    /** The code is live before the migration has run: the life of a dinar order goes on, and the four tables that have the columns fill them. */
    public function test_before_the_migration_an_order_lives_the_same_life_and_the_older_tables_still_name_its_currency(): void
    {
        $this->takeTheColumnsAway();

        $order = $this->liveThrough(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005);

        foreach (array_diff(OrderStorefrontSnapshot::MONEY_ROW_TABLES, self::TABLES) as $table) {
            $this->assertSame(['KWD'], DB::table($table)->where('order_id', $order->id)->distinct()->pluck('currency_code')->all(), $table);
        }
        foreach (self::TABLES as $table) {
            $this->assertTrue(DB::table($table)->where('order_id', $order->id)->exists(), $table . ' was not written');
        }
    }

    // ---------------------------------------------------------------- the migration

    public function test_the_migration_changes_nothing_a_second_time_and_passes_by_a_table_that_is_not_there(): void
    {
        $columns = fn (): array => array_map(static fn (string $table): array => Schema::getColumnListing($table), self::TABLES);
        $before = $columns();

        $this->runTheMigration();
        $this->assertSame($before, $columns());

        Schema::drop('transactions');
        $this->runTheMigration();
        $this->assertFalse(Schema::hasTable('transactions'), 'the migration made a table that belongs to another one');
    }

    /**
     * The stamp looks for the rows of one order inside the transaction that places it, so no table it looks in is read from end to end. The tables here
     * are the ones their own migrations make, and `order_edit_histories` brings an index that serves already.
     */
    public function test_the_rows_of_an_order_are_found_by_an_index_in_every_table_and_only_a_missing_one_is_added(): void
    {
        $this->makeTheTablesAsAShopHasThem();
        $before = array_map($this->indexesByOrder(...), self::TABLES);
        $this->assertSame([[], [], [], ['order_edit_histories_order_id_created_at_index', 'order_edit_histories_order_id_index']], $before, 'the premise');

        $this->runTheMigration();
        $after = array_map($this->indexesByOrder(...), self::TABLES);
        foreach ([0, 1, 2] as $table) {
            $this->assertCount(1, $after[$table], self::TABLES[$table] . ' is read from end to end for the rows of one order');
        }
        $this->assertSame($before[3], $after[3], 'a table that has such an index is not given a second');

        $this->runTheMigration();
        $this->assertSame($after, array_map($this->indexesByOrder(...), self::TABLES), 'a second run adds another');

        (require database_path(self::MIGRATION))->down();
        $this->assertSame($before, array_map($this->indexesByOrder(...), self::TABLES), 'the rollback takes back its own and nothing else');
    }

    /** What an amount was sold in cannot be worked out from the amount again, so the columns stay while any row says it. */
    public function test_the_columns_are_not_taken_back_while_a_row_names_its_currency(): void
    {
        $this->liveThrough(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 30.005);
        $migration = require database_path(self::MIGRATION);

        foreach (self::TABLES as $table) {
            try {
                $migration->down();
                $this->fail('the columns were taken back while ' . $table . ' names a currency');
            } catch (RuntimeException $refusal) {
                $this->assertStringContainsString($table, $refusal->getMessage());
            }
            $this->assertSame(self::TABLES, array_values(array_filter(self::TABLES, static fn (string $one): bool => Schema::hasColumn($one, 'currency_code'))));

            DB::table($table)->update(['currency_code' => null, 'currency_rate' => null]);
        }

        $migration->down();

        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'currency_code') || Schema::hasColumn($table, 'currency_rate'), $table . ' kept a column');
        }
    }

    // ---------------------------------------------------------------- the life, and what is read of it

    /**
     * Placed with a coupon and a tax, edited to two units, delivered with a refer-and-earn discount on it so that its settlement records two
     * expenses and not one, sent back and paid back.
     */
    private function liveThrough(string $country, int $productId, float $price, string $whoDelivers = 'the panel'): object
    {
        // Nobody is signed in when a customer comes: one test process would hand this one whoever the life before it left behind.
        app('auth')->forgetGuards();
        $this->asAFreshVisitor();

        $order = $this->sellThroughTheCheckout(
            country: $country, productId: $productId, price: $price, tax: self::VAT, coupon: self::COUPONS[$country][0],
        );
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        DB::table('orders')->where('id', $order->id)->update(['refer_and_earn_discount' => 0.255]);

        $whoDelivers === 'the panel' ? $this->deliverTheOrder($order) : $this->deliverAsTheSeller($order);
        $this->sendTheGoodsBack($order);

        return $order;
    }

    /** Asked for on the website, approved and paid at the panel's returns desk. */
    private function sendTheGoodsBack(object $order): void
    {
        $refund = $this->fileRefundOnTheWebsite(order: $order, customer: $order->customer);

        $this->openTheAdminPanel();
        $this->postJson(route('admin.refund-section.refund.refund-status-update'), [
            'id' => $refund->id, 'refund_status' => 'approved', 'approved_note' => 'The customer is sending it back',
        ])->assertOk();

        $this->approveTheRefund($refund);
        $this->flushHeaders();
    }

    /** A store with no base currency: each market sells in its own, the default one in riyals. */
    private function theStoreSellsInOneCurrencyInEachMarket(): void
    {
        $this->setSetting(type: 'currency_model', value: 'single_currency');
    }

    /** @return array{0: ?string, 1: ?float} */
    private function theOrdersRecord(object $order): array
    {
        $record = DB::table('orders')->where('id', $order->id)->sole();

        return [$record->currency_code, $record->currency_rate === null ? null : (float) $record->currency_rate];
    }

    /**
     * What the rows of this order say their amounts are counted in, for every table of the database that holds an amount beside an order's number.
     *
     * @return array<string, list<string|null>>
     */
    private function whatTheRowsSay(object $order): array
    {
        $said = [];

        foreach ($this->tablesThatHoldAnOrdersMoney() as $table) {
            $rows = DB::table($table)->where('order_id', $order->id)->get();
            if ($rows->isNotEmpty()) {
                $said[$table] = $rows->map(static fn (object $row): ?string => match (true) {
                    $table === self::COMMISSIONS => $row->currency,
                    ($row->currency_code ?? null) === null => null,
                    default => $row->currency_code . ' at ' . (float) $row->currency_rate,
                })->unique()->values()->all();
            }
        }

        ksort($said);

        return $said;
    }

    /** @return list<string> */
    private function tablesThatHoldAnOrdersMoney(): array
    {
        return array_values(array_filter(
            Schema::getTableListing(schema: Schema::getCurrentSchemaName(), schemaQualified: false),
            static function (string $table): bool {
                $columns = new Collection(Schema::getColumns($table));

                return $columns->contains('name', 'order_id') && $columns->contains(
                    static fn (array $column): bool => in_array($column['type_name'], ['decimal', 'numeric', 'double', 'float', 'real'], true)
                        && preg_match(self::NOT_AN_AMOUNT, $column['name']) !== 1,
                );
            },
        ));
    }

    /**
     * Every column of every row of this order in the eight tables, but the two that are new and the ones that name the row, its customer or its
     * product: two sales are two customers', and the copy of the product a line keeps says which of the two it was.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function theRowsOf(object $order): array
    {
        $names = array_flip([
            'currency_code', 'currency_rate', 'id', 'u_id', 'order_id', 'order_details_id', 'transaction_id', 'refund_id',
            'customer_id', 'payment_receiver_id', 'product_details',
        ]);

        return array_combine(OrderStorefrontSnapshot::MONEY_ROW_TABLES, array_map(
            static fn (string $table): array => DB::table($table)->where('order_id', $order->id)->orderBy('id')->get()
                ->map(static fn (object $row): array => array_diff_key((array) $row, $names))->all(),
            OrderStorefrontSnapshot::MONEY_ROW_TABLES,
        ));
    }

    /** `transactions` came with the installation and has no migration here that makes it, so the world's own shape of it is kept, without an index. */
    private function makeTheTablesAsAShopHasThem(): void
    {
        (require database_path(self::MIGRATION))->down();
        Schema::dropIfExists('order_taxes');
        require_once base_path('Modules/TaxModule/database/migrations/2025_05_26_121656_create_order_taxes_table.php');
        (new CreateOrderTaxesTable())->up();
        Schema::dropIfExists('order_details_rewards');
        (require database_path('migrations/2025_07_24_104352_create_order_details_rewards_table.php'))->up();
    }

    /** @return list<string> the indexes of a table that find the rows of one order: those that begin with its number */
    private function indexesByOrder(string $table): array
    {
        return (new Collection(Schema::getIndexes($table)))
            ->filter(static fn (array $index): bool => $index['columns'][0] === 'order_id')->pluck('name')->sort()->values()->all();
    }

    /** The database as it is before the migration. The service remembers a column it has seen, because no running shop ever loses one. */
    private function takeTheColumnsAway(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropColumn(['currency_code', 'currency_rate']));
        }
        app()->forgetInstance(OrderStorefrontSnapshot::class);
    }

    /** @return array<string, list<string>> what {@see whatTheRowsSay()} answers when no table that holds money of the order is silent */
    private function everyTableSays(string $currency): array
    {
        $said = [self::COMMISSIONS => [$currency], ...array_fill_keys(OrderStorefrontSnapshot::MONEY_ROW_TABLES, [$currency . ' at 1'])];
        ksort($said);

        return $said;
    }
}
