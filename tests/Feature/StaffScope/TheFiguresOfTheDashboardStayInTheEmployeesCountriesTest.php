<?php

namespace Tests\Feature\StaffScope;

use App\Services\Dashboard\DashboardPeriod;
use App\Services\Dashboard\SalesGoals;
use App\Services\Reports\ReportWindow;
use App\Services\Staff\StaffPermissionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\CountsQueries;
use Tests\TestCase;

/**
 * The figures the dashboard fetches after it has opened: an employee of Kuwait counts the Kuwaiti orders, products and earnings only, and a goal is set by those who hold the
 * settings of the platform and see all of it. Employee 9 holds the people, report and order screens and the dashboard; 1 is the owner.
 */
class TheFiguresOfTheDashboardStayInTheEmployeesCountriesTest extends TestCase
{
    use BuildsStaffReportWorld;
    use CountsQueries;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->buildStaffReportTables();
        Schema::table('sellers', static fn (Blueprint $table) => $table->integer('stock_limit')->default(0));
        $this->insertStaffProduct(id: 1, country: 'SA', extra: ['product_type' => 'physical', 'current_stock' => 90]);
        $this->insertStaffProduct(id: 2, country: 'KW', extra: ['product_type' => 'physical', 'current_stock' => 0]);
        $this->insertStaffOrder(id: 101, products: [1], extra: ['payment_status' => 'paid', 'order_status' => 'delivered', 'order_amount' => 300]);
        $this->insertStaffOrder(id: 102, products: [2], extra: ['payment_status' => 'paid', 'order_status' => 'delivered', 'order_amount' => 40]);
        $this->insertStaffOrder(id: 103, products: [2], extra: ['order_status' => 'pending']);
        DB::table('order_details')->whereIn('order_id', [101, 102])->update(['delivery_status' => 'delivered', 'qty' => 3]);
        $this->insertStaffOrderTransaction(id: 1, orderId: 101);
        $this->insertStaffOrderTransaction(id: 2, orderId: 102, extra: ['seller_amount' => 36]);
    }

    public function test_an_employee_of_one_country_counts_its_orders_and_nobody_elses(): void
    {
        $this->signInForKuwait();

        $answer = $this->getJson('/admin/dashboard/sales')->assertOk()->json();

        $this->assertSame([2, 1], [$answer['orders']['value'], $answer['orders']['paid']]);
        $this->assertEquals([40], array_column($answer['sales'], 'value'));
        $this->assertEquals([36], array_map(static fn (array $block): float => array_sum(array_filter($block['in_house'])), $answer['shares']));
        $this->assertSame(['pending' => 1, 'delivered' => 1], array_filter(array_column($answer['stages'], 'orders', 'key')));
        $this->assertSame(2, array_sum(array_map(array_sum(...), $answer['hours']['orders'])));
        $this->assertSame(2, array_sum(array_column($answer['sources'], 'orders')));
    }

    public function test_the_owner_counts_every_country(): void
    {
        $answer = $this->signInAsStaff(adminId: 1)->getJson('/admin/dashboard/sales?period=today')->assertOk()->json();

        $this->assertSame(3, $answer['orders']['value']);
        $this->assertEquals([340], array_column($answer['sales'], 'value'));
    }

    public function test_the_goods_are_those_of_the_country_and_the_stock_is_for_those_who_hold_the_catalogue(): void
    {
        $this->signInForKuwait();
        $kuwait = $this->getJson('/admin/dashboard/goods')->assertOk()->json();

        $this->assertSame([['Product 2 of KW', 3]], array_map(static fn (array $product): array => [$product['name'], $product['units']], $kuwait['products']));
        $this->assertSame([3, null], [$kuwait['units'], $kuwait['stock']]);

        $owner = $this->signInAsStaff(adminId: 1)->getJson('/admin/dashboard/goods')->assertOk()->json();

        $this->assertSame(['plenty' => 1, 'low' => 0, 'sold_out' => 1], $owner['stock']);
    }

    /** The sums of what was sold best are kept a few minutes, apart for readers who see other countries; what the shop shows of a product is read each time. */
    public function test_the_best_sold_goods_are_kept_apart_for_readers_who_see_other_countries(): void
    {
        $goods = fn (): array => $this->getJson('/admin/dashboard/goods')->assertOk()->json();
        $names = static fn (array $answer): array => array_column($answer['products'], 'name');
        $this->signInAsStaff(adminId: 1);
        $everywhere = [];
        $first = $this->queriesOf(function () use ($goods, &$everywhere): void {
            $everywhere = $goods();
        });

        $this->assertLessThan($first, $this->queriesOf($goods));
        $this->assertCount(2, $names($everywhere));

        $this->signInForKuwait();
        $this->assertSame(['Product 2 of KW'], $names($goods()));
        $this->assertSame(['Product 2 of KW'], $names($goods()), 'and again from what is kept');

        DB::table('products')->where('id', 2)->update(['name' => 'Renamed']);
        $this->assertSame(['Renamed'], $names($goods()));

        $this->signInAsStaff(adminId: 1);
        $this->assertCount(2, $names($goods()));
    }

    public function test_a_kind_of_product_is_shown_with_its_picture_and_what_is_left_over_has_none(): void
    {
        Storage::fake('public')->put('category/vitamins.png', 'a picture');
        Schema::table('categories', static function (Blueprint $table): void {
            $table->string('icon')->nullable();
            $table->string('icon_storage_type')->nullable();
        });
        DB::table('categories')->insert(array_map(static fn (int $id): array => ['id' => $id, 'name' => 'Kind ' . $id, 'icon' => $id === 1 ? 'vitamins.png' : null], range(1, 6)));

        foreach (range(1, 6) as $category) {
            $this->insertStaffProduct(id: 10 + $category, country: 'SA', extra: ['category_id' => $category]);
            $this->insertStaffOrder(id: 110 + $category, products: [10 + $category]);
            DB::table('order_details')->where('order_id', 110 + $category)->update(['delivery_status' => 'delivered', 'qty' => 20 - $category]);
        }

        $goods = $this->signInAsStaff(adminId: 1)->getJson('/admin/dashboard/goods')->assertOk()->json();

        $this->assertSame([1, 2, 3, 4, 5, null], array_column($goods['categories'], 'id'));
        $this->assertStringEndsWith('category/vitamins.png', $goods['categories'][0]['image']);
        $this->assertSame([null], array_unique(array_column(array_slice($goods['categories'], 1), 'image')));
        $this->assertSame([11, 12], array_slice(array_column($goods['products'], 'id'), 0, 2));
    }

    public function test_what_was_earned_is_kept_apart_for_readers_who_see_other_countries(): void
    {
        $earned = fn (): array => array_column($this->getJson('/admin/dashboard/earnings?period=' . ReportWindow::THIS_YEAR)->assertOk()->json('earnings'), 'value');
        $this->signInAsStaff(adminId: 1);
        $everywhere = $earned();
        $this->signInForKuwait();

        $this->assertNotEquals([0], $everywhere);
        $this->assertNotEquals($everywhere, $earned());
    }

    /** Two employees of one country may still read different money: a role can hold the transactions of every country. */
    public function test_what_was_earned_is_kept_apart_for_a_role_that_reads_the_money_of_every_country(): void
    {
        $colleague = (array) DB::table('admins')->where('id', 9)->first();
        $role = (array) DB::table('admin_roles')->where('id', $colleague['admin_role_id'])->first();
        $everyCountry = json_encode([...json_decode($role['module_access'], true), StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY]);
        DB::table('admin_roles')->insert(['id' => 991, 'module_access' => $everyCountry] + $role);
        DB::table('admins')->insert(['id' => 99, 'email' => 'the-books@example.test', 'admin_role_id' => 991] + $colleague);
        $earned = fn (): array => array_column($this->getJson('/admin/dashboard/earnings?period=' . ReportWindow::THIS_YEAR)->assertOk()->json('earnings'), 'value');

        $this->signInForKuwait();
        $ofKuwait = $earned();
        Cache::flush();
        $this->giveCountries(adminId: 99, countries: ['KW']);
        $this->signInAsStaff(adminId: 99);
        $ofEveryCountry = $earned();
        $this->signInForKuwait();

        $this->assertNotEquals($ofKuwait, $ofEveryCountry);
        $this->assertEquals($ofKuwait, $earned());
    }

    public function test_a_goal_is_set_by_those_who_hold_the_settings_and_see_the_whole_platform(): void
    {
        $this->signInForKuwait();
        $this->post('/admin/dashboard/goal', ['storefront' => 'KW', 'goal' => 500]);
        $this->assertSame([], app(SalesGoals::class)->all());

        $this->signInAsStaff(adminId: 1);
        $this->postJson('/admin/dashboard/goal', ['storefront' => 'XX', 'goal' => 500])->assertStatus(422);
        $this->postJson('/admin/dashboard/goal', ['storefront' => 'SA', 'goal' => -1])->assertStatus(422);
        $this->postJson('/admin/dashboard/goal', ['storefront' => 'SA', 'goal' => 500])->assertOk()->assertJsonPath('goals.0.goal', 500);
    }

    public function test_every_period_the_dashboard_offers_is_answered(): void
    {
        $this->insertStaffOrder(id: 104, products: [1], extra: ['payment_status' => 'paid', 'order_amount' => 60, 'created_at' => now()->subYears(5)]);
        $this->signInAsStaff(adminId: 1);

        foreach (DashboardPeriod::TYPES as $type) {
            $question = 'period=' . $type . ($type === ReportWindow::CUSTOM ? '&from=' . now()->toDateString() . '&to=' . now()->toDateString() : '');
            $this->assertSame($type, $this->getJson('/admin/dashboard/sales?' . $question)->assertOk()->json('period.type'));
            $this->assertSame($type, $this->getJson('/admin/dashboard/goods?' . $question)->assertOk()->json('period.type'));
        }

        $everything = $this->getJson('/admin/dashboard/sales?period=' . DashboardPeriod::EVERYTHING)->json();

        $this->assertSame([4, null, null, 6], [$everything['orders']['value'], $everything['orders']['before'], $everything['period']['before'], count($everything['period']['labels'])]);
        $this->assertEquals([400], array_column($everything['sales'], 'value'));
    }

    public function test_a_platform_that_has_sold_nothing_yet_is_shown_everything_there_is(): void
    {
        DB::table('orders')->delete();

        $everything = $this->signInAsStaff(adminId: 1)->getJson('/admin/dashboard/sales?period=' . DashboardPeriod::EVERYTHING)->assertOk()->json();

        $this->assertSame([0, 1], [$everything['orders']['value'], count($everything['period']['labels'])]);
    }

    public function test_a_period_the_dashboard_does_not_offer_and_a_day_that_is_no_day_are_refused(): void
    {
        $this->signInAsStaff(adminId: 1);

        foreach (['period=yesterday', 'period=custom_date', 'period=custom_date&from=2026-13-40&to=2026-01-01', 'storefront=XX'] as $question) {
            $this->getJson('/admin/dashboard/sales?' . $question)->assertStatus(422);
        }
    }

    public function test_an_employee_without_the_dashboard_is_sent_away(): void
    {
        $this->signInAsStaff(adminId: 8);

        foreach (['sales', 'goods', 'earnings'] as $figures) {
            $this->get('/admin/dashboard/' . $figures)->assertRedirect();
        }
    }

    private function signInForKuwait(): void
    {
        $this->switchStaffScopesOn();
        if (DB::table('admin_country_scopes')->where('admin_id', 9)->doesntExist()) {
            $this->giveCountries(adminId: 9, countries: ['KW']);
        }
        $this->signInAsStaff(adminId: 9);
    }
}
