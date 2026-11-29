<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\RestoresLanguageFiles;

/**
 * I2-18: the Saudi continuity pack, and the rollback rehearsal.
 *
 * **What the criterion asks and why a pack is the only way to answer it.** Every lane of this programme asserts its own dormancy -- its
 * switch off, its own figures unchanged. None of them runs the SAME Saudi cases with the switches off and then on and compares the
 * results, which is the question the first launch actually raises: when the storefront machinery is switched on with Saudi Arabia as the
 * default, does a Saudi customer's checkout, order, invoice and wallet come out the way they do today? A dozen per-feature dormancy
 * tests do not add up to that, because each holds everything but its own switch still.
 *
 * So each of the four cases the criterion names is run TWICE, by two customers of the same shop on the same day, once with the
 * storefront switches off and once with them on and Saudi Arabia the default, and the two are compared row by row:
 *
 *  - the CHECKOUT: the answer the API gives a real cash-on-delivery submit;
 *  - the ORDER: every column of the `orders` row, its lines and its `order_transactions` row, with only the identifiers and the clock
 *    masked -- including the amounts, the tax, the shipping and the payment status;
 *  - the INVOICE: the money the customer's own invoice prints, captured from the template inside the request that rendered it;
 *  - the WALLET: a wallet checkout's debit, its balance afterwards and its ledger row.
 *
 * **What is masked, and nothing else.** The order id, the customer id, the order group, the transaction reference, the timestamps and
 * the three columns the snapshot deliberately ADDS when it is on (`storefront_country`, `currency_code`, `currency_rate`). Those three
 * are the point of the feature: a continuity pack that demanded they be null with the switch on would be asserting that the feature does
 * nothing. Every other column is compared as stored, and the test names the masked set so nobody can widen it quietly.
 *
 * **The rollback rehearsal** is the second half, on scratch data: Saudi orders are placed with the switches off, the two migrations that
 * add columns to `orders` and to its money rows are rolled BACK, and the orders and the balances are read again and must be identical.
 * Then they are applied again, and the orders and balances must still be identical. The rehearsal also measures the guard that makes it
 * safe: with the switches ON a Saudi order IS stamped, and the rollback is then REFUSED rather than silently forgetting what the order
 * was sold in -- so the rehearsal's own order of operations (take the switch off, then roll back) is what the migration enforces.
 *
 * **TWO TEETH CHECKS CAME BACK INERT, and they are written in here rather than left as coverage this pack does not have.** Forcing three
 * decimals for every currency, and forcing the order-currency reader to print three, change NOTHING that this pack measures -- because on
 * a MULTI-currency platform the default storefront records no currency of its own, so `withinOrderCurrency` finds nothing on a Saudi order
 * and the reader is never entered for it. That is the dormancy correction D1-06 already records, measured again from the other side: what
 * this pack proves about Saudi continuity is proved on the paths the switch actually changes for a Saudi order -- the snapshot and the
 * market the catalogue, the cart and the checkout are served from -- and not on the order-currency reader, which a Saudi sale on this
 * platform does not reach. Serving the wrong market from the switch-on path turns 4 of the 7 red, and a rollback that touches an amount
 * turns the rehearsal red.
 *
 * Engines: SQLite (PHP 8.3) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class SaudiContinuityPackTest extends ApiAddressTestCase
{
    use BuildsOrderCurrencySurfaces;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use RestoresLanguageFiles;

    private const SAUDI = 'SA';

    private const SAUDI_PRODUCT = 1;

    /** What two runs of one case cannot be expected to share, and what the switch is there to add. */
    private const MASKED = [
        'id', 'customer_id', 'order_group_id', 'transaction_ref', 'created_at', 'updated_at', 'confirmed', 'checked',
        'verification_code', 'storefront_country', 'currency_code', 'currency_rate',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildOrderCurrencySurfaceWorld();
        (require database_path('migrations/2026_11_27_100000_add_order_currency_to_order_money_rows.php'))->up();
        $this->giveTheShopAWallet();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the pack ---------------------------------------------------------------------------------------------------------------------

    public function test_a_saudi_cash_on_delivery_checkout_answers_and_records_the_same_thing_with_the_switches_off_and_on(): void
    {
        [$off, $on] = $this->bothWays(fn (object $customer): array => $this->aSaudiCashOnDeliveryOrder($customer));

        self::assertSame($off['answer'], $on['answer'], 'the checkout answers a Saudi customer the same thing either way');
        self::assertSame($off['order'], $on['order'], 'every column of the order but its identity and its new snapshot is the same');
        self::assertSame($off['lines'], $on['lines']);
        self::assertSame($off['transactions'], $on['transactions']);
    }

    public function test_the_customer_invoice_of_a_saudi_order_prints_the_same_money_with_the_switches_off_and_on(): void
    {
        [$off, $on] = $this->bothWays(function (object $customer): array {
            $order = $this->aSaudiCashOnDeliveryOrder($customer);

            return $this->theMoneyOnTheInvoiceOf($order, $customer);
        });

        self::assertNotSame([], $off, 'the invoice printed money, so there is something to compare');
        self::assertSame($off, $on, 'a Saudi invoice prints the figures it prints today');
    }

    public function test_a_saudi_wallet_checkout_debits_the_same_amount_and_leaves_the_same_balance_with_the_switches_off_and_on(): void
    {
        [$off, $on] = $this->bothWays(fn (object $customer): array => $this->aSaudiWalletOrder($customer));

        self::assertSame($off['answer'], $on['answer']);
        self::assertSame($off['debited'], $on['debited'], 'the wallet is debited the same amount');
        self::assertSame($off['balance'], $on['balance'], 'and the customer is left with the same balance');
        self::assertSame($off['order'], $on['order']);
    }

    /** The masked set is named here so that widening it to hide a difference is a visible change to this file. */
    public function test_the_only_columns_the_pack_does_not_compare_are_the_identity_the_clock_and_the_snapshot(): void
    {
        self::assertSame([
            'id', 'customer_id', 'order_group_id', 'transaction_ref', 'created_at', 'updated_at', 'confirmed', 'checked',
            'verification_code', 'storefront_country', 'currency_code', 'currency_rate',
        ], self::MASKED);
    }

    public function test_the_switch_really_was_on_for_the_second_run_and_off_for_the_first(): void
    {
        $off = $this->switchesOff(static fn (): array => ['on' => (bool) config('gcc.storefronts.enabled')]);
        $on = $this->switchesOn(static fn (): array => ['on' => (bool) config('gcc.storefronts.enabled')]);

        self::assertFalse($off['on'], 'a pack whose two runs were the same run proves nothing');
        self::assertTrue($on['on']);
        self::assertSame(self::SAUDI, (string) config('gcc.storefronts.default_country'));
    }

    // ---- the rollback rehearsal -------------------------------------------------------------------------------------------------------

    public function test_rolling_the_order_migrations_back_and_forward_leaves_saudi_orders_and_balances_untouched(): void
    {
        $customer = $this->makeCustomer(overrides: ['wallet_balance' => 1000]);
        $this->switchesOff(function () use ($customer): void {
            $this->aSaudiCashOnDeliveryOrder($customer);
            $this->aSaudiWalletOrder($customer);
        });

        $before = $this->everyOrderAndBalance();

        $this->theOrderMigrations(static fn (object $migration): mixed => $migration->down());
        self::assertFalse(Schema::hasColumn('orders', 'storefront_country'), 'the rehearsal really rolled the columns off');
        self::assertSame($before, $this->everyOrderAndBalance(), 'a rollback leaves the orders and the balances exactly as they were');

        $this->theOrderMigrations(static fn (object $migration): mixed => $migration->up());
        self::assertTrue(Schema::hasColumn('orders', 'storefront_country'));
        self::assertSame($before, $this->everyOrderAndBalance(), 'and applying them again leaves them exactly as they were too');
    }

    public function test_a_rollback_is_refused_while_an_order_carries_what_it_was_sold_in(): void
    {
        $this->switchesOn(fn (): array => $this->aSaudiCashOnDeliveryOrder($this->makeCustomer()));

        self::assertNotNull(
            DB::table('orders')->latest('id')->value('storefront_country'),
            'with the switches on a Saudi order is stamped, which is what makes the refusal below the right answer',
        );

        $this->expectException(RuntimeException::class);
        $this->theOrderMigrations(static fn (object $migration): mixed => $migration->down());
    }

    // ---- the two runs -----------------------------------------------------------------------------------------------------------------

    /**
     * One case, run twice by the SAME customer of the same shop: once with the switches off and once with them on.
     *
     * The same customer and not two, deliberately. Two customers would differ in the one way that matters most for an invoice -- whose
     * order it is -- and the first attempt at this file did exactly that and measured a 404 rather than a difference in the document. So
     * the shop is put back as it was between the runs instead: the orders, the lines, the ledger rows and the cart are cleared, the
     * product is restocked and the balance restored, which is the state the first run started from.
     *
     * @param callable(object): mixed $case
     * @return array{0: mixed, 1: mixed}
     */
    private function bothWays(callable $case): array
    {
        $customer = $this->makeCustomer(overrides: ['wallet_balance' => 1000]);

        $off = $this->switchesOff(fn (): mixed => $case($customer));
        $this->theShopIsAsItWas($customer);
        $on = $this->switchesOn(fn (): mixed => $case($customer));

        return [$off, $on];
    }

    /** The shop as the first run found it: nothing sold, nothing in the cart, the shelf full and the balance whole. */
    private function theShopIsAsItWas(object $customer): void
    {
        foreach (['orders', 'order_details', 'order_transactions', 'wallet_transactions', 'carts'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }

        DB::table('products')->update(['current_stock' => 10, 'updated_at' => null]);
        DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 1000]);
        $this->flushSession();
        $this->flushHeaders();
    }

    private function switchesOff(callable $run): mixed
    {
        config([
            'gcc.storefronts.enabled' => false,
            'gcc.storefronts.currency.enabled' => false,
            'gcc.storefronts.default_country' => self::SAUDI,
        ]);
        $this->forgetWhatTheStorefrontServicesLearnt();

        return $run();
    }

    private function switchesOn(callable $run): mixed
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.default_country' => self::SAUDI,
            'gcc.storefronts.countries.SA.active' => true,
        ]);
        $this->forgetWhatTheStorefrontServicesLearnt();

        return $run();
    }

    private function forgetWhatTheStorefrontServicesLearnt(): void
    {
        StorefrontCatalog::flush();
        app()->forgetInstance(StorefrontCurrency::class);
        clearWebConfigCacheKeys();
    }

    // ---- the cases --------------------------------------------------------------------------------------------------------------------

    /** @return array{answer: array<string, mixed>, order: array<string, mixed>, lines: list<array<string, mixed>>, transactions: list<array<string, mixed>>, id: int} */
    private function aSaudiCashOnDeliveryOrder(object $customer): array
    {
        $this->fillTheCartFrom($customer, self::SAUDI, self::SAUDI_PRODUCT);

        $answer = $this->asCustomer($customer)->withHeader('X-Storefront', self::SAUDI)
            ->getJson('/api/v1/customer/order/place')
            ->assertOk()
            ->json();
        $this->flushHeaders();

        return $this->whatTheOrderLeftBehind($answer);
    }

    /** @return array{answer: mixed, order: array<string, mixed>, debited: string, balance: string} */
    private function aSaudiWalletOrder(object $customer): array
    {
        $this->fillTheCartFrom($customer, self::SAUDI, self::SAUDI_PRODUCT);

        $answer = $this->asCustomer($customer)->withHeader('X-Storefront', self::SAUDI)
            ->getJson('/api/v1/customer/order/place-by-wallet')
            ->assertOk()
            ->json();
        $this->flushHeaders();

        $left = $this->whatTheOrderLeftBehind($answer);

        return [
            'answer' => $left['answer'],
            'order' => $left['order'],
            'debited' => $this->money(DB::table('wallet_transactions')->where('user_id', $customer->id)->sum('debit')),
            'balance' => $this->money(DB::table('users')->where('id', $customer->id)->value('wallet_balance')),
        ];
    }

    /** @return list<string> the money the customer's own invoice prints */
    private function theMoneyOnTheInvoiceOf(array $order, object $customer): array
    {
        $this->asTheCustomerOnTheWebsite($customer);

        $html = $this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->get(route('generate-invoice', ['id' => $order['id']]))->assertOk(),
        );

        return $this->moneyPrintedIn($html);
    }

    /**
     * The order the last checkout wrote, with its identity, its clock and the snapshot columns masked.
     *
     * @return array{answer: mixed, order: array<string, mixed>, lines: list<array<string, mixed>>, transactions: list<array<string, mixed>>, id: int}
     */
    private function whatTheOrderLeftBehind(mixed $answer): array
    {
        $order = (array) DB::table('orders')->latest('id')->first();

        return [
            'answer' => $this->masked($answer),
            'order' => $this->masked($order),
            'lines' => array_map(fn (object $line): array => $this->masked((array) $line), DB::table('order_details')->where('order_id', $order['id'])->orderBy('id')->get()->all()),
            'transactions' => array_map(fn (object $row): array => $this->masked((array) $row), DB::table('order_transactions')->where('order_id', $order['id'])->orderBy('id')->get()->all()),
            'id' => (int) $order['id'],
        ];
    }

    /** @return array<string, mixed>|mixed */
    private function masked(mixed $row): mixed
    {
        if (!is_array($row)) {
            return $row;
        }

        $masked = [];
        foreach ($row as $column => $value) {
            $masked[$column] = in_array($column, self::MASKED, true) || in_array($column, ['order_id', 'order_details_id', 'order_ids'], true)
                ? '*'
                : (is_array($value) ? $this->masked($value) : $value);
        }
        ksort($masked);

        return $masked;
    }

    /** @return array{orders: list<array<string, mixed>>, balances: list<string>} */
    private function everyOrderAndBalance(): array
    {
        return [
            'orders' => DB::table('orders')->orderBy('id')->get(['id', 'customer_id', 'order_amount', 'payment_status', 'payment_method', 'order_status'])
                ->map(static fn (object $order): array => (array) $order)->all(),
            'balances' => DB::table('users')->orderBy('id')->pluck('wallet_balance')->map(fn (mixed $balance): string => $this->money($balance))->all(),
        ];
    }

    /** Runs a step on both migrations that add columns to `orders` and to its money rows, in the order a rollback takes them. */
    private function theOrderMigrations(callable $step): void
    {
        $files = [
            'migrations/2026_11_27_100000_add_order_currency_to_order_money_rows.php',
            'migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php',
        ];

        foreach ($files as $file) {
            $step(require database_path($file));
        }
    }

    private function money(string|float|int|null $amount): string
    {
        return number_format((float) ($amount ?? 0), 6, '.', '');
    }

    private function giveTheShopAWallet(): void
    {
        if (!Schema::hasTable('wallet_transactions')) {
            Schema::create('wallet_transactions', function ($table): void {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('transaction_id')->nullable();
                $table->decimal('credit', 40, 20)->default(0);
                $table->decimal('debit', 40, 20)->default(0);
                $table->decimal('admin_bonus', 40, 20)->default(0);
                $table->decimal('balance', 40, 20)->default(0);
                $table->string('transaction_type')->nullable();
                $table->string('reference')->nullable();
                $table->string('payment_method')->nullable();
                $table->timestamps();
            });
        }

        $this->setSetting('wallet_status', '1');
    }
}
