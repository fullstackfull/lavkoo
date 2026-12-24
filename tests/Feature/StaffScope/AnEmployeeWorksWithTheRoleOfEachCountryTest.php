<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\RendersNoViews;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * "The same employee holds module permissions per country (role A in KW, role B in SA) and each request uses the one of the data it
 * touches" (GCC-14, g:254).
 *
 * The countries and their roles are given by the real console commands, on the table the shipped migrations make. The requests go through
 * the real route table, the real sign-in check, the real `module:` middleware and the real staff scope behind it, and the real controllers
 * and repositories; the pages render to nothing, and the test reads what the controllers handed them and what is left in the database.
 *
 * Employee 20 holds the orders, the reports, the people and the catalog as their own role. Roles a country can name: 4 the orders, 21 the
 * reports. Products: 1 SA, 2 KW, 3 KW, 4 AE. Orders: 101 SA, 102 KW, 103 KW, 104 one line of SA and one of KW, 109 AE.
 */
class AnEmployeeWorksWithTheRoleOfEachCountryTest extends TestCase
{
    use BuildsStaffReportWorld;
    use RendersNoViews;
    use RestoresLanguageFiles;

    private const EMPLOYEE = 20;

    private const ORDERS = 4;

    private const REPORTS = 21;

    private const WHO_AND_WHY = ['--granted-by' => 1, '--reason' => 'They work for that market'];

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
        $this->answerNoCustomers();
        $this->teachSqliteTheDateFunctionsOfMysql();

        DB::table('shops')->insert(['id' => 1, 'seller_id' => 0, 'author_type' => 'admin', 'name' => 'In-house']);
        DB::table('sellers')->insert(['id' => 1, 'status' => 'approved']);
        foreach ([1 => 'SA', 2 => 'KW', 3 => 'KW', 4 => 'AE'] as $product => $country) {
            $this->insertStaffProduct(id: $product, country: $country);
        }
        foreach ([101 => [1], 102 => [2], 103 => [2, 3], 104 => [1, 2], 109 => [4]] as $order => $products) {
            $this->insertStaffOrder(id: $order, products: $products);
            $this->insertStaffOrderTransaction(id: 1000 + $order, orderId: $order);
        }

        $this->insertStaffEmployee(id: self::EMPLOYEE, modules: ['orders', 'reports', 'people', 'catalog']);
        $this->insertStaffRole(id: self::REPORTS, modules: ['reports']);
        $this->switchCountryRolesOn();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the criterion, whole -----------------------------------------------------------------------------------------------------------

    public function test_one_employee_works_on_the_orders_of_kuwait_and_reads_the_reports_of_saudi_arabia(): void
    {
        $this->giveOrdersInKuwaitAndReportsInSaudiArabia();

        $this->postJson('/admin/orders/payment-status', ['id' => 102, 'payment_status' => 'paid'])->assertOk()->assertJson(['status' => 1]);
        $this->assertSame('paid', $this->order(102)->payment_status, 'a Kuwaiti order is changed with the role of Kuwait');

        $this->postJson('/admin/orders/payment-status', ['id' => 101, 'payment_status' => 'paid'])->assertNotFound();
        $this->postJson('/admin/orders/status', ['id' => 101, 'order_status' => 'canceled'])->assertNotFound();
        $this->get('/admin/orders/details/101')->assertNotFound();
        $this->assertSame(['unpaid', 'pending'], [$this->order(101)->payment_status, $this->order(101)->order_status], 'the role of Saudi Arabia holds no orders');

        $this->assertSame(1, $this->get('/admin/report/order')->assertOk()->viewData('order_count')['total_order'], 'the report is the Saudi one: order 101');
        $this->assertSame([101], $this->ordersOfTheTransactionReport());
        $this->printed('/admin/transaction/pdf-order-wise-transaction?order_id=101')->assertOk();

        $this->printed('/admin/transaction/pdf-order-wise-transaction?order_id=102')->assertNotFound();
        $this->printed('/admin/transaction/pdf-order-wise-expense-transaction?id=102')->assertNotFound();

        $this->assertSame([102, 103], $this->ordersListed(), 'only Kuwaiti orders in the order list, and not 104, one line of which is Saudi');
        $this->assertSame(2, $this->get('/admin/orders/list/all')->viewData('allOrdersInfo')['pending_order'], 'and in what it counts');
    }

