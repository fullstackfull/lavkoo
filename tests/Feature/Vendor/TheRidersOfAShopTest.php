<?php

namespace Tests\Feature\Vendor;

use App\Exports\DeliveryManListExport;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManController;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManWalletController;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManWithdrawController;
use App\Models\DeliveryMan;
use App\Services\DeliveryManBalanceService;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsARidersMoneyWorld;
use Tests\Support\CountsQueries;
use Tests\Support\RendersNoViews;
use Tests\TestCase;

/** What a shop is told of the few people who carry its orders, and that a second page of them is counted like the first. */
class TheRidersOfAShopTest extends TestCase
{
    use BuildsARidersMoneyWorld;
    use CountsQueries;
    use DatabaseTransactions;
    use RendersNoViews;

    private const RESTING_RIDER = 9;

    private const RIDER_OF_ANOTHER_SHOP = 10;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
        $this->buildARidersMoneyWorld();
        foreach ([self::RESTING_RIDER => self::SELLER, self::RIDER_OF_ANOTHER_SHOP => self::SELLER + 1] as $rider => $shop) {
            DB::table('delivery_men')->insert(['id' => $rider, 'seller_id' => $shop, 'f_name' => 'Rider', 'l_name' => (string) $rider, 'auth_token' => 'token-' . $rider]);
        }
        DB::table('delivery_men')->update(['is_active' => 1, 'is_online' => 1]);
        DB::table('business_settings')->updateOrInsert(['type' => 'pagination_limit'], ['value' => '1']);
        $this->renderNoViews();
        $this->signTheShopIn();
    }

    protected function tearDown(): void
    {
        $this->tearDownARidersMoneyWorld();

        parent::tearDown();
    }

    public function test_the_yard_shows_the_riders_of_this_shop_and_what_each_has_on_them(): void
    {
        DB::table('orders')->where('id', self::KUWAITI_ORDER)->update(['order_status' => 'out_for_delivery']);
        DB::table('deliveryman_wallets')->insert(['delivery_man_id' => self::RIDER, 'cash_in_hand' => 25, 'current_balance' => 40]);
        $this->aRequestToBePaid(rider: self::RIDER, shop: self::SELLER);
        $this->aRequestToBePaid(rider: self::RIDER_OF_ANOTHER_SHOP, shop: self::SELLER + 1);

        $page = $this->list(asked: ['stands' => 'road'])->getData();

        $this->assertSame([self::RIDER], collect($page['deliveryMen']->items())->pluck('id')->all());
        $this->assertSame([2, 1, 1], [$page['glance']['stands']['all'], $page['glance']['stands']['road'], $page['glance']['stands']['free']]);
        $this->assertSame(1, $page['glance']['waitForPay']);
        $lane = $page['each'][self::RIDER];
        $this->assertSame([1, 1, 25.0, 40.0], [$lane['parcels']->count(), $lane['asks'], (float) $lane['account'][0]['cash_in_hand'], (float) $lane['account'][0]['current_balance']]);
    }

    public function test_the_file_of_the_riders_holds_every_page_and_what_was_asked_for(): void
    {
        $this->assertSame([self::RESTING_RIDER, self::RIDER], $this->ridersInTheFile(asked: []));
        $this->assertSame([self::RIDER, self::RESTING_RIDER], $this->ridersInTheFile(asked: ['sort_by' => 'oldest']));
        DB::table('deliveryman_wallets')->insert(['delivery_man_id' => self::RIDER, 'cash_in_hand' => 25, 'current_balance' => 0]);
        $this->assertSame([self::RIDER], $this->ridersInTheFile(asked: ['holds' => '1']));
    }

    public function test_the_stars_of_a_rider_are_counted_over_every_review_and_not_over_one_page(): void
    {
        if (!Schema::hasColumn('reviews', 'order_id')) {
            Schema::table('reviews', static fn ($table) => $table->unsignedBigInteger('order_id')->nullable());
        }
        foreach ([5, 5, 2] as $stars) {
            DB::table('reviews')->insert(['delivery_man_id' => self::RIDER, 'customer_id' => 1, 'rating' => $stars, 'created_at' => now(), 'updated_at' => now()]);
        }

        $page = $this->asked(input: [], of: fn (Request $request) => app(DeliveryManController::class)->getRatingView($request, self::RIDER))->getData();

        $this->assertSame([3, 2, 1, 4.0], [$page['total'], $page['five'], $page['two'], (float) $page['averageRatting']]);
        $this->assertCount(1, $page['reviews']->items());
        $this->assertSame(3, $page['reviews']->total());
    }

    public function test_the_overview_and_the_page_of_the_earnings_say_the_same_of_what_can_be_taken_out(): void
    {
        DB::table('deliveryman_wallets')->insert(['delivery_man_id' => self::RIDER, 'cash_in_hand' => 10, 'current_balance' => 40, 'pending_withdraw' => 5]);
        $wallet = app(DeliveryManWalletController::class);

        $this->assertSame(25.0, (float) $wallet->getView(self::RIDER)->getData()['withdrawAbleBalance']);
        $this->assertSame(25.0, (float) $wallet->getEarningListView(Request::create('/'), self::RIDER)->getData()['withdrawableBalance']);
    }

    public function test_the_requests_to_be_paid_are_counted_over_every_page(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->aRequestToBePaid(rider: self::RIDER, shop: self::SELLER);
        }
        $this->aRequestToBePaid(rider: self::RIDER_OF_ANOTHER_SHOP, shop: self::SELLER + 1);

        $answer = $this->asked(input: ['status' => 'pending'], of: fn (Request $request) => app(DeliveryManWithdrawController::class)->getFiltered($request));

        $this->assertSame(3, $answer->getData(true)['count']);
    }

    public function test_what_each_rider_holds_is_asked_for_once_and_is_what_their_own_account_says(): void
    {
        foreach (range(20, 31) as $rider) {
            DB::table('delivery_men')->insert(['id' => $rider, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'l_name' => (string) $rider, 'auth_token' => 'token-' . $rider]);
            DB::table('deliveryman_wallets')->insert(['delivery_man_id' => $rider, 'cash_in_hand' => $rider, 'current_balance' => 40]);
        }
        $balances = app(DeliveryManBalanceService::class);
        $riders = static fn (int $most): Collection => DeliveryMan::query()->where('seller_id', self::SELLER)->orderByDesc('id')->limit($most)->get();
        $two = $riders(2);
        $all = $riders(20);

        $this->assertSame(
            $this->queriesOf(static fn (): Collection => $balances->accountOfEach(riders: $two)),
            $this->queriesOf(static fn (): Collection => $balances->accountOfEach(riders: $all)),
        );
        $this->assertGreaterThan(12, $all->count());
        foreach ($balances->accountOfEach(riders: $all) as $rider => $account) {
            $this->assertEquals($balances->accountOf(deliveryManId: $rider), $account);
        }
    }

    private function list(array $asked): View
    {
        return $this->asked(input: $asked, of: fn (Request $request) => app(DeliveryManController::class)->getListView($request));
    }

    /** @return list<int> */
    private function ridersInTheFile(array $asked): array
    {
        Excel::fake();
        $this->asked(input: $asked, of: fn (Request $request) => app(DeliveryManController::class)->exportList($request));
        $riders = [];
        Excel::assertDownloaded('Delivery-Man-List.xlsx', function (DeliveryManListExport $file) use (&$riders): bool {
            $riders = $file->view()->getData()['data']['delivery_men']->pluck('id')->all();

            return true;
        });

        return $riders;
    }

    /** The helpers of the panel read the request that runs, so what is asked is that one too. */
    private function asked(array $input, callable $of): mixed
    {
        $this->app->instance('request', $request = Request::create('/', 'GET', $input));

        return $of($request);
    }

    private function aRequestToBePaid(int $rider, int $shop): void
    {
        DB::table('withdraw_requests')->insert(['seller_id' => $shop, 'delivery_man_id' => $rider, 'amount' => '5', 'approved' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
}
