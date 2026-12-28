<?php

namespace Tests\Feature\StaffScope;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffPermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AssertsNarrowedOrderReads;
use Tests\Support\BuildsStaffOrderWorld;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RendersNoViews;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The verification G1-11's card deferred: the named permission driven through the REAL wallet and loyalty report screens, as a restricted
 * employee, with and without the key, on the engine CI runs.
 *
 * {@see TransactionsOfEveryCountryCapabilityTest} proves the decision the capability makes. This proves the screens obey it: the same
 * employee, the same two routes and the same three ledger rows -- Kuwaiti, Saudi, and one that names no market and therefore belongs to the
 * default one -- read first without the key and then with it, so a screen that ignored the permission and a screen that ignored the scope
 * both fail. The last case asks the one question a widening permission must answer NO to: in the very request in which the ledger is
 * un-narrowed, are the employee's ORDERS still narrowed.
 */
class TransactionsOfEveryCountryOnTheRealScreensTest extends TestCase
{
    use AssertsNarrowedOrderReads;
    use BuildsStaffOrderWorld;
    use BuildsStaffScopeWorld;
    use RendersNoViews;
    use RestoresLanguageFiles;

    private const KUWAITI = 10;

    private const SAUDI = 20;

    private const NO_MARKET = 30;

    /** An employee whose role holds `people` -- the module both report routes ask for -- and nothing else. */
    private const NARROWED_STAFF = 71;

    /** The finance reader: the same `people` module, plus the named permission of G1-11. */
    private const FINANCE_STAFF = 72;

    private const CUSTOMER = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildTheCurrencyOfTheShop();
        $this->buildTheTwoLedgers();
        $this->buildTheTwoEmployees();
        DB::table('business_settings')->updateOrInsert(['type' => 'wallet_status'], ['value' => 1]);
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        Schema::dropIfExists('users');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('loyalty_point_transactions');

