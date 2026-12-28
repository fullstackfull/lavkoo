<?php

namespace Tests\Feature\StaffScope;

use App\Exports\CustomerTransactionsExport;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Staff\PickerChoices;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\RendersNoViews;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;
use Tests\TestCase;

/**
 * The customers of the platform belong to no country, so the list of them needs the role of every country of an employee (GCC-14, g:254). Two
 * other kinds of screen name them: the pickers that search them by name and telephone, which are that list by another address, and the filter
 * beside a list of a market. The first are closed as the list is; the second names the customers of the rows it filters.
 *
 * The routes, the middleware, the controllers and the repositories are the real ones; the pages render to nothing and the test reads what
 * they were handed.
 *
 * Employee 20 holds the orders, the reports, the people and the catalog as their own role; in Kuwait the same, and in Saudi Arabia the
 * catalog alone. Customer 77 bought, reviewed and was credited in Saudi Arabia, 78 in Kuwait, 79 and 80 nowhere: 80 is also the number
 * the guest of a Kuwaiti order carries.
 */
class AFilterNamesTheCustomersOfTheRolesThatOpenItTest extends TestCase
{
    use BuildsLedgerTables;
    use BuildsStaffReportWorld;
    use RendersNoViews;
    use RestoresLanguageFiles;
    use TeachesSqliteTheStringFunctionsOfMysql;

    private const EMPLOYEE = 20;

    private const EVERY_LIST = 31;

    private const CATALOG = 32;

    private const SAUDI = 77;

    private const KUWAITI = 78;

