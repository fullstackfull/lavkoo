<?php

namespace Tests\Feature\StaffScope;

use App\Exports\OrderExport;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsStaffOrderWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The orders list of the panel, read one market at a time and put in order by the name of a column. An order by amount exists only where the list holds one
 * money, and neither the market nor the column that is asked for shows an employee an order of another country.
 *
 * Employee 1 is the master admin, employee 7 works with the countries a test gives. Orders: 101 SA 30, 102 SA 10, 103 SA 20, 104 KW 7, 105 KW 9.
 */
class TheOrdersOfOneMarketAreChosenAndPutInOrderTest extends TestCase
{
    use BuildsStaffOrderWorld;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Event::fake();
        View::getFinder()->prependLocation(base_path('tests/Support/staff-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffOrderTables();
        $this->primeTaxSystemCache();
        Schema::table('orders', static fn (Blueprint $table) => $table->char('storefront_country', 2)->nullable());
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'KW');
        foreach ([101 => ['SA', 30], 102 => ['SA', 10], 103 => ['SA', 20], 104 => ['KW', 7], 105 => ['KW', 9]] as $id => [$market, $amount]) {
            $this->insertStaffOrder(id: $id, products: [$market === 'SA' ? 1 : 2], extra: ['storefront_country' => $market, 'order_amount' => $amount]);
        }
        $this->answerNoCustomers();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_one_market_is_read_alone_and_its_orders_are_counted_alone(): void
    {
        $this->signInAsStaff(adminId: 1);

        $this->assertSame([105, 104, 103, 102, 101], $this->ordersOf('all'));
        $this->assertSame([105, 104], $this->ordersOf('all?storefront=KW'));
        $this->assertStringContainsString('pending=2 ', (string) $this->list('all?storefront=KW')->getContent());
        $this->assertSame([105, 104, 103, 102, 101], $this->ordersOf('all?storefront=XX'), 'a market the platform does not have narrows nothing');
        $this->assertSame([105, 104, 103, 102, 101], $this->ordersOf('all?storefront[]=KW'));
    }

    public function test_amounts_are_put_in_order_only_where_they_are_of_one_money(): void
    {
        $this->signInAsStaff(adminId: 1);

        $this->assertSame([101, 103, 102], $this->ordersOf('all?storefront=SA&sorted=-amount'));
        $this->assertSame([102, 103, 101], $this->ordersOf('all?storefront=SA&sorted=amount'));
        $this->assertSame([105, 104, 103, 102, 101], $this->ordersOf('all?sorted=-amount'), 'seven dinars are more than twenty riyals: the list of every market stands by its days');
        $this->assertSame([101, 102, 103, 104, 105], $this->ordersOf('all?sorted=number'));
    }

    public function test_the_order_holds_over_the_pages_and_no_order_is_shown_twice(): void
    {
        foreach (range(201, 230) as $id) {
            $this->insertStaffOrder(id: $id, products: [1], extra: ['storefront_country' => 'SA', 'order_amount' => 50]);
        }
        $this->signInAsStaff(adminId: 1);
        $pages = array_merge(...array_map(fn (int $page): array => $this->ordersOf("all?storefront=SA&sorted=-amount&page=$page"), range(1, 4)));

        $this->assertSame([...range(230, 201), 101, 103, 102], $pages);
    }

    public function test_neither_the_market_nor_the_column_widens_what_an_employee_may_read(): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 7, countries: ['KW']);
        $this->signInAsStaff(adminId: 7);

        $this->assertSame([105, 104], $this->ordersOf('all?storefront=SA'), 'a market outside the grant is not one that can be asked for');
        $this->assertSame([105, 104], $this->ordersOf('all?sorted=-amount'), 'one country is one money');
        $this->assertSame([104, 105], $this->ordersOf('all?sorted=amount'));
    }

    public function test_the_sheet_holds_the_orders_of_the_page_in_the_order_of_the_page(): void
    {
        Excel::fake();
        $this->signInAsStaff(adminId: 1)->get('/admin/orders/export-excel/all?storefront=SA&sorted=amount')->assertOk();

        Excel::assertDownloaded('Orders.xlsx', static fn (OrderExport $sheet): bool => $sheet->view()->getData()['data']['orders']->pluck('id')->all() === [102, 103, 101]);
    }

    /** @return list<int> */
    private function ordersOf(string $asked): array
    {
        preg_match_all('/\[order:(\d+)\]/', (string) $this->list($asked)->getContent(), $orders);

        return array_map('intval', $orders[1]);
    }

    private function list(string $asked): TestResponse
    {
        return $this->get('/admin/orders/list/' . $asked)->assertOk();
    }
}