        parent::tearDown();
    }

    private function buildTheTwoEmployees(): void
    {
        DB::table('admin_roles')->insert([
            ['id' => 51, 'name' => 'People', 'module_access' => json_encode(['people', 'reports']), 'status' => 1],
            ['id' => 52, 'name' => 'Finance', 'module_access' => json_encode(['people', 'reports', StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY]), 'status' => 1],
        ]);
        DB::table('admins')->insert([
            ['id' => self::NARROWED_STAFF, 'name' => 'People', 'email' => 'people@example.test', 'admin_role_id' => 51],
            ['id' => self::FINANCE_STAFF, 'name' => 'Finance', 'email' => 'finance@example.test', 'admin_role_id' => 52],
        ]);
    }

    private function buildTheTwoLedgers(): void
    {
        foreach (['wallet_transactions' => true, 'loyalty_point_transactions' => false] as $ledger => $withAdminBonus) {
            Schema::dropIfExists($ledger);
            Schema::create($ledger, function (Blueprint $table) use ($withAdminBonus): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->uuid('transaction_id')->nullable();
                $table->decimal('credit', 18, 4)->default(0);
                $table->decimal('debit', 18, 4)->default(0);
                if ($withAdminBonus) {
                    $table->decimal('admin_bonus', 18, 4)->default(0);
                }
                $table->decimal('balance', 18, 4)->default(0);
                $table->string('transaction_type')->nullable();
                $table->string('reference')->nullable();
                $table->char(MarketBalanceKind::MARKET_COLUMN, 2)->nullable();
                $table->timestamps();
            });

            foreach ([self::KUWAITI => 'KW', self::SAUDI => 'SA', self::NO_MARKET => null] as $id => $market) {
                DB::table($ledger)->insert([
                    'id' => $id,
                    'user_id' => self::CUSTOMER,
                    'transaction_id' => sprintf('aaaaaaaa-0000-4000-8000-%012d', $id),
                    'credit' => 10,
                    'balance' => 10,
                    'transaction_type' => 'add_fund_by_admin',
                    MarketBalanceKind::MARKET_COLUMN => $market,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /** @return list<int> */
    private function idsOfTheReport(string $url): array
    {
        $page = $this->get($url);
        $page->assertOk();

        return collect($page->viewData('transactions')->items())->pluck('id')->map(static fn (mixed $id): int => (int) $id)->sort()->values()->all();
    }

    private function signInNarrowedTo(int $adminId, array $countries): void
    {
        DB::table('admin_country_scopes')->where('admin_id', $adminId)->delete();
        $this->giveCountries($adminId, $countries);
        $this->signInAsStaff($adminId);
    }

    public function test_the_report_of_wallet_bonuses_follows_the_same_rule(): void
    {
        Schema::table('wallet_transactions', static function (Blueprint $table): void {
            $table->string('payment_method')->nullable();
            $table->string('currency_code')->nullable();
        });
        DB::table('wallet_transactions')->update(['admin_bonus' => 2]);
        Schema::dropIfExists('users');
        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->timestamps();
        });
        $this->renderNoViews();
        $idsOfTheBonuses = fn (): array => collect($this->get('/admin/transaction/wallet-bonus')->assertOk()->viewData('bonuses')->items())->pluck('id')->sort()->values()->all();

        $this->signInNarrowedTo(self::NARROWED_STAFF, ['KW']);
        $this->assertSame([self::KUWAITI], $idsOfTheBonuses());

        $this->signInNarrowedTo(self::FINANCE_STAFF, ['KW']);
        $this->assertSame([self::KUWAITI, self::SAUDI, self::NO_MARKET], $idsOfTheBonuses());
    }

    public function test_the_wallet_report_shows_an_employee_of_one_market_every_market_once_their_role_holds_the_key(): void
    {
        $this->renderNoViews();
        $this->answerNoCustomers();
        $this->buildStaffCustomersTable();

        $this->signInNarrowedTo(self::NARROWED_STAFF, ['KW']);
        $this->assertSame([self::KUWAITI], $this->idsOfTheReport('/admin/customer/wallet/report'), 'an employee without the key read a market that is not theirs');

        $this->signInNarrowedTo(self::FINANCE_STAFF, ['KW']);
        $this->assertSame(
            [self::KUWAITI, self::SAUDI, self::NO_MARKET],
            $this->idsOfTheReport('/admin/customer/wallet/report'),
            'the finance role holds the named permission and the wallet report still hid another market\'s movements',
        );
    }

    public function test_the_loyalty_report_shows_an_employee_of_one_market_every_market_once_their_role_holds_the_key(): void
    {
        $this->renderNoViews();
        $this->answerNoCustomers();
        $this->buildStaffCustomersTable();

        $this->signInNarrowedTo(self::NARROWED_STAFF, ['KW']);
        $this->assertSame([self::KUWAITI], $this->idsOfTheReport('/admin/customer/loyalty/report'));

        $this->signInNarrowedTo(self::FINANCE_STAFF, ['KW']);
        $this->assertSame([self::KUWAITI, self::SAUDI, self::NO_MARKET], $this->idsOfTheReport('/admin/customer/loyalty/report'));
    }

    /**
     * The key opens the MOVEMENTS of every country, and a balance is not a movement: it is on the customer's page, which stays closed to this
     * employee, so the same report does not tell them who is below zero and does not read the customers to find out.
     */
    public function test_the_key_does_not_open_the_balances_that_are_below_zero(): void
    {
        $this->renderNoViews();
        $this->answerNoCustomers();
        $this->buildStaffCustomersTable();
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => -20]);
        $this->signInNarrowedTo(self::FINANCE_STAFF, ['KW']);

        $statements = $this->statementsOf(function (): void {
            $this->assertNull($this->get('/admin/customer/loyalty/report')->assertOk()->viewData('customersBelowZero'));
        });

        $this->assertSame([], preg_grep('/[`"]loyalty_point[`"]/', $statements));
    }

    /** A role an operator switches off loses the screen before it can lose the permission: the panel's own module check turns the request away. */
    public function test_a_switched_off_finance_role_does_not_reach_the_report_at_all(): void
    {
        $this->renderNoViews();
        $this->answerNoCustomers();

        DB::table('admin_roles')->where('id', 52)->update(['status' => 0]);
        $this->signInNarrowedTo(self::FINANCE_STAFF, ['KW']);

        $this->get('/admin/customer/wallet/report')->assertRedirect();
    }

    public function test_in_the_request_that_un_narrows_the_ledger_the_orders_of_the_same_employee_stay_narrowed(): void
    {
        $this->renderNoViews();
        $this->answerNoCustomers();
        $this->buildStaffCustomersTable();
        $this->signInNarrowedTo(self::FINANCE_STAFF, ['KW']);
        $this->get('/admin/customer/wallet/report')->assertOk();

        $scope = app(StaffCountryScope::class);
        request()->attributes->set('staff_country_scope', ['KW']);
        request()->attributes->set('staff_country_scope_subjects', [
            StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS,
            StaffCountryScope::SUBJECT_ORDERS,
        ]);

        $this->assertNull($scope->narrowedCountries(StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS), 'the key did not lift the transactions it exists for');
        $this->assertSame(['KW'], $scope->narrowedCountries(StaffCountryScope::SUBJECT_ORDERS), 'reading every market\'s money widened every market\'s orders');
    }
}