    private const EVERY_CUSTOMER = [1, self::SAUDI, self::KUWAITI, 79, 80];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Event::fake();
        $this->renderNoViews();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildStaffReportTables();
        $this->primeTaxSystemCache();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->teachSqliteTheStringFunctionsOfMysql();
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('loyalty_point_transactions');
        $this->createWalletAndLoyaltyLedgers();
        // The list of the reviews says how many of them still wait for an answer, so it reads the answers.
        Schema::dropIfExists('review_replies');
        Schema::create('review_replies', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('review_id');
            $table->text('reply_text')->nullable();
            $table->timestamps();
        });
        $this->ledgerMigration()->up();
        DB::table('business_settings')->updateOrInsert(['type' => 'wallet_status'], ['value' => 1]);

        DB::table('shops')->insert(['id' => 1, 'seller_id' => 0, 'author_type' => 'admin', 'name' => 'In-house']);
        DB::table('sellers')->insert(['id' => 1, 'status' => 'approved']);
        foreach ([self::SAUDI => 'Saudi', self::KUWAITI => 'Kuwaiti', 79 => 'Idle', 80 => 'Namesake'] as $id => $name) {
            DB::table('users')->insert(['id' => $id, 'f_name' => $name, 'l_name' => 'Customer', 'phone' => "50000{$id}", 'email' => "c{$id}@example.test"]);
        }
        $this->give(customer: self::SAUDI, country: 'SA', product: 1, order: 101);
        $this->give(customer: self::KUWAITI, country: 'KW', product: 2, order: 102);
        $this->insertStaffOrder(id: 103, products: [2], extra: ['customer_id' => 80, 'is_guest' => 1]);
        $this->insertStaffOrderTransaction(id: 1103, orderId: 103, extra: ['customer_id' => 80]);

        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: ['orders', 'reports', 'people', 'catalog']);
        $this->insertStaffRole(id: self::EVERY_LIST, modules: ['orders', 'reports', 'people', 'catalog']);
        $this->insertStaffRole(id: self::CATALOG, modules: ['catalog']);
        $this->switchCountryRolesOn();
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: self::EVERY_LIST);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: self::CATALOG);
        $this->signInAsStaff(adminId: self::EMPLOYEE);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('loyalty_point_transactions');

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function pickersOfThePeople(): array
    {
        return [
            'with a line for all of them' => ['/admin/customer/customer-list-search'],
            'without it' => ['/admin/customer/customer-list-without-all-customer'],
            'of the reviews' => ['/admin/reviews/customer-list-search'],
        ];
    }

    #[DataProvider('pickersOfThePeople')]
    public function test_a_search_of_the_customers_opens_where_their_list_does(string $picker): void
    {
        foreach (['/admin/customer/list', "{$picker}?searchValue=Saudi"] as $screen) {
            $this->get($screen)->assertRedirect(route('admin.dashboard.index'));
        }

        DB::table('admin_roles')->where('id', self::CATALOG)->update(['module_access' => json_encode(['catalog', 'people'])]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        $this->get('/admin/customer/list')->assertOk();
        $this->assertSame([self::SAUDI], $this->named($this->get("{$picker}?searchValue=Saudi")->assertOk()->json()));
    }

    /** @return array<string, array{0: string}> */
    public static function listsOfAMarket(): array
    {
        return [
            'the orders' => ['/admin/orders/list/all'],
            'the transactions of the orders' => ['/admin/transaction/order-transaction-list'],
            'the reviews' => ['/admin/reviews/list'],
            'the wallet' => ['/admin/customer/wallet/report'],
            'the points' => ['/admin/customer/loyalty/report'],
        ];
    }

    #[DataProvider('listsOfAMarket')]
    public function test_the_filter_of_a_list_names_the_customers_of_the_countries_whose_role_opens_it(string $list): void
    {
        $this->assertSame([self::KUWAITI], $this->namedByTheFilterOf(list: $list));

        DB::table('admin_roles')->where('id', self::CATALOG)->update(['module_access' => json_encode(['orders', 'reports', 'people'])]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);
        $this->assertSame(self::EVERY_CUSTOMER, $this->namedByTheFilterOf(list: $list), 'no role takes the list away: the filter is today\'s');

        DB::table('admin_roles')->where('id', self::CATALOG)->update(['module_access' => json_encode(['catalog'])]);
        config(['gcc.staff.country_roles' => false]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);
        $this->assertSame(self::EVERY_CUSTOMER, $this->namedByTheFilterOf(list: $list), 'and so it is while no role is asked');
    }

    /** A page carries the first thirty and the one that is chosen; the select asks the page itself for the rest, and the page answers with its own customers. */
    #[DataProvider('listsOfAMarket')]
    public function test_the_filter_of_a_list_asks_its_own_page_for_the_customers_it_does_not_carry(string $list): void
    {
        $this->assertSame([], $this->named($this->get("$list?choices=customers&choices_search=Saudi")->assertOk()->json('results')));
        $this->assertSame([self::KUWAITI], $this->named($this->get("$list?choices=customers&choices_search=Customer+kuwaiti")->assertOk()->json('results')));

        config(['gcc.staff.country_roles' => false]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);
        DB::table('users')->insert(array_map(static fn (int $id): array => ['id' => $id, 'f_name' => 'Late', 'l_name' => "Number$id", 'phone' => "60{$id}"], range(1000, 1050)));
        $offered = $this->namedByTheFilterOf(list: "$list?customer_id=1050");
        $this->assertCount(PickerChoices::SHOWN + 1, $offered);
        $this->assertContains(1050, $offered, 'the customer the list is filtered by is still named');
        $this->assertSame([1049], $this->named($this->get("$list?choices=customers&choices_search=601049")->assertOk()->json('results')));
    }

    public function test_the_search_beside_the_orders_finds_the_customers_of_those_orders_however_many_others_there_are(): void
    {
        $others = array_map(static fn (int $id): array => ['id' => $id, 'f_name' => 'Kuwaiti', 'l_name' => 'Stranger', 'phone' => "60{$id}"], range(10, 40));
        DB::table('users')->insert($others);

        $this->assertSame([], $this->named($this->get('/admin/orders/customers?searchValue=Saudi')->assertOk()->json()));
        $this->assertSame([self::KUWAITI], $this->named($this->get('/admin/orders/customers?searchValue=Kuwaiti')->assertOk()->json()));

        config(['gcc.staff.country_roles' => false]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);
        $this->assertSame([self::SAUDI], $this->named($this->get('/admin/orders/customers?searchValue=Saudi')->assertOk()->json()));
        $this->assertCount(DEFAULT_DATA_LIMIT, $this->named($this->get('/admin/orders/customers')->assertOk()->json()));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function exportsOfALedger(): array
    {
        return [
            'the wallet' => ['/admin/customer/wallet/export', 'Wallet-Transactions-Report.xlsx'],
            'the points' => ['/admin/customer/loyalty/export', 'Loyalty-Transactions-Report.xlsx'],
        ];
    }

    #[DataProvider('exportsOfALedger')]
    public function test_the_export_of_a_ledger_names_the_customer_it_was_filtered_to_only_when_they_are_in_it(string $export, string $file): void
    {
        foreach ([self::SAUDI => null, self::KUWAITI => 'Kuwaiti'] as $customer => $name) {
            Excel::fake();
            $this->get("{$export}?customer_id={$customer}")->assertOk();
            Excel::assertDownloaded($file, static function (CustomerTransactionsExport $written) use ($name): bool {
                self::assertSame($name, data_get($written->view()->getData(), 'data.customer.f_name'));

                return true;
            });
        }
    }

    private function give(int $customer, string $country, int $product, int $order): void
    {
        $this->insertStaffProduct(id: $product, country: $country);
        $this->insertStaffOrder(id: $order, products: [$product], extra: ['customer_id' => $customer]);
        $this->insertStaffOrderTransaction(id: 1000 + $order, orderId: $order, extra: ['customer_id' => $customer]);
        DB::table('reviews')->insert(['product_id' => $product, 'order_id' => $order, 'customer_id' => $customer, 'status' => 1, 'created_at' => now()]);
        foreach (['wallet_transactions', 'loyalty_point_transactions'] as $ledger) {
            DB::table($ledger)->insert([
                'user_id' => $customer, 'transaction_id' => sprintf('aaaaaaaa-0000-4000-8000-%012d', $order), 'credit' => 10, 'balance' => 10,
                'transaction_type' => 'add_fund_by_admin', 'storefront_country' => $country, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return list<int> */
    private function namedByTheFilterOf(string $list): array
    {
        return $this->named($this->get($list)->assertOk()->viewData('customers'));
    }

    /** @return list<int> the ids of the customers, without the line that stands for all of them */
    private function named(iterable $customers): array
    {
        return collect($customers)->pluck('id')->reject('all')->map(static fn (mixed $id): int => (int) $id)->sort()->values()->all();
    }
}
