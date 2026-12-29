<?php

namespace Tests\Feature\StaffScope;

use App\Services\Customer\CustomersByTheirOrders;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\BuildsWhatACustomerSaidAndHolds;
use Tests\Support\RendersNoViews;
use Tests\TestCase;

/**
 * Where the customers stand by what they bought, and a customer read beside their list. Employee 9 holds the people, report and order screens, 7 the orders and the till,
 * 1 is the owner.
 */
class ACustomerIsReadBesideTheirListTest extends TestCase
{
    use BuildsStaffReportWorld;
    use BuildsWhatACustomerSaidAndHolds;
    use RendersNoViews;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->buildStaffReportTables();
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'KW');
        $this->buildWhatACustomerSaidAndHolds();
        DB::table('users')->delete();
        foreach ([1 => 'Never', 2 => 'Once', 3 => 'Again', 4 => 'Quiet'] as $id => $name) {
            $this->insertCustomer(id: $id, name: $name);
        }
        $this->insertCustomer(id: 5, name: 'Till', email: 'walking@customer.com');
        $this->insertStaffOrder(id: 101, products: [1], extra: ['customer_id' => 2, 'order_amount' => 40, 'created_at' => now()->subDays(3)]);
        $this->insertStaffOrder(id: 102, products: [1], extra: ['customer_id' => 3, 'order_amount' => 25, 'created_at' => now()->subDays(200)]);
        $this->insertStaffOrder(id: 103, products: [2], extra: ['customer_id' => 3, 'order_amount' => 75, 'created_at' => now()->subDays(5)]);
        $this->insertStaffOrder(id: 104, products: [1], extra: ['customer_id' => 4, 'order_amount' => 60, 'created_at' => now()->subDays(120)]);
        $this->insertStaffOrder(id: 105, products: [1], extra: ['customer_id' => 1, 'is_guest' => 1, 'created_at' => now()]);
    }

    private function insertCustomer(int $id, string $name, ?string $email = null): void
    {
        DB::table('users')->insert([
            'id' => $id, 'f_name' => $name, 'l_name' => 'Buyer', 'email' => $email ?? "buyer{$id}@example.test", 'phone' => "+96650000000{$id}",
            'is_active' => 1, 'created_at' => now()->subYear(),
        ]);
    }

    public function test_everybody_stands_in_one_group_and_the_till_in_none(): void
    {
        DB::table('users')->where('id', 1)->update(['created_at' => now()]);

        $this->assertSame(['all' => 4, 'new' => 1, 'never' => 1, 'once' => 1, 'again' => 1, 'quiet' => 1], CustomersByTheirOrders::count());
    }

    /** @return array<string, array{string, int}> */
    public static function standings(): array
    {
        return ['never bought' => ['never', 1], 'bought once' => ['once', 2], 'comes back' => ['again', 3], 'has gone quiet' => ['quiet', 4]];
    }

    #[DataProvider('standings')]
    public function test_a_group_is_the_filter_of_the_list(string $group, int $customer): void
    {
        $this->renderNoViews();
        $listed = $this->signInAsStaff(adminId: 1)->get("/admin/customer/list?buys={$group}")->assertOk()->viewData('customers');

        $this->assertSame([$customer], $listed->pluck('id')->all());
        $this->get('/admin/customer/list?buys[]=x')->assertOk();
    }

    public function test_the_groups_of_an_employee_of_some_countries_are_counted_from_the_orders_there(): void
    {
        $this->renderNoViews();
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 9, countries: ['KW']);
        $counts = $this->signInAsStaff(adminId: 9)->get('/admin/customer/list')->assertOk()->viewData('howManyBuy');

        $this->assertSame([3, 1, 0, 0], [$counts['never'], $counts['once'], $counts['again'], $counts['quiet']]);
    }

    public function test_an_employee_of_some_countries_reads_the_orders_there_and_no_balance(): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 9, countries: ['KW']);
        $this->signInAsStaff(adminId: 9);

        $view = $this->getJson('/admin/customer/quick-view/3')->assertOk()->json('view');
        $this->assertStringContainsString('/admin/orders/details/103', $view);
        $this->assertStringNotContainsString('102', $view);
        $this->assertStringNotContainsString(translate('wallet'), $view);
    }

    public function test_a_customer_is_read_with_the_orders_the_sum_and_what_they_hold(): void
    {
        DB::table('orders')->where('id', 102)->update(['order_status' => 'canceled']);
        $answer = $this->signInAsStaff(adminId: 1)->getJson('/admin/customer/quick-view/3')->assertOk()->assertJson(['title' => 'Again Buyer'])->json();

        $this->assertStringEndsWith('/admin/customer/view/3', $answer['href']);
        foreach (['/admin/orders/details/102', '/admin/orders/details/103', '75.00', translate('wallet')] as $words) {
            $this->assertStringContainsString($words, $answer['view']);
        }
        $this->assertStringNotContainsString('100.00', $answer['view'], 'A cancelled order is not money that was spent.');
    }

    public function test_every_return_is_counted_once(): void
    {
        foreach ([1, 2, 3] as $id) {
            DB::table('refund_requests')->insert(['id' => $id, 'order_id' => 103, 'customer_id' => 3]);
        }
        $view = $this->signInAsStaff(adminId: 1)->getJson('/admin/customer/quick-view/3')->assertOk()->json('view');

        $this->assertMatchesRegularExpression('/' . preg_quote(translate('returns'), '/') . '<\/dt>\s*<dd[^>]*>3</', $view, 'three returns of one order are three, not one order');
    }

    public function test_a_customer_nobody_knows_and_one_asked_for_without_the_permission_are_not_answered(): void
    {
        $this->signInAsStaff(adminId: 1)->getJson('/admin/customer/quick-view/999')->assertNotFound();
        $this->assertNotSame(200, $this->signInAsStaff(adminId: 7)->getJson('/admin/customer/quick-view/3')->status());
    }

    public function test_two_people_whose_names_begin_with_the_article_are_told_apart(): void
    {
        $initials = static fn (string $name): string => str_replace("\u{200C}", '', trim(strip_tags(Blade::render('<x-k.avatar :name="$name" />', ['name' => $name]))));

        $this->assertSame('سن', $initials('سلمى النموذجي'));
        $this->assertSame('سا', $initials('سلمى ال'));
        $this->assertSame('SM', $initials('Salma Mithali'));
    }
}
