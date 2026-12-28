<?php

namespace Tests\Feature\StaffScope;

use App\Services\Delivery\RidersOnTheRoad;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\BuildsTheBooksOfTheRiders;
use Tests\Support\BuildsWhatACustomerSaidAndHolds;
use Tests\Support\RendersNoViews;
use Tests\TestCase;

/**
 * The head of the list of riders: who is on the road, who is free, resting or stopped, how long what they carry is out, and whose cash they have on them. Employee 9 holds the
 * people screens and may be given some countries, 1 is the owner. Riders: 1 and 2 are out with orders, 3 waits, 4 rests, 5 is stopped, 6 belongs to a shop.
 */
class TheRidersStandWhereTheirOrdersAreTest extends TestCase
{
    use BuildsStaffReportWorld;
    use BuildsTheBooksOfTheRiders;
    use BuildsWhatACustomerSaidAndHolds;
    use RendersNoViews;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffReportTables();
        $this->buildWhatACustomerSaidAndHolds();
        $this->buildTheBooksOfTheRiders();
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'KW');

        DB::table('delivery_men')->delete();
        foreach ([1 => [1, 1], 2 => [1, 0], 3 => [1, 1], 4 => [1, 0], 5 => [0, 1], 6 => [1, 1]] as $id => [$active, $online]) {
            DB::table('delivery_men')->insert(['id' => $id, 'f_name' => "Rider {$id}", 'l_name' => 'Test', 'phone' => "50000000{$id}", 'seller_id' => $id === 6 ? 5 : 0, 'is_active' => $active, 'is_online' => $online, 'created_at' => now()]);
        }
        $this->sendOut(order: 101, rider: 1, product: 1, daysAgo: 0);
        $this->sendOut(order: 102, rider: 1, product: 1, daysAgo: 3);
        $this->sendOut(order: 103, rider: 1, product: 2, daysAgo: 20);
        $this->sendOut(order: 104, rider: 2, product: 1, daysAgo: 1);
        $this->sendOut(order: 105, rider: 6, product: 1, daysAgo: 1);
        $this->insertStaffOrder(id: 106, products: [1], extra: ['delivery_man_id' => 3, 'order_status' => 'delivered']);
    }

    private function sendOut(int $order, int $rider, int $product, int $daysAgo): void
    {
        $this->insertStaffOrder(id: $order, products: [$product], extra: ['delivery_man_id' => $rider, 'order_status' => 'out_for_delivery']);
        DB::table('order_status_histories')->insert([
            ['order_id' => $order, 'status' => 'confirmed', 'created_at' => now()->subDays(40)],
            ['order_id' => $order, 'status' => 'out_for_delivery', 'created_at' => now()->subDays($daysAgo)],
        ]);
    }

    public function test_every_rider_of_the_platform_stands_in_one_group(): void
    {
        $this->assertSame(['all' => 5, 'road' => 2, 'free' => 1, 'resting' => 1, 'stopped' => 1], app(RidersOnTheRoad::class)->count());
    }

    /** @return array<string, array{string, list<int>}> */
    public static function stands(): array
    {
        return ['on the road' => ['road', [1, 2]], 'free' => ['free', [3]], 'resting' => ['resting', [4]], 'stopped' => ['stopped', [5]]];
    }

    #[DataProvider('stands')]
    public function test_a_group_is_the_filter_of_the_list(string $stand, array $riders): void
    {
        $this->renderNoViews();
        $listed = $this->signInAsStaff(adminId: 1)->get("/admin/delivery-man/list?stands={$stand}")->assertOk()->viewData('deliveryMens');

        $this->assertSame($riders, $listed->pluck('id')->sort()->values()->all());
        $this->get('/admin/delivery-man/list?stands[]=x&holds[]=1')->assertOk();
    }

    public function test_what_a_rider_carries_is_told_by_the_day_it_left(): void
    {
        $carried = app(RidersOnTheRoad::class)->carriedBy(riderIds: collect([1, 2, 3]));

        $this->assertSame(['today' => 1, 'yesterday' => 0, 'week' => 1, 'longer' => 1], $carried[1]);
        $this->assertSame(['today' => 0, 'yesterday' => 1, 'week' => 0, 'longer' => 0], $carried[2]);
        $this->assertFalse($carried->has(3));
    }

    public function test_the_road_of_an_employee_of_some_countries_is_counted_from_the_orders_there_and_names_no_cash(): void
    {
        $this->renderNoViews();
        DB::table('deliveryman_wallets')->insert(['delivery_man_id' => 4, 'cash_in_hand' => 70]);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 9, countries: ['KW']);
        $page = $this->signInAsStaff(adminId: 9)->get('/admin/delivery-man/list?holds=1')->assertOk();

        $this->assertSame(1, $page->viewData('stands')['road']);
        $this->assertSame([1], $page->viewData('onTheirWay')->pluck('id')->all());
        $this->assertSame(['today' => 0, 'yesterday' => 0, 'week' => 0, 'longer' => 1], $page->viewData('carried')[1]);
        $this->assertFalse($page->viewData('showsMoney'));
        $this->assertTrue($page->viewData('cashInAllHands')->isEmpty() && $page->viewData('cashOf')->isEmpty());
        $this->assertCount(5, $page->viewData('deliveryMens'), 'Who holds cash is not told by a filter either.');
    }

    public function test_the_cash_is_told_for_the_rider_and_for_all_of_them(): void
    {
        $this->renderNoViews();
        DB::table('deliveryman_wallets')->insert([['delivery_man_id' => 1, 'cash_in_hand' => 70], ['delivery_man_id' => 4, 'cash_in_hand' => 30.5], ['delivery_man_id' => 3, 'cash_in_hand' => 0], ['delivery_man_id' => 6, 'cash_in_hand' => 900]]);
        DB::table('delivery_man_transactions')->insert([
            ['delivery_man_id' => 4, 'transaction_type' => 'cash_in_hand', 'created_at' => '2026-11-02 10:00:00'],
            ['delivery_man_id' => 4, 'transaction_type' => 'cash_in_hand', 'created_at' => '2026-11-09 10:00:00'],
        ]);
        $page = $this->signInAsStaff(adminId: 1)->get('/admin/delivery-man/list?holds=1')->assertOk();

        $this->assertSame([1, 4], $page->viewData('deliveryMens')->pluck('id')->sort()->values()->all());
        $this->assertSame([['written' => riderMoney(currencyCode: null, amount: '100.5'), 'holders' => 2]], $page->viewData('cashInAllHands')->all());
        $this->assertSame(['cash' => [riderMoney(currencyCode: null, amount: '30.5')], 'since' => '2026-11-09 10:00:00'], $page->viewData('cashOf')[4]);
    }

    public function test_the_file_holds_every_rider_of_the_list_and_not_its_first_page(): void
    {
        Excel::fake();
        foreach (range(20, 60) as $id) {
            DB::table('delivery_men')->insert(['id' => $id, 'f_name' => "Rider {$id}", 'l_name' => 'Test', 'phone' => "5100000{$id}", 'seller_id' => 0, 'is_active' => 1, 'is_online' => 1]);
        }
        $this->signInAsStaff(adminId: 1)->get('/admin/delivery-man/export?stands=free')->assertOk();

        Excel::assertDownloaded('Delivery-Man-List.xlsx', fn (object $file): bool => $file->view()->getData()['data']['delivery_men']->count() === 42);
    }

    public function test_the_road_of_one_rider_holds_each_order_they_have_on_them_where_it_lies(): void
    {
        $this->renderNoViews();
        $where = static fn ($page): array => $page->viewData('parcels')->map(static fn ($orders): array => $orders->pluck('id')->all())->all();

        $all = $where($this->signInAsStaff(adminId: 1)->get('/admin/delivery-man/order-history-log/1')->assertOk());
        ksort($all);
        $this->assertSame(['longer' => [103], 'today' => [101], 'week' => [102]], $all);

        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 9, countries: ['KW']);
        $this->assertSame(['longer' => [103]], $where($this->signInAsStaff(adminId: 9)->get('/admin/delivery-man/order-history-log/1')->assertOk()));
    }

    /** @return array<string, array{string}> */
    public static function pagesOfOneRider(): array
    {
        return array_map(static fn (string $page): array => [$page], [
            'the money' => 'earning-statement-overview', 'the road' => 'order-history-log', 'the road as a file' => 'order-history-log-export',
            'the earnings' => 'order-wise-earning', 'the cash' => 'collect-cash',
        ]);
    }

    #[DataProvider('pagesOfOneRider')]
    public function test_a_rider_nobody_has_leads_back_to_the_list(string $page): void
    {
        $this->signInAsStaff(adminId: 1)->get("/admin/delivery-man/{$page}/990")->assertRedirect(route('admin.delivery-man.list'));
    }

    public function test_the_payouts_say_how_many_wait_whatever_page_or_state_is_asked_for(): void
    {
        $this->renderNoViews();
        Schema::dropIfExists('withdraw_requests');
        Schema::create('withdraw_requests', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('delivery_man_id')->nullable();
            $table->bigInteger('admin_id')->nullable();
            $table->string('amount')->default('0');
            $table->string('currency_code')->nullable();
            $table->tinyInteger('approved')->default(0);
            $table->timestamps();
        });
        foreach (range(1, 130) as $day) {
            DB::table('withdraw_requests')->insert(['delivery_man_id' => 1, 'admin_id' => 0, 'amount' => '5', 'approved' => 0, 'created_at' => now()->subDays($day)]);
        }
        DB::table('withdraw_requests')->insert(['delivery_man_id' => 6, 'admin_id' => null, 'amount' => '5', 'approved' => 0, 'created_at' => now()->subYear()]);
        $page = $this->signInAsStaff(adminId: 1)->get('/admin/delivery-man/withdraw-list?status=denied')->assertOk();

        $this->assertSame(130, $page->viewData('waiting')['count']);
        $this->assertTrue(now()->subDays(130)->isSameDay($page->viewData('waiting')['oldest']));
        $this->assertSame(130, $this->post('/admin/delivery-man/withdraw-list', ['status' => 'pending'])->assertOk()->json('count'), 'Every request that fits is counted, not those of the first page.');
    }
}
