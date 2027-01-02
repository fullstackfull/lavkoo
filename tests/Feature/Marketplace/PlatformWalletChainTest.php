<?php

namespace Tests\Feature\Marketplace;

use App\Contracts\Repositories\AdminWalletRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\AdminWallet;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Services\Marketplace\PlatformWalletChain;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use App\Services\Staff\StaffCountryScope;
use App\Utils\OrderManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\OrderPipelineTestCase;
use Tests\Support\BuildsTheSettlementTables;

/**
 * The platform's own wallet is kept per legal entity and currency (E-17.3).
 *
 * `admin_wallets` has held one row since the platform was built -- `admin_id` 1 -- and every figure on it is a running total. With a second
 * market selling, riyals and dirhams are added into each of those totals and nothing on the table records which was which, so unlike the
 * seller ledger they cannot be told apart again afterwards. `App\Services\Marketplace\PlatformWalletChain` is the one place that says which
 * row an amount belongs to, and the writers of the platform's share of an order all narrow their query there.
 *
 * The real writers are driven, not the service alone: an inhouse cash-on-delivery order marked delivered is what books the platform's
 * commission, inhouse earning and tax, and `OrderManager` and `OrderRepository` hold two copies of that code which both panels and all
 * three seller APIs reach. A test of the service that never ran a writer would pass with the writers still naming `admin_id = 1`.
 */
class PlatformWalletChainTest extends OrderPipelineTestCase
{
    use BuildsTheSettlementTables;

    private const SWITCH = 'gcc.ledgers.platform_wallet_keyed_by_entity_and_currency';

    /** The two columns the migration adds, which the test world has to carry for the chain to be able to use them. */
    private const KEY_COLUMNS = [PlatformWalletChain::ENTITY_COLUMN, PlatformWalletChain::CURRENCY_COLUMN];

    private const KEY_INDEX = 'admin_wallets_admin_id_legal_entity_id_currency_code_index';

    /** The platform's account as the readers of this table name it, which the chain narrows and never replaces. */
    private const THE_ACCOUNT = ['admin_id' => PlatformWalletChain::PLATFORM_ADMIN_ID];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->createTheSettlementTables();
        $this->recordTheCompanyAndTheCurrency();
        $this->makeCustomer(['id' => 1]);

