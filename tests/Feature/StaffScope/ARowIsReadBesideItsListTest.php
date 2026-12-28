<?php

namespace Tests\Feature\StaffScope;

use App\Models\Shop;
use App\Services\OrderEditService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\TestCase;

/**
 * An order, a product and a refund request, read beside their lists: only those of the employee's countries, nothing changed by reading, and never what a product cost the
 * shop. Employee 7 holds the orders and the till, 9 the people, reports, orders and dashboard, 1 is the owner.
 */
class ARowIsReadBesideItsListTest extends TestCase
{
    use BuildsStaffReportWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->buildStaffReportTables();
        $this->insertStaffProduct(id: 1, country: 'SA', extra: ['product_type' => 'physical', 'unit_price' => 50, 'purchase_price' => 31.7, 'discount_type' => 'flat']);
        $this->insertStaffProduct(id: 2, country: 'KW', extra: ['product_type' => 'physical', 'unit_price' => 12]);
        $this->insertStaffOrder(id: 101, products: [1], extra: ['order_note' => 'Ring twice']);
        $this->insertStaffOrder(id: 102, products: [2], extra: ['order_status' => 'canceled']);
        $this->insertStaffRefund(id: 1, orderId: 101, aboutProduct: 1, extra: ['refund_reason' => 'Broken on arrival']);
        $this->insertStaffRefund(id: 2, orderId: 102, aboutProduct: 2);
        DB::table('order_details')->update(['qty' => 2, 'price' => 50]);
        // The name of the shop of the platform itself, which is made of its settings the first time it is asked for.
        Cache::put(CACHE_IN_HOUSE_SHOP_TABLE, (new Shop())->forceFill(['name' => 'LAVKOO']), CACHE_FOR_3_HOURS);
    }

    public function test_an_order_is_read_with_its_lines_its_place_and_its_note(): void
    {
        $answer = $this->signInAsStaff(adminId: 1)->getJson('/admin/orders/quick-view/101')->assertOk()->json();

        $this->assertStringEndsWith('/admin/orders/details/101', $answer['href']);
        $this->assertStringContainsString('101', $answer['title']);
        foreach (['Product 1 of SA', '× 2', 'is-now', 'Ring twice', 'Customer One', '/admin/orders/generate-invoice/101'] as $words) {
            $this->assertStringContainsString($words, $answer['view']);
        }
        $this->assertStringContainsString('is-left', $this->getJson('/admin/orders/quick-view/102')->json('view'));
    }

    /** @return array<string, array{string, ?string}> the stage an order stands at, and the one it can be sent to from beside the list */
    public static function stagesAndTheNext(): array
    {
        return [
            'waiting' => ['pending', 'confirmed'],
            'confirmed' => ['confirmed', 'processing'],
            'being packed' => ['processing', 'out_for_delivery'],
            'on its way' => ['out_for_delivery', 'delivered'],
            'delivered' => ['delivered', null],
            'cancelled' => ['canceled', null],
            'returned' => ['returned', null],
            'not delivered' => ['failed', null],
        ];
    }

    #[DataProvider('stagesAndTheNext')]
    public function test_the_next_stage_is_offered_only_beside_a_list_that_can_send_the_order_there(string $stage, ?string $next): void
    {
        DB::table('orders')->where('id', 101)->update(['order_status' => $stage]);
        $this->signInAsStaff(adminId: 1);

        $beside = $this->getJson('/admin/orders/quick-view/101?moves=1')->assertOk()->assertJson(['name' => '101', 'status' => $stage])->json();
        $elsewhere = $this->getJson('/admin/orders/quick-view/101')->json('view');

        $this->assertStringContainsString('k-state', $beside['state']);
        $this->assertStringNotContainsString('data-k-move=', $elsewhere);
        $next === null
            ? $this->assertStringNotContainsString('data-k-move=', $beside['view'])
            : $this->assertStringContainsString('data-k-move="' . $next . '"', $beside['view']);
    }

    /** The page of an order writes what the order first came to and forgets the edit in hand; reading it beside the list does neither. */
    public function test_reading_an_order_changes_nothing(): void
    {
        $key = app(OrderEditService::class)->getOrderEditSessionKey(orderId: 101);
        $before = DB::table('orders')->where('id', 101)->first();

        $this->signInAsStaff(adminId: 1)->withSession([$key => ['product_list' => [1]]])->getJson('/admin/orders/quick-view/101')->assertOk()->assertSessionHas($key);

        $this->assertEquals($before, DB::table('orders')->where('id', 101)->first());
    }

    public function test_a_product_is_read_with_its_price_and_stock_and_without_its_cost(): void
    {
        $answer = $this->signInAsStaff(adminId: 1)->getJson('/admin/products/quick-view/1')->assertOk()->json();

        $this->assertStringEndsWith('/admin/products/view/in-house/1', $answer['href']);
        $this->assertStringContainsString('Product 1 of SA', $answer['view']);
        $this->assertStringContainsString('50.00', $answer['view']);
        $this->assertStringNotContainsString('31.7', $answer['view']);
    }

    public function test_a_refund_request_is_read_with_its_reason_and_what_goes_back(): void
    {
        $answer = $this->signInAsStaff(adminId: 1)->getJson('/admin/refund-section/refund/quick-view/1')->assertOk()->json();

        $this->assertStringEndsWith('/admin/refund-section/refund/details/1', $answer['href']);
        $this->assertStringContainsString('Broken on arrival', $answer['view']);
        $this->assertStringContainsString('/admin/orders/details/101', $answer['view']);
    }

    /** @return array<string, array{string, string}> */
    public static function rowsOfTwoCountries(): array
    {
        return [
            'an order' => ['/admin/orders/quick-view/102', '/admin/orders/quick-view/101'],
            'a refund request' => ['/admin/refund-section/refund/quick-view/2', '/admin/refund-section/refund/quick-view/1'],
        ];
    }

    #[DataProvider('rowsOfTwoCountries')]
    public function test_an_employee_of_one_country_reads_its_rows_and_is_told_that_the_others_do_not_exist(string $theirs, string $another): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 9, countries: ['KW']);
        $this->signInAsStaff(adminId: 9);

        $this->getJson($theirs)->assertOk();
        $this->getJson($another)->assertNotFound();
        $this->getJson(preg_replace('/\d+$/', '999', $theirs))->assertNotFound();
    }

    public function test_the_name_of_a_customer_leads_to_their_page_only_for_those_who_open_it(): void
    {
        $this->assertStringContainsString('/admin/customer/view/1', $this->signInAsStaff(adminId: 9)->getJson('/admin/orders/quick-view/101')->json('view'));
        $this->assertStringNotContainsString('/admin/customer/view/1', $this->signInAsStaff(adminId: 7)->getJson('/admin/orders/quick-view/101')->json('view'));
    }

    public function test_an_employee_without_the_screen_is_sent_away(): void
    {
        $this->signInAsStaff(adminId: 8);
        $this->get('/admin/orders/quick-view/101')->assertRedirect();
        $this->get('/admin/refund-section/refund/quick-view/1')->assertRedirect();

        $this->signInAsStaff(adminId: 9)->get('/admin/products/quick-view/1')->assertRedirect();
    }
}