    /** A row names a country, so its role decides in every shop that stands there: the own role is never left alone in the second one. */
    public function test_the_role_of_a_country_decides_in_its_second_shop_too(): void
    {
        config(['gcc.storefronts.countries.XB' => ['path' => 'kw-outlet', 'currency' => 'KWD', 'active' => true, 'country' => 'KW']]);
        $this->insertStaffProduct(id: 5, country: 'XB');
        $this->insertStaffOrder(id: 110, products: [5]);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: self::REPORTS);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'AE', roleId: self::ORDERS);
        $this->signInAsStaff(self::EMPLOYEE);

        $this->postJson('/admin/orders/payment-status', ['id' => 110, 'payment_status' => 'paid'])->assertNotFound();
        $this->assertSame('unpaid', $this->order(110)->payment_status);

        DB::table(StaffCountryScope::TABLE)->where(['admin_id' => self::EMPLOYEE, 'country' => 'KW'])->update([StaffCountryScope::ROLE => self::ORDERS]);
        $this->postJson('/admin/orders/payment-status', ['id' => 110, 'payment_status' => 'paid'])->assertOk();
        $this->assertSame('paid', $this->order(110)->payment_status, 'and it opens the second shop as it opens the first');
    }

    // ---- with no role on a row, or the setting off, everything is today's -----------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function waysToAskNoRole(): array
    {
        return [
            'the rows name no role' => ['no role'],
            'the setting is off' => ['setting off'],
            'the setting has a value nobody knows' => ['setting unreadable'],
            'the migration has not run yet' => ['no column'],
        ];
    }

    #[DataProvider('waysToAskNoRole')]
    public function test_where_no_role_is_asked_every_country_of_the_employee_follows_their_own_role(string $why): void
    {
        $this->giveOrdersInKuwaitAndReportsInSaudiArabia();
        $this->assertSame([102, 103], $this->ordersListed(), 'the control: the roles are asked');

        match ($why) {
            'no role' => $this->assertSame(0, Artisan::call('gcc:staff-country:role', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW,SA', '--none' => true] + self::WHO_AND_WHY)),
            'setting off' => config(['gcc.staff.country_roles' => false]),
            'setting unreadable' => config(['gcc.staff.country_roles' => 'perhaps']),
            'no column' => $this->takeTheColumnOfTheRoleBack(),
        };
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        $this->assertSame([101, 102, 103, 104], $this->ordersListed());
        $this->get('/admin/orders/details/101')->assertOk();
        $this->postJson('/admin/orders/payment-status', ['id' => 101, 'payment_status' => 'paid'])->assertOk();
        $this->assertSame('paid', $this->order(101)->payment_status);
        $this->assertSame(4, $this->get('/admin/report/order')->assertOk()->viewData('order_count')['total_order']);
        $this->assertSame([101, 102, 103, 104], $this->ordersOfTheTransactionReport());
        $this->printed('/admin/transaction/pdf-order-wise-transaction?order_id=102')->assertOk();
        $this->get('/admin/customer/list')->assertOk();

        $this->get('/admin/orders/details/109')->assertNotFound();
        $this->assertNotContains(109, $this->ordersListed(), 'and the countries themselves narrow as they always did: the Emirates are not theirs');
    }

    // ---- a screen of no country, and a country that is no longer in force -----------------------------------------------------------------

    public function test_a_screen_of_no_country_opens_only_when_the_role_of_every_country_holds_it(): void
    {
        $this->insertStaffRole(id: 22, modules: ['orders', 'people']);
        $this->insertStaffRole(id: 23, modules: ['reports', 'people']);
        $this->assign(countries: 'KW', role: 22);
        $this->assign(countries: 'SA', role: self::REPORTS);

        $this->get('/admin/customer/list')->assertRedirect(route('admin.dashboard.index'));

        $this->changeRole(countries: 'SA', role: 23);
        $this->get('/admin/customer/list')->assertOk();
    }

    public function test_an_employee_whose_countries_have_all_ended_is_decided_by_their_own_role_and_reaches_no_market(): void
    {
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: self::ORDERS, expiresAt: now()->subHour());
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: self::REPORTS, expiresAt: now()->subHour());
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        $this->get('/admin/customer/list')->assertOk();

        $this->assertSame([], $this->ordersListed());
        $this->assertSame(0, $this->get('/admin/report/order')->assertOk()->viewData('order_count')['total_order']);
        foreach ([101, 102] as $order) {
            $this->get("/admin/orders/details/{$order}")->assertNotFound();
            $this->postJson('/admin/orders/payment-status', ['id' => $order, 'payment_status' => 'paid'])->assertNotFound();
            $this->printed("/admin/transaction/pdf-order-wise-transaction?order_id={$order}")->assertNotFound();
            $this->assertSame('unpaid', $this->order($order)->payment_status);
        }
    }

    public function test_the_role_of_a_country_that_has_ended_is_asked_no_more_and_gives_its_country_back_to_nobody(): void
    {
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'KW', roleId: self::ORDERS);
        $this->giveCountryWithRole(adminId: self::EMPLOYEE, country: 'SA', roleId: self::REPORTS, expiresAt: now()->subHour());
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        $this->assertSame([102, 103], $this->ordersListed());
        $this->get('/admin/report/order')->assertRedirect(route('admin.dashboard.index'));
        $this->printed('/admin/transaction/pdf-order-wise-transaction?order_id=101')->assertRedirect(route('admin.dashboard.index'));
    }

    // ---- a role on a country already held ---------------------------------------------------------------------------------------------------

    public function test_the_role_of_a_country_already_held_is_set_changed_and_emptied_and_the_next_request_follows_it(): void
    {
        $this->assign(countries: 'KW,SA');
        $this->assertSame([101, 102, 103, 104], $this->ordersListed(), 'no role yet: their own');

        $this->changeRole(countries: 'SA', role: self::REPORTS);
        $this->assertSame([102, 103], $this->ordersListed());

        $this->changeRole(countries: 'SA', role: self::ORDERS);
        $this->assertSame([101, 102, 103, 104], $this->ordersListed());
        $this->assertSame([102, 103], $this->ordersOfTheTransactionReport(), 'Kuwait names no role, so the own one reads its reports still');

        $this->assertSame(0, Artisan::call('gcc:staff-country:role', ['admin_id' => self::EMPLOYEE, 'countries' => 'SA', '--none' => true] + self::WHO_AND_WHY));
        $this->signInAsStaff(adminId: self::EMPLOYEE);
        $this->assertSame([101, 102, 103, 104], $this->ordersOfTheTransactionReport());
    }

    /** @return array<string, array{0: int, 1: string}> a role a country may not name, and what the operator is told */
    public static function rolesACountryMayNotName(): array
    {
        return [
            'one that holds what their own does not' => [7, 'holds dashboard'],
            'the master role' => [1, 'master role'],
            'one that does not exist' => [999, 'no role 999'],
            'one that is switched off' => [24, 'switched off'],
        ];
    }

    #[DataProvider('rolesACountryMayNotName')]
    public function test_such_a_role_is_refused_for_a_new_country_and_for_one_already_held_and_nothing_is_written(int $roleId, string $told): void
    {
        $this->insertStaffRole(id: 24, modules: ['orders'], status: 0);
        $this->assign(countries: 'KW');

        $this->assertSame(1, Artisan::call('gcc:staff-country:assign', ['admin_id' => self::EMPLOYEE, 'countries' => 'SA', '--role' => (string) $roleId] + self::WHO_AND_WHY));
        $this->assertStringContainsString($told, Artisan::output());
        $this->assertSame(1, Artisan::call('gcc:staff-country:role', ['admin_id' => self::EMPLOYEE, 'countries' => 'KW', '--role' => (string) $roleId] + self::WHO_AND_WHY));
        $this->assertStringContainsString($told, Artisan::output());

        $this->assertSame(['KW' => null], DB::table(StaffCountryScope::TABLE)->where('admin_id', self::EMPLOYEE)->pluck(StaffCountryScope::ROLE, 'country')->all());
    }

    public function test_a_role_switched_off_later_allows_nothing_in_its_country_and_the_other_country_goes_on(): void
    {
        $this->giveOrdersInKuwaitAndReportsInSaudiArabia();

        DB::table('admin_roles')->where('id', self::ORDERS)->update(['status' => 0]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        $this->get('/admin/orders/list/all')->assertRedirect(route('admin.dashboard.index'));
        $this->postJson('/admin/orders/payment-status', ['id' => 102, 'payment_status' => 'paid'])->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame('unpaid', $this->order(102)->payment_status);
        $this->assertSame([101], $this->ordersOfTheTransactionReport());
    }

    /** The row only takes away: a role that comes to hold more than the employee's own, after it was named, hands none of it out. */
    public function test_a_role_that_is_widened_later_gives_the_employee_nothing_their_own_does_not_hold(): void
    {
        $this->giveOrdersInKuwaitAndReportsInSaudiArabia();

        DB::table('admin_roles')->where('id', self::ORDERS)->update(['module_access' => json_encode(['orders', 'pos', 'marketing', 'system_settings'])]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);

        $this->get('/admin/pos')->assertRedirect(route('admin.dashboard.index'));
        $this->get('/admin/coupon/add')->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame([102, 103], $this->ordersListed());
    }

    // ---- the record decides, not the screen ---------------------------------------------------------------------------------------------------

    public function test_a_change_is_judged_by_the_country_of_the_record_it_touches(): void
    {
        $this->insertStaffRole(id: 25, modules: ['catalog']);
        $this->assign(countries: 'KW', role: self::ORDERS);
        $this->assign(countries: 'SA', role: 25);

        $this->postJson('/admin/products/status-update', ['id' => 1, 'status' => 0])->assertOk();
        $this->postJson('/admin/products/status-update', ['id' => 2, 'status' => 0])->assertNotFound();
        $this->assertSame([0, 1], [$this->product(1)->status, $this->product(2)->status], 'the catalog is Saudi Arabia\'s');

        $this->postJson('/admin/orders/payment-status', ['id' => 102, 'payment_status' => 'paid'])->assertOk();
        $this->postJson('/admin/orders/payment-status', ['id' => 101, 'payment_status' => 'paid'])->assertNotFound();
        $this->assertSame(['unpaid', 'paid'], [$this->order(101)->payment_status, $this->order(102)->payment_status], 'and the orders are Kuwait\'s');

        $this->postJson('/admin/orders/bulk-status', ['ids' => [102, 101], 'order_status' => 'confirmed'])->assertNotFound();
        $this->assertSame('pending', $this->order(102)->order_status, 'a change of several is refused whole when one of them is not the role\'s');
    }

    /** An order of two countries belongs to neither role alone, exactly as it belongs to no employee who holds one of the two. */
    public function test_a_record_of_two_countries_needs_the_role_of_both(): void
    {
        $this->assign(countries: 'KW', role: self::ORDERS);
        $this->assign(countries: 'SA', role: self::REPORTS);
        $this->get('/admin/orders/details/104')->assertNotFound();

        $this->changeRole(countries: 'SA', role: self::ORDERS);
        $this->get('/admin/orders/details/104')->assertOk();
    }

    /**
     * The invoice opens for whoever holds the orders, the POS or the people: a country is kept when its role holds any one of the three, and it
     * has to be one the own role holds as well. Here the own role holds the orders and the people, and not the POS.
     */
    public function test_a_route_that_takes_any_one_of_several_modules_keeps_the_country_whose_role_holds_any_of_them(): void
    {
        $this->insertStaffRole(id: 26, modules: ['people']);
        $this->assign(countries: 'KW', role: 26);
        $this->assign(countries: 'SA', role: self::REPORTS);

        $this->printed('/admin/orders/generate-invoice/102')->assertOk();
        $this->printed('/admin/orders/generate-invoice/101')->assertNotFound();
        $this->get('/admin/orders/list/all')->assertRedirect(route('admin.dashboard.index'));

        DB::table('admin_roles')->where('id', 26)->update(['module_access' => json_encode(['pos'])]);
        $this->signInAsStaff(adminId: self::EMPLOYEE);
        $this->printed('/admin/orders/generate-invoice/102')->assertRedirect(route('admin.dashboard.index'));
    }

    // ---- what the requests answer -----------------------------------------------------------------------------------------------------------

    private function giveOrdersInKuwaitAndReportsInSaudiArabia(): void
    {
        $this->assign(countries: 'KW', role: self::ORDERS);
        $this->assign(countries: 'SA', role: self::REPORTS);
    }

    /** Gives countries as an operator does, and signs the employee in again: each request of a browser reads its employee anew. */
    private function assign(string $countries, ?int $role = null): void
    {
        $given = array_filter(['admin_id' => self::EMPLOYEE, 'countries' => $countries, '--role' => $role === null ? null : (string) $role])
            + self::WHO_AND_WHY;

        $this->assertSame(0, Artisan::call('gcc:staff-country:assign', $given), Artisan::output());
        $this->signInAsStaff(adminId: self::EMPLOYEE);
    }

    private function changeRole(string $countries, int $role): void
    {
        $this->assertSame(0, Artisan::call('gcc:staff-country:role', ['admin_id' => self::EMPLOYEE, 'countries' => $countries, '--role' => (string) $role] + self::WHO_AND_WHY), Artisan::output());
        $this->signInAsStaff(adminId: self::EMPLOYEE);
    }

    private function takeTheColumnOfTheRoleBack(): void
    {
        DB::table(StaffCountryScope::TABLE)->update([StaffCountryScope::ROLE => null]);
        (require database_path('migrations/2027_02_21_140700_let_a_staff_country_scope_name_a_role.php'))->down();
        $this->assertFalse(Schema::hasColumn(StaffCountryScope::TABLE, StaffCountryScope::ROLE));
        StaffCountryScope::forgetTheSchema();
    }

    private function order(int $id): object
    {
        return DB::table('orders')->where('id', $id)->first();
    }

    private function product(int $id): object
    {
        return DB::table('products')->where('id', $id)->first();
    }

    /** @return list<int> */
    private function ordersListed(): array
    {
        return $this->sorted(rows: $this->get('/admin/orders/list/all')->assertOk()->viewData('orders'), column: 'id');
    }

    /** @return list<int> */
    private function ordersOfTheTransactionReport(): array
    {
        return $this->sorted(rows: $this->get('/admin/transaction/order-transaction-list')->assertOk()->viewData('transactions'), column: 'order_id');
    }

    /** @return list<int> */
    private function sorted(mixed $rows, string $column): array
    {
        return collect($rows instanceof AbstractPaginator ? $rows->items() : $rows)->pluck($column)->map(static fn ($id): int => (int) $id)->sort()->values()->all();
    }

    /** A document the controller writes straight to the output; its bytes are kept out of the output of the test. */
    private function printed(string $uri): TestResponse
    {
        ob_start();

        try {
            return $this->get($uri);
        } finally {
            ob_end_clean();
        }
    }
}