        DB::table('sellers')->updateOrInsert(['id' => 1], ['f_name' => 'In House', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('shops')->updateOrInsert(['id' => 1], ['seller_id' => 1, 'name' => 'Platform', 'author_type' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, array{0: string}> the two writers of the platform's share of an order: the panels' and the APIs' copies of one piece of code */
    public static function everyWriterOfThePlatformsShare(): array
    {
        return [
            'OrderManager (the delivery-man and seller APIs)' => ['order_manager'],
            'OrderRepository (the admin and vendor panels)' => ['order_repository'],
        ];
    }

    // ---- dormancy -----------------------------------------------------------------------------------------------------------------------

    /**
     * Dormancy on this table is measured in STATEMENT TEXT and not only in figures, because a pin on the refund payout hashes the
     * statements the route issues (`RefundGivesBackTheOriginalPaymentTest`). So the chain hands a caller's query straight back while
     * chains are not kept apart -- and the three spellings below are the three the twelve writers of this table really use: seven write
     * `where('admin_id', 1)`, the rest `where(['admin_id' => 1])`, which `Builder::where()` NESTS and so parenthesises, and the refund
     * reversal keys by the ORDER'S OWN seller.
     *
     * That last one is why the chain may not name the account itself: `seller_is = 'admin'` implies `seller_id = 1` by a convention every
     * writer of an order in this repository follows, not by a rule the schema enforces, so substituting the literal would change the query
     * of a Saudi figure on a path nobody asked to change.
     *
     * @return array<string, array{0: string}>
     */
    public static function everySpellingOfTheAccountItsWritersUse(): array
    {
        return [
            "where('admin_id', 1), as the seven readers write it" => ['plain'],
            "where(['admin_id' => 1]), which nests and so parenthesises" => ['nested'],
            'where([admin_id => the order’s own seller]), the refund reversal’s account' => ['the order’s seller'],
        ];
    }

    #[DataProvider('everySpellingOfTheAccountItsWritersUse')]
    public function test_while_chains_are_not_kept_apart_a_callers_statement_is_handed_back_byte_for_byte(string $spelling): void
    {
        config([self::SWITCH => false]);

        $base = $this->theAccountSpeltAs($spelling);
        $narrowed = PlatformWalletChain::ofTheOrder(order: ['legal_entity_id' => 7, 'currency_code' => 'KWD'])->narrow($this->theAccountSpeltAs($spelling));

        $this->assertSame($base->toSql(), $narrowed->toSql(), 'the statement issued while chains are not kept apart is the caller’s own');
        $this->assertSame($base->getBindings(), $narrowed->getBindings(), 'and so are its bindings');
        $this->assertSame([], PlatformWalletChain::ofTheOrder(order: ['legal_entity_id' => 7, 'currency_code' => 'KWD'])->keyForWriting());
    }

    /** And the other direction, so that handing the query back is not the only thing this class can do. */
    #[DataProvider('everySpellingOfTheAccountItsWritersUse')]
    public function test_once_chains_are_kept_apart_the_callers_own_account_is_narrowed_and_not_replaced(string $spelling): void
    {
        config([self::SWITCH => true]);

        $base = $this->theAccountSpeltAs($spelling);
        $narrowed = PlatformWalletChain::ofTheOrder(order: ['legal_entity_id' => 7, 'currency_code' => 'KWD'])->narrow($this->theAccountSpeltAs($spelling));

        $this->assertStringStartsWith($base->toSql(), $narrowed->toSql(), 'the caller’s own account predicate is still the front of the statement');
        $this->assertStringContainsString(PlatformWalletChain::ENTITY_COLUMN, $this->readableSql($narrowed->toSql()), 'and the company is added to it');
        $this->assertSame($base->getBindings(), array_slice($narrowed->getBindings(), 0, count($base->getBindings())), 'without rebinding the account');
        $this->assertSame(
            [7, '', 'KWD'],
            array_values(array_slice($narrowed->getBindings(), count($base->getBindings()))),
            'the company, the empty string the unlabelled rows are read through, and the currency',
        );
    }

    private function theAccountSpeltAs(string $spelling): Builder
    {
        return match ($spelling) {
            'plain' => AdminWallet::where('admin_id', 1),
            'nested' => AdminWallet::where(['admin_id' => 1]),
            default => AdminWallet::where(['admin_id' => 7]),
        };
    }

    #[DataProvider('everyWriterOfThePlatformsShare')]
    public function test_while_chains_are_not_kept_apart_an_order_of_another_market_books_into_the_one_wallet(string $writer): void
    {
        config([self::SWITCH => false]);

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 501, company: 7, currency: 'KWD'), writer: $writer);

        $wallets = DB::table('admin_wallets')->get();
        $this->assertCount(1, $wallets, 'the platform keeps the one wallet it has always had while the switch is off');
        $this->assertEquals(10.0, $wallets[0]->commission_earned);
        $this->assertNull($wallets[0]->{PlatformWalletChain::ENTITY_COLUMN});
        $this->assertNull($wallets[0]->{PlatformWalletChain::CURRENCY_COLUMN});
    }

    #[DataProvider('everyWriterOfThePlatformsShare')]
    public function test_before_the_migration_has_run_the_switch_changes_nothing(string $writer): void
    {
        config([self::SWITCH => true]);
        $this->forgetTheCompanyAndTheCurrency();

        $this->assertFalse(PlatformWalletChain::columnsAreRecorded());

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 502, company: 7, currency: 'KWD'), writer: $writer);
        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 503, company: 9, currency: 'SAR'), writer: $writer);

        $wallets = DB::table('admin_wallets')->get();
        $this->assertCount(1, $wallets, 'a host that has not migrated keeps the one row rather than refusing to book a sale');
        $this->assertEquals(20.0, $wallets[0]->commission_earned);
    }

    // ---- one wallet per company and currency --------------------------------------------------------------------------------------------

    #[DataProvider('everyWriterOfThePlatformsShare')]
    public function test_the_platform_keeps_a_wallet_of_its_own_per_company(string $writer): void
    {
        config([self::SWITCH => true]);

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 511, company: 7, currency: 'KWD'), writer: $writer);
        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 512, company: 9, currency: 'KWD'), writer: $writer);

        $this->assertSame(
            [[7, 'KWD', 10.0], [9, 'KWD', 10.0]],
            $this->everyChainsCommission(),
            'the money of two companies is never in one set of totals',
        );
    }

    #[DataProvider('everyWriterOfThePlatformsShare')]
    public function test_the_platform_keeps_a_wallet_of_its_own_per_currency(string $writer): void
    {
        config([self::SWITCH => true]);

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 521, company: 7, currency: 'KWD'), writer: $writer);
        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 522, company: 7, currency: 'AED'), writer: $writer);

        $this->assertSame(
            [[7, 'AED', 10.0], [7, 'KWD', 10.0]],
            $this->everyChainsCommission(),
            'a dinar and a dirham are never added into one figure',
        );
    }

    #[DataProvider('everyWriterOfThePlatformsShare')]
    public function test_a_second_order_of_one_market_adds_to_that_markets_own_wallet(string $writer): void
    {
        config([self::SWITCH => true]);

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 531, company: 7, currency: 'KWD'), writer: $writer);
        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 532, company: 7, currency: 'KWD'), writer: $writer);

        $this->assertSame([[7, 'KWD', 20.0]], $this->everyChainsCommission());
    }

    /**
     * The row every installation already has carries both columns empty and holds years of Saudi money. An order that names neither -- which
     * is every order of the platform today, because an order carries a company only while legal entities are on and a currency only while
     * storefront currencies are -- belongs to that same chain, so the history stays in one piece instead of a new row appearing beside it.
     */
    #[DataProvider('everyWriterOfThePlatformsShare')]
    public function test_an_order_that_names_neither_books_into_the_installations_own_row(string $writer): void
    {
        config([self::SWITCH => true]);
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'commission_earned' => 100, 'inhouse_earning' => 0, 'withdrawn' => 0, 'delivery_charge_earned' => 0, 'pending_amount' => 0, 'total_tax_collected' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 541, company: null, currency: null), writer: $writer);

        $wallets = DB::table('admin_wallets')->get();
        $this->assertCount(1, $wallets, 'the unlabelled row is the base chain, so no new row opens beside the Saudi history');
        $this->assertEquals(110.0, $wallets[0]->commission_earned);
    }

    /** An order stamped with the store's base currency and no company is the same chain as the unlabelled row: years of history are one currency's. */
    #[DataProvider('everyWriterOfThePlatformsShare')]
    public function test_an_order_of_the_base_currency_books_into_the_installations_own_row(string $writer): void
    {
        config([self::SWITCH => true]);
        $this->useTheBaseCurrency(code: 'SAR');
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'commission_earned' => 100, 'inhouse_earning' => 0, 'withdrawn' => 0, 'delivery_charge_earned' => 0, 'pending_amount' => 0, 'total_tax_collected' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 551, company: null, currency: 'sar '), writer: $writer);

        $wallets = DB::table('admin_wallets')->get();
        $this->assertCount(1, $wallets, 'an entry labelled with the base currency belongs to the chain the unlabelled rows are in');
        $this->assertEquals(110.0, $wallets[0]->commission_earned);
    }

    /**
     * And the case that says the company half is STRICT, which is `LedgerChain`'s rule on the seller ledger read here: an order stamped with
     * a company is not in the chain of the rows that name none. The platform's Saudi history is not restated as the Saudi company's -- that
     * is a migration of real money with an owner behind it -- so with legal entities on, a Saudi order opens a row of its own.
     */
    public function test_an_order_that_names_a_company_is_not_in_the_chain_of_the_unlabelled_row(): void
    {
        config([self::SWITCH => true]);
        $this->useTheBaseCurrency(code: 'SAR');
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'commission_earned' => 100, 'inhouse_earning' => 0, 'withdrawn' => 0, 'delivery_charge_earned' => 0, 'pending_amount' => 0, 'total_tax_collected' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 561, company: 1, currency: 'SAR'), writer: 'order_manager');

        $this->assertEquals(100.0, DB::table('admin_wallets')->whereNull(PlatformWalletChain::ENTITY_COLUMN)->value('commission_earned'));
        $this->assertSame([[1, null, 10.0]], $this->everyChainsCommission(onlyLabelled: true));
    }

    // ---- the readers --------------------------------------------------------------------------------------------------------------------

    public function test_the_repository_reads_the_row_of_the_chain_it_is_given_and_takes_from_that_one(): void
    {
        config([self::SWITCH => true]);
        $repository = app(AdminWalletRepositoryInterface::class);

        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 571, company: 7, currency: 'KWD'), writer: 'order_manager');
        $this->bookThePlatformsShareOf(order: $this->placeAnInhouseOrder(id: 572, company: 9, currency: 'AED'), writer: 'order_manager');

        $kuwait = PlatformWalletChain::ofTheOrder(order: ['legal_entity_id' => 7, 'currency_code' => 'KWD']);
        $repository->takeFromTheWalletOfTheChain(chain: $kuwait, params: self::THE_ACCOUNT, total: 'inhouse_earning', amount: 45);

        $this->assertEquals(55.0, $repository->getTheWalletOfTheChain(chain: $kuwait, params: self::THE_ACCOUNT)->inhouse_earning);
        $this->assertEquals(
            100.0,
            $repository->getTheWalletOfTheChain(chain: PlatformWalletChain::ofTheOrder(order: ['legal_entity_id' => 9, 'currency_code' => 'AED']), params: self::THE_ACCOUNT)->inhouse_earning,
            'a write to one market’s wallet reaches no other market’s, which keeps the earning its own order booked',
        );
    }

    /** A refund that found no row to take from would leave its amount with the platform and say nothing. */
    public function test_nothing_is_taken_from_a_chain_that_has_no_row(): void
    {
        config([self::SWITCH => true]);
        $this->expectException(ModelNotFoundException::class);

        app(AdminWalletRepositoryInterface::class)->takeFromTheWalletOfTheChain(
            chain: PlatformWalletChain::ofTheOrder(order: ['legal_entity_id' => 7, 'currency_code' => 'KWD']),
            params: self::THE_ACCOUNT,
            total: 'inhouse_earning',
            amount: 45,
        );
    }

    /**
     * The money of an order that waits for its delivery: its own chain's row of the platform's own account moves, and only while that very order is held. A row an
     * employee of another country is not shown was written all the same.
     */
    public function test_what_is_held_for_an_order_moves_in_the_row_of_its_own_chain_and_no_other(): void
    {
        config([self::SWITCH => true]);
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        $kuwait = $this->placeAnInhouseOrder(id: 581, company: 7, currency: 'KWD');
        $dubai = $this->placeAnInhouseOrder(id: 582, company: 9, currency: 'AED');
        DB::table('order_transactions')->insert(['order_id' => $kuwait->id, 'seller_id' => 1, 'customer_id' => 1, 'transaction_id' => 'held', 'status' => 'hold']);
        foreach (['the platform in Kuwait' => [1, 7, 'KWD'], 'the platform in Dubai' => [1, 9, 'AED'], 'another account' => [2, 7, 'KWD']] as [$account, $company, $currency]) {
            DB::table('admin_wallets')->insert(['admin_id' => $account, PlatformWalletChain::ENTITY_COLUMN => $company, PlatformWalletChain::CURRENCY_COLUMN => $currency, 'pending_amount' => 100]);
        }
        request()->attributes->set('staff_country_scope', ['SA']);
        app(StaffCountryScope::class)->narrowTo(request: request(), subjects: [StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS]);
        $this->assertSame(0, OrderTransaction::query()->count(), 'the premise: the held row is hidden from this request');

        $held = app(MoneyHeldUntilDelivery::class);
        $held->take(order: $kuwait, amount: 40);
        $held->add(order: $kuwait, amount: 15);
        $held->take(order: $dubai, amount: 30);
        $held->add(order: $dubai, amount: 5);

        $this->assertEquals(
            [75.0, 100.0, 100.0],
            DB::table('admin_wallets')->orderBy('admin_id')->orderBy(PlatformWalletChain::ENTITY_COLUMN)->pluck('pending_amount')->map(static fn (mixed $amount): float => (float) $amount)->all(),
            'the platform in Kuwait, the platform in Dubai, whose order is not held, and an account that is not the platform’s',
        );
    }

    /** The dashboard's single card reads the base chain, which is the Saudi figures it has always shown, and not an arbitrary row of the table. */
    public function test_the_base_chain_is_what_a_reader_asking_for_the_platforms_wallet_is_given(): void
    {
        config([self::SWITCH => true]);
        $this->useTheBaseCurrency(code: 'SAR');
        DB::table('admin_wallets')->insert(['admin_id' => 1, PlatformWalletChain::ENTITY_COLUMN => 7, PlatformWalletChain::CURRENCY_COLUMN => 'KWD', 'commission_earned' => 70, 'inhouse_earning' => 0, 'withdrawn' => 0, 'delivery_charge_earned' => 0, 'pending_amount' => 0, 'total_tax_collected' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'commission_earned' => 100, 'inhouse_earning' => 0, 'withdrawn' => 0, 'delivery_charge_earned' => 0, 'pending_amount' => 0, 'total_tax_collected' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertEquals(
            100.0,
            app(AdminWalletRepositoryInterface::class)->getTheWalletOfTheChain(chain: PlatformWalletChain::theBaseChain(), params: self::THE_ACCOUNT)->commission_earned,
        );
    }

    // ---- the migration ------------------------------------------------------------------------------------------------------------------

    public function test_the_migration_adds_the_two_columns_and_the_index_and_runs_twice(): void
    {
        $this->forgetTheCompanyAndTheCurrency();

        $migration = $this->theColumnMigration();
        $migration->up();
        $migration->up();

        foreach (self::KEY_COLUMNS as $column) {
            $this->assertTrue(Schema::hasColumn('admin_wallets', $column));
        }
        $this->assertTrue(Schema::hasIndex('admin_wallets', self::KEY_INDEX));
    }

    public function test_the_rollback_is_refused_while_a_row_names_a_company_or_a_currency(): void
    {
        DB::table('admin_wallets')->insert(['admin_id' => 1, PlatformWalletChain::ENTITY_COLUMN => 7, PlatformWalletChain::CURRENCY_COLUMN => 'KWD', 'commission_earned' => 70, 'inhouse_earning' => 0, 'withdrawn' => 0, 'delivery_charge_earned' => 0, 'pending_amount' => 0, 'total_tax_collected' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->expectExceptionMessage('kept per company and currency');
        $this->theColumnMigration()->down();
    }

    // ---- nothing else may name the row ---------------------------------------------------------------------------------------------------

    /**
     * Every place in the application that reads or writes the platform's own wallet, and how. A new one is added here in the same change
     * that adds it, which is what stops a twenty-first site booking money into the one row again once the chains are kept apart.
     *
     * @var array<string, string>
     */
    private const EVERY_PLACE_THAT_NAMES_THE_PLATFORMS_WALLET = [
        'app/Contracts/Repositories/AdminWalletRepositoryInterface.php' => 'declares the two chain-aware methods',
        'app/Http/Controllers/Admin/Order/RefundController.php' => 'reverses an inhouse earning in the chain of the order it refunds',
        'app/Http/Controllers/Customer/PaymentController.php' => 'imports the model and names no row of it',
        'app/Http/Controllers/RestAPI/v1/OrderEditController.php' => 'imports the model and names no row of it',
        'app/Models/AdminWallet.php' => 'the model, which declares the two key columns fillable',
        'app/Repositories/AdminWalletRepository.php' => 'the repository the chain-aware readers and writers go through',
        'app/Services/Marketplace/PlatformWalletChain.php' => 'the chain itself: the one place that says which row an amount belongs to',
        'app/Services/Money/WhatABalanceIsCountedIn.php' => 'reads which currencies opened a row of their own, for the label of the dashboard card, and no amount',
        'app/Services/Odoo/Documents/Register/DocumentEvents.php' => 'names the table in the register of what is told to Odoo, and neither reads nor writes an amount of it',
        'app/Services/Refund/TheCommissionOfARefund.php' => 'takes the commission a refund gives the shop back off what the platform earned, in the chain of the order',
        'app/Services/Settlement/AWalletSaleAtAShopsTill.php' => 'holds what a customer’s wallet paid at a shop’s till, in the chain of the order, and lets go of it when the sale is cancelled',
        'app/Services/Settlement/DeliverySettlement.php' => 'the one booking of the platform’s share of a delivered order, which both the panels and the APIs now call',
        'app/Services/Settlement/MoneyHeldUntilDelivery.php' => 'moves what the platform holds of an order until its delivery, in the chain of the order: a due that was paid, a return that was given',
        'app/Traits/InstallationTrail.php' => 'NOT routed, and right not to be: it opens the installation’s own unlabelled row, which IS the base chain, at install time and never again',
        'app/Utils/OrderManager.php' => 'the opener of a chain’s row, which every other caller of the settlement reaches it through',
        'app/Utils/module-helper.php' => 'the auction commission',
    ];

    /** What a reason starts with when the place is deliberately left naming the one row, so the guard below does not report it twice. */
    private const NOT_ROUTED = 'NOT routed';

    public function test_every_place_that_names_the_platforms_wallet_is_listed_with_what_it_does(): void
    {
        $found = [];
        foreach ($this->applicationSources() as $path) {
            if (preg_match('/\bAdminWallet(?!History)|[\'"`]admin_wallets[\'"`]/', $this->codeOf($path)) === 1) {
                $found[] = $path;
            }
        }

        sort($found);
        $listed = array_keys(self::EVERY_PLACE_THAT_NAMES_THE_PLATFORMS_WALLET);
        sort($listed);

        $this->assertSame(
            $listed,
            $found,
            'A place that reads or writes the platform’s own wallet appeared or went away. Add it to EVERY_PLACE_THAT_NAMES_THE_PLATFORMS_WALLET with what it does, '
            . 'and route it through PlatformWalletChain so its money lands in the chain of the company and the currency it belongs to.',
        );
    }

    public function test_every_writer_of_the_platforms_wallet_narrows_its_query_through_the_chain(): void
    {
        $unnarrowed = [];
        foreach (self::EVERY_PLACE_THAT_NAMES_THE_PLATFORMS_WALLET as $path => $reason) {
            $code = $this->codeOf($path);
            if (str_starts_with($reason, self::NOT_ROUTED)) {
                continue;
            }
            if (preg_match('/admin_id[\'"]?\s*(=>|,)\s*1\b/', $code) === 1 && !str_contains($code, 'PlatformWalletChain')) {
                $unnarrowed[] = $path;
            }
        }

        $this->assertSame([], $unnarrowed, 'these name the platform’s account directly and never ask which chain the money belongs to');
        $this->assertSame(
            ['app/Traits/InstallationTrail.php'],
            array_keys(array_filter(self::EVERY_PLACE_THAT_NAMES_THE_PLATFORMS_WALLET, fn (string $reason): bool => str_starts_with($reason, self::NOT_ROUTED))),
            'one place is left naming the one row: the installer, which opens the base chain',
        );
    }

    // ---- the world ----------------------------------------------------------------------------------------------------------------------

    /** An inhouse cash-on-delivery order of one line, which is the shape whose delivery books the platform's commission, earning and tax. */
    private function placeAnInhouseOrder(int $id, ?int $company, ?string $currency): Order
    {
        $this->insertOrder(id: $id, overrides: [
            'seller_id' => 1,
            'seller_is' => 'admin',
            'order_status' => 'delivered',
            'payment_status' => 'paid',
            'payment_method' => 'cash_on_delivery',
            'order_amount' => 100,
            'admin_commission' => 10,
            'total_tax_amount' => 5,
            'shipping_cost' => 0,
            'shipping_responsibility' => 'inhouse_shipping',
            'discount_amount' => 0,
            'extra_discount' => 0,
            'is_shipping_free' => false,
            PlatformWalletChain::ENTITY_COLUMN => $company,
            PlatformWalletChain::CURRENCY_COLUMN => $currency,
        ]);

        DB::table('order_details')->insert([
            'order_id' => $id,
            'product_id' => 1,
            'seller_id' => 1,
            'qty' => 1,
            'price' => 100,
            'discount' => 0,
            'tax' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Order::findOrFail($id);
    }

    private function bookThePlatformsShareOf(Order $order, string $writer): void
    {
        $writer === 'order_manager'
            ? OrderManager::getWalletManageOnOrderStatusChange(order: $order, received_by: 'admin')
            : app(OrderRepositoryInterface::class)->manageWalletOnOrderStatusChange(order: $order, receivedBy: 'admin');
    }

    /** @return list<array{0: int|null, 1: string|null, 2: float}> the commission of every chain the table holds, by company then currency */
    private function everyChainsCommission(bool $onlyLabelled = false): array
    {
        return DB::table('admin_wallets')
            ->when($onlyLabelled, fn ($query) => $query->whereNotNull(PlatformWalletChain::ENTITY_COLUMN))
            ->orderBy(PlatformWalletChain::ENTITY_COLUMN)
            ->orderBy(PlatformWalletChain::CURRENCY_COLUMN)
            ->get()
            ->map(fn (object $row): array => [
                $row->{PlatformWalletChain::ENTITY_COLUMN} === null ? null : (int) $row->{PlatformWalletChain::ENTITY_COLUMN},
                $row->{PlatformWalletChain::CURRENCY_COLUMN},
                (float) $row->commission_earned,
            ])
            ->all();
    }

    /** The world carries the two columns of the migration, on the orders and on the platform's wallet, as a migrated host does. */
    private function recordTheCompanyAndTheCurrency(): void
    {
        foreach (['orders', 'admin_wallets'] as $table) {
            if (!Schema::hasColumn($table, PlatformWalletChain::ENTITY_COLUMN)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->unsignedBigInteger(PlatformWalletChain::ENTITY_COLUMN)->nullable());
            }
            if (!Schema::hasColumn($table, PlatformWalletChain::CURRENCY_COLUMN)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string(PlatformWalletChain::CURRENCY_COLUMN, 10)->nullable());
            }
        }

        Schema::table('admin_wallets', fn (Blueprint $table) => $table->index(['admin_id', ...self::KEY_COLUMNS], self::KEY_INDEX));
    }

    /** A host that has not run the migration. The index goes FIRST: SQLite refuses to drop a column an index names, where MariaDB drops it and the index with it. */
    private function forgetTheCompanyAndTheCurrency(): void
    {
        Schema::table('admin_wallets', fn (Blueprint $table) => $table->dropIndex(self::KEY_INDEX));
        Schema::table('admin_wallets', fn (Blueprint $table) => $table->dropColumn(self::KEY_COLUMNS));
    }

    private function useTheBaseCurrency(string $code): void
    {
        DB::table('currencies')->updateOrInsert(['id' => 1], ['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => 1]);
    }

    private function theColumnMigration(): object
    {
        return require base_path('database/migrations/2027_01_24_100001_add_company_and_currency_to_admin_wallets_table.php');
    }

    /** @return list<string> every PHP file of the application, relative to the project root */
    private function applicationSources(): array
    {
        $found = [];
        foreach (['app', 'Modules'] as $tree) {
            $directory = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($tree)));
            foreach ($directory as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $found[] = str_replace(base_path() . '/', '', $file->getPathname());
                }
            }
        }

        return $found;
    }

    /** The source with its comments taken out: a docblock naming AdminWallet to explain itself is not a place that names the row. */
    private function codeOf(string $path): string
    {
        $code = '';
        foreach (token_get_all((string) file_get_contents(base_path($path))) as $token) {
            $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
        }

        return $code;
    }

    /** A SQL-text assertion is engine-specific: SQLite writes `from "admin_wallets"` and MariaDB `` from `admin_wallets` ``. */
    private function readableSql(string $sql): string
    {
        return str_replace(['"', '`'], '', $sql);
    }
}
