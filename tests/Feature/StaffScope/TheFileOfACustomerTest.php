<?php

namespace Tests\Feature\StaffScope;

use App\Exports\CustomerOrderListExport;
use App\Models\Order;
use App\Services\Customer\OrdersOnALine;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\BuildsWhatACustomerSaidAndHolds;
use Tests\Support\RendersNoViews;
use Tests\TestCase;

/** The file of a customer: everything they ordered on one line, what they told the shop, what they hold, and the orders under it. Employee 9 holds the people, 1 is the owner. */
class TheFileOfACustomerTest extends TestCase
{
    use BuildsStaffReportWorld;
    use BuildsWhatACustomerSaidAndHolds;
    use RendersNoViews;

    protected function setUp(): void
    {
        parent::setUp();

        $this->renderNoViews();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->buildStaffReportTables();
        $this->buildWhatACustomerSaidAndHolds();
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'KW');
        DB::table('users')->delete();
        DB::table('users')->insert(['id' => 3, 'f_name' => 'Again', 'l_name' => 'Buyer', 'email' => 'buyer3@example.test', 'phone' => '+966500000003', 'is_active' => 1, 'created_at' => now()->subYear()]);
        $this->insertStaffOrder(id: 101, products: [1], extra: ['customer_id' => 3, 'order_amount' => 100, 'order_status' => 'delivered', 'created_at' => now()->subDays(60)]);
        $this->insertStaffOrder(id: 102, products: [1], extra: ['customer_id' => 3, 'order_amount' => 25, 'order_status' => 'canceled', 'created_at' => now()->subDays(2)]);
        $this->insertStaffOrder(id: 103, products: [2], extra: ['customer_id' => 3, 'order_amount' => 75, 'order_status' => 'pending', 'created_at' => now()->subDays(2)]);
    }

    public function test_every_order_has_a_circle_as_large_as_its_sum_and_none_covers_another(): void
    {
        $orders = Order::query()->where('customer_id', 3)->get();
        [$first, , $last] = $dots = OrdersOnALine::of(orders: $orders, fromRightToLeft: false)['dots'];
        [$mirrored] = OrdersOnALine::of(orders: $orders, fromRightToLeft: true)['dots'];

        $this->assertSame([101, 102, 103], array_map(static fn (array $dot): int => $dot['order']['id'], $dots));
        $this->assertSame(['arrived', 'left', 'open'], array_column($dots, 'state'));
        $this->assertGreaterThan($last['r'], $first['r']);
        $this->assertLessThan($last['x'], $first['x'], 'the older one stands before the newer one');
        $this->assertGreaterThan(OrdersOnALine::WIDTH / 2, $mirrored['x'], 'and on the other side where the page is read from the right');
        foreach ($dots as $one => $dot) {
            foreach (array_slice($dots, $one + 1) as $other) {
                $this->assertGreaterThan($dot['r'] + $other['r'], hypot($dot['x'] - $other['x'], $dot['y'] - $other['y']));
            }
        }
    }

    public function test_a_customer_without_an_order_has_an_empty_line(): void
    {
        $line = OrdersOnALine::of(orders: Order::query()->where('customer_id', 0)->get(), fromRightToLeft: false);

        $this->assertSame([], $line['dots']);
        $this->assertNotSame([], $line['months']);
    }

    public function test_what_is_searched_for_narrows_the_list_and_not_the_figures(): void
    {
        $page = $this->signInAsStaff(adminId: 1)->get('/admin/customer/view/3?order_current_status[]=pending')->assertOk();

        $this->assertSame([103], $page->viewData('orders')->pluck('id')->all());
        $this->assertSame(3, $page->viewData('orderStatusArray')['total_order']);
        $this->assertCount(3, $page->viewData('line')['dots']);
    }

    public function test_the_file_that_is_taken_along_holds_the_rows_of_the_list(): void
    {
        Excel::fake();
        $this->signInAsStaff(adminId: 1)->get('/admin/customer/order-list-export/3?order_current_status[]=pending&order_current_status[]=delivered')->assertOk();

        Excel::assertDownloaded('Customer-Order-List.xlsx', function (CustomerOrderListExport $export): bool {
            $this->assertSame([103, 101], $export->view()->getData()['data']['orders']->pluck('id')->all());

            return true;
        });
    }

    public function test_what_they_said_is_told_newest_first(): void
    {
        DB::table('reviews')->insert(['customer_id' => 3, 'product_id' => 1, 'rating' => 5, 'comment' => 'Good', 'status' => 1, 'created_at' => now()->subDays(9)]);
        DB::table('support_tickets')->insert(['customer_id' => 3, 'subject' => 'Where is it', 'status' => 'open', 'created_at' => now()->subDay()]);
        $said = $this->signInAsStaff(adminId: 1)->get('/admin/customer/view/3')->assertOk()->viewData('said');

        $this->assertSame(['ticket', 'review'], $said['last']->pluck('kind')->all());
        $this->assertSame(['reviews' => 1, 'tickets' => 1, 'returns' => 0], $said['counts']);
    }

    public function test_the_vessel_shows_how_much_of_what_came_in_is_left(): void
    {
        DB::table('users')->where('id', 3)->update(['loyalty_point' => 30]);
        DB::table('loyalty_point_transactions')->insert(['user_id' => 3, 'credit' => 120, 'debit' => 0]);
        $held = $this->signInAsStaff(adminId: 1)->get('/admin/customer/view/3')->assertOk()->viewData('held');

        $this->assertSame([0.25, null], [$held['points'][0]['left'], $held['wallet'][0]['left']]);
    }

    public function test_an_employee_of_some_countries_sees_the_orders_there_and_no_balance(): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 9, countries: ['KW']);
        $page = $this->signInAsStaff(adminId: 9)->get('/admin/customer/view/3')->assertOk();

        $this->assertSame([103], array_map(static fn (array $dot): int => $dot['order']['id'], $page->viewData('line')['dots']));
        $this->assertNull($page->viewData('held'));
    }
}
