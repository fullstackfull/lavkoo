<?php

namespace Tests\Feature\Analytics;

use App\Http\Controllers\Admin\Telemetry\AnalyticsController;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\Analytics\CampaignService;
use App\Services\Analytics\Reporting\AnalyticsReporting;
use App\Services\Analytics\Reporting\RealTraffic;
use App\Services\Analytics\Reporting\TakingsByCurrency;
use App\Services\Analytics\Reporting\VisitsOverTime;
use App\Services\Analytics\Reporting\WaysThroughTheShop;
use App\Services\Analytics\Reporting\WhatEachCurrencyTook;
use App\Services\Analytics\Reporting\WhatEachWayEarned;
use App\Services\Analytics\Reporting\WhenTheShopIsBusy;
use App\Services\Analytics\Reporting\WhoBuysAgain;
use App\Services\Analytics\Reporting\Window;
use App\Services\Analytics\Reporting\WordsOfTheVisits;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\BuildsTheAnalyticsTables;
use Tests\Support\CountsQueries;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** What the pages of the analytics read for their drawings: only customers, each currency by itself, and the days a figure can really be known for. */
class WhatThePagesOfTheVisitsTellTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use BuildsTheAnalyticsTables;
    use CountsQueries;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildSellerMarketWorld();
        $this->buildTheAnalyticsTables();
        config(['analytics.enabled' => true]);
        Carbon::setTestNow('2026-12-20 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->restoreLanguageFiles();
        $this->tearDownTheAnalyticsTables();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_hours_are_counted_from_customers_only(): void
    {
        $this->aVisit(at: '2026-12-17 21:10:00', session: ['orders' => 1]);
        $this->aVisit(at: '2026-12-17 21:50:00');
        $this->aVisit(at: '2026-12-17 09:00:00', session: ['is_bot' => 1]);
        $this->aVisit(at: '2026-12-17 09:00:00', session: ['is_internal' => 1]);

        $busy = app(WhenTheShopIsBusy::class)->of($this->week());

        $this->assertSame(2, $busy['visits'][4][21]);
        $this->assertSame(1, $busy['orders'][4][21]);
        $this->assertSame(2, array_sum(array_map(array_sum(...), $busy['visits'])));
    }

    public function test_what_was_taken_stays_in_its_currency_and_the_old_word_for_none_is_the_base_currency(): void
    {
        $this->aVisit(at: '2026-12-19 10:00:00', session: ['source' => 'google', 'orders' => 1], sold: [100, 'SAR']);
        $this->aVisit(at: '2026-12-19 11:00:00', session: ['source' => 'google', 'orders' => 1], sold: [50, 'single_c']);
        $this->aVisit(at: '2026-12-19 12:00:00', session: ['source' => 'instagram', 'orders' => 1], sold: [12.831, 'KWD']);
        Artisan::call('analytics:rollup', ['--date' => '2026-12-20', '--days' => 2]);

        $tills = app(WhatEachCurrencyTook::class)->in($this->week());
        $this->assertSame(['SAR', 'KWD'], array_keys($tills));
        $this->assertSame([150.0, 2], [$tills['SAR']['revenue'], $tills['SAR']['orders']]);
        $this->assertSame([12.831, 1], [$tills['KWD']['revenue'], $tills['KWD']['orders']]);
        $this->assertCount(7, $tills['SAR']['days']);

        $earned = app(WhatEachWayEarned::class)->by(way: 'source', window: $this->week());
        $this->assertSame(['orders' => 2, 'revenue' => 150.0], $earned['google']['SAR']);
        $this->assertSame(['orders' => 1, 'revenue' => 12.831], $earned['instagram']['KWD']);
        $this->assertSame('SAR', app(TakingsByCurrency::class)->codeOf(recorded: null));
    }

    public function test_what_was_sold_to_who_was_not_measured_stands_on_a_line_of_its_own(): void
    {
        $this->aVisit(at: '2026-12-19 10:00:00', session: ['source' => 'google', 'orders' => 1], sold: [100, 'SAR']);
        $this->aVisit(at: '2026-12-19 11:00:00', session: ['source' => '', 'orders' => 1], sold: [30, 'SAR']);
        DB::table('analytics_events')->insert([
            'visitor_id' => '', 'session_id' => null, 'is_bot' => 0, 'is_internal' => 0, 'name' => AnalyticsEvent::ORDER_PLACED, 'entity_type' => 'order', 'entity_id' => '9', 'value' => 70, 'currency' => 'SAR',
            'occurred_at' => '2026-12-19 12:00:00',
        ]);

        $earned = app(WhatEachWayEarned::class)->by(way: 'source', window: $this->week());

        $this->assertSame(['orders' => 1, 'revenue' => 70.0], $earned[WhatEachWayEarned::NOT_MEASURED]['SAR']);
        $this->assertSame(200.0, array_sum(array_column(array_column($earned, 'SAR'), 'revenue')), 'The lines add up to the total.');
        $this->assertArrayNotHasKey(WhatEachWayEarned::NOT_MEASURED, app(WhatEachWayEarned::class)->by(way: 'campaign_id', window: $this->week()));

        $page = view('admin-views.analytics.partials._from-whom', [
            'title' => 'By source', 'label' => 'Source', 'dimension' => 'source', 'breakdown' => ['rows' => []], 'earned' => $earned, 'codes' => ['SAR'], 'window' => $this->week(),
        ])->render();
        $this->assertStringContainsString(translate('not_measured'), $page);
        $this->assertStringContainsString('70', $page);
    }

    /** Worked out by hand: three people bought six times for 400 riyals, 10 and 20 days apart the one, 5 days apart the other, and the third never again. */
    public function test_who_buys_again_is_counted_from_the_orders(): void
    {
        DB::table('orders')->delete();
        $this->bought(id: 1, customer: 1, at: '2026-10-01', amount: 100, basket: 'one-basket');
        $this->bought(id: 2, customer: 1, at: '2026-10-01', amount: 50, basket: 'one-basket');
        $this->bought(id: 3, customer: 1, at: '2026-10-11', amount: 60);
        $this->bought(id: 4, customer: 1, at: '2026-10-31', amount: 40);
        $this->bought(id: 5, customer: 2, at: '2026-10-05', amount: 100);
        $this->bought(id: 6, customer: 2, at: '2026-10-08', amount: 900, status: 'canceled');
        $this->bought(id: 7, customer: 3, at: '2026-11-01', amount: 30);
        $this->bought(id: 8, customer: 3, at: '2026-11-06', amount: 20, currency: null);
        $this->bought(id: 9, customer: 3, at: '2026-11-08', amount: 12.345, currency: 'KWD');
        $this->bought(id: 10, customer: 5, at: '2026-11-02', amount: 75, isAGuest: true);
        $this->aVisit(at: '2026-10-01 10:00:00', session: ['source' => 'google']);
        DB::table('analytics_events')->insert(['session_id' => DB::table('analytics_sessions')->max('id'), 'visitor_id' => 'visitor-1', 'is_bot' => 0, 'is_internal' => 0, 'name' => AnalyticsEvent::ORDER_PLACED, 'entity_type' => 'order', 'entity_id' => '2', 'value' => 50, 'currency' => 'SAR', 'occurred_at' => '2026-10-01 10:00:00']);

        $buyers = app(WhoBuysAgain::class)->inEachCurrency();

        $this->assertSame(['SAR', 'KWD'], array_keys($buyers));
        $riyals = $buyers['SAR'];
        $this->assertSame(['buyers' => 3, 'again' => 2, 'again_pct' => 66.7, 'purchases' => 6, 'days_between' => 11.7, 'spent' => 400.0, 'worth' => 133.33], $riyals['total']);
        $this->assertSame(['2026-11', '2026-10'], array_keys($riyals['months']));
        $this->assertSame(['buyers' => 2, 'again' => 1, 'again_pct' => 50.0, 'purchases' => 4, 'days_between' => 15.0, 'spent' => 350.0, 'worth' => 175.0], $riyals['months']['2026-10']);
        $this->assertSame([1, 5.0, 50.0], [$riyals['months']['2026-11']['again'], $riyals['months']['2026-11']['days_between'], $riyals['months']['2026-11']['worth']]);
        $this->assertSame(250.0, $riyals['sources']['google']['worth'], 'The source of either parcel is the source of the basket.');
        $this->assertSame(2, $riyals['sources'][WhatEachWayEarned::NOT_MEASURED]['buyers']);
        $this->assertSame(1, $riyals['without_an_account']);
        $this->assertSame([12.345, null], [$buyers['KWD']['total']['worth'], $buyers['KWD']['total']['days_between']]);

        $this->mock(AnalyticsPermissionService::class)->shouldReceive('can')->andReturn(true);
        $file = app()->call([app(AnalyticsController::class), 'exportBuyers']);
        ob_start();
        $file->sendContent();
        $lines = explode("\r\n", (string) ob_get_clean());
        $this->assertContains('SAR,first_month,2026-10,2,1,50,4,15,350.00,175.00', $lines);
        $this->assertContains('SAR,first_source,google,1,1,100,3,15,250.00,250.00', $lines);
        $this->assertContains('KWD,first_month,2026-11,1,0,0,1,,12.345,12.345', $lines);
    }

    /** Days rolled up before the currencies were kept apart hold only their total, which was the store's own money. */
    public function test_a_day_that_was_rolled_up_before_the_currencies_were_kept_apart_still_counts(): void
    {
        $this->aVisit(at: '2026-12-15 10:00:00', session: ['orders' => 1, 'revenue' => 900], sold: [900, 'SAR']);
        $this->aVisit(at: '2026-12-19 10:00:00', session: ['orders' => 1, 'revenue' => 100], sold: [100, 'SAR']);
        $this->aVisit(at: '2026-12-19 11:00:00', session: ['orders' => 1, 'revenue' => 12], sold: [12, 'KWD']);
        Artisan::call('analytics:rollup', ['--date' => '2026-12-20', '--days' => 7]);
        DB::table('analytics_daily')->where('dimension', TakingsByCurrency::DIMENSION)->where('date', '<', '2026-12-18')->delete();

        $tills = app(WhatEachCurrencyTook::class)->in($this->week());

        $this->assertSame(1000.0, $tills['SAR']['revenue']);
        $this->assertSame(12.0, $tills['KWD']['revenue']);
        $this->assertSame([900.0, 100.0], array_values(array_filter($tills['SAR']['days'])));
    }

    /** The single orders are forgotten long before the days are, so a longer window has no number of orders for a currency, and says none. */
    public function test_a_window_longer_than_the_events_are_kept_counts_no_orders_in_a_currency(): void
    {
        $this->aVisit(at: '2026-12-19 10:00:00', session: ['orders' => 1], sold: [100, 'SAR']);
        Artisan::call('analytics:rollup', ['--date' => '2026-12-20', '--days' => 2]);

        $till = app(WhatEachCurrencyTook::class)->in(Window::make('365d'))['SAR'];

        $this->assertSame(100.0, $till['revenue']);
        $this->assertNull($till['orders']);
    }

    public function test_the_ways_are_told_in_the_order_they_were_walked(): void
    {
        foreach (range(1, 3) as $hour) {
            $this->aVisit(at: "2026-12-18 1{$hour}:00:00", pages: ['/', '/products', '/products', '/product/{slug}']);
        }
        $this->aVisit(at: '2026-12-18 20:00:00', pages: ['/blog/{slug}']);

        $told = app(WaysThroughTheShop::class)->of($this->week());

        $this->assertSame(4, $told['visits']);
        $this->assertSame(['steps' => ['home', 'list', 'product'], 'visits' => 3, 'share' => 75.0], $told['ways'][0]);
    }

    public function test_a_single_day_is_drawn_by_its_hours_and_a_year_by_its_months(): void
    {
        $this->aVisit(at: '2026-12-20 09:00:00');

        $day = app(VisitsOverTime::class)->of(Window::between('2026-12-20', '2026-12-20'), []);
        $this->assertCount(24, $day['values']);
        $this->assertSame(1, $day['values'][9]);
        $this->assertSame([], $day['before'], 'where there was nothing before, nothing is drawn beside it');

        $year = Window::make('365d');
        $drawn = app(VisitsOverTime::class)->of($year, app(AnalyticsReporting::class)->trend($year));
        $this->assertLessThanOrEqual(13, count($drawn['values']));
    }

    public function test_the_live_page_knows_who_is_where_and_puts_the_app_together(): void
    {
        $this->aVisit(at: '2026-12-20 11:58:00', session: ['exit_path' => '/shop-cart']);
        $this->aVisit(at: '2026-12-20 11:40:00', session: ['exit_path' => '/shop-cart']);
        $this->aVisit(at: '2026-12-20 11:59:00', session: ['exit_path' => '/api/v1/cart']);
        $this->aVisit(at: '2026-12-20 11:59:00', session: ['exit_path' => '/api/v1/products/latest']);
        $this->aVisit(at: '2026-12-20 11:59:00', session: ['exit_path' => '/shop-cart', 'is_bot' => 1]);

        $pages = collect(app(AnalyticsReporting::class)->live()['pages'])->keyBy('path');

        $this->assertSame(['here' => 1, 'people' => 2], array_intersect_key($pages['/shop-cart'], ['here' => 0, 'people' => 0]));
        $this->assertSame(2, $pages['/api']['people']);
        $this->assertCount(2, $pages);
    }

    public function test_the_live_feed_asks_once_for_the_money_of_events_that_name_none(): void
    {
        $this->mock(AnalyticsPermissionService::class)->shouldReceive(['can' => true, 'capabilityForSection' => 'analytics.view']);
        $feed = fn (): array => app(AnalyticsController::class)->live(new Request())->getData(assoc: true);
        $this->sales(from: 1, to: 2);
        $feed();
        $ofTwo = $this->queriesOf($feed);
        $this->sales(from: 3, to: 20);
        $told = [];

        $ofMany = $this->queriesOf(static function () use ($feed, &$told): void {
            $told = $feed();
        });

        $this->assertSame($ofTwo, $ofMany);
        $this->assertSame(['KWD' => 10, 'SAR' => 10], collect($told['events'])->countBy('currency')->sortKeys()->all());
    }

    private function sales(int $from, int $to): void
    {
        foreach (range($from, $to) as $sale) {
            $this->aVisit(at: '2026-12-20 11:50:00', session: ['orders' => 1], sold: [$sale, $sale % 2 === 0 ? 'KWD' : 'single_c']);
        }
    }

    public function test_an_address_the_app_asked_is_no_place_a_reader_is_told(): void
    {
        $event = static fn (?string $path, ?string $kind = null, ?string $id = null): object => (object) ['path' => $path, 'entity_type' => $kind, 'entity_id' => $id];

        $this->assertSame('', WordsOfTheVisits::ofPlace(event: $event('/api/v1/cart')));
        $this->assertSame(translate('the_basket'), WordsOfTheVisits::ofPlace(event: $event('/shop-cart')));
        $this->assertSame('Rose water', WordsOfTheVisits::ofPlace(event: $event('/product/{slug}', 'product', '7'), names: ['product' => [7 => 'Rose water']]));
        $this->assertStringNotContainsString('/api', WordsOfTheVisits::of(dimension: 'landing_path', key: '/api/v1/cart'));
    }

    public function test_a_visit_that_ordered_twice_bought_once(): void
    {
        $this->aVisit(at: '2026-12-19 10:00:00', session: ['source' => 'google', 'orders' => 2]);
        $this->aVisit(at: '2026-12-19 11:00:00', session: ['source' => 'google']);
        $this->aVisit(at: '2026-12-19 12:00:00', session: ['source' => null, 'orders' => 1]);
        $this->aVisit(at: '2026-12-19 13:00:00', session: ['source' => 'google', 'orders' => 1, 'is_bot' => 1]);

        $this->assertEquals(['google' => 1, '(not set)' => 1], app(RealTraffic::class)->visitsThatBought(way: 'source', window: $this->week()));
    }

    public function test_a_list_begins_with_what_was_visited_most(): void
    {
        foreach (['instagram' => 1, 'google' => 3, 'whatsapp' => 2] as $source => $visits) {
            foreach (range(1, $visits) as $hour) {
                $this->aVisit(at: "2026-12-19 1{$hour}:00:00", session: ['source' => $source]);
            }
        }
        Artisan::call('analytics:rollup', ['--date' => '2026-12-20', '--days' => 2]);

        $this->assertSame(['google', 'whatsapp', 'instagram'], array_column(app(AnalyticsReporting::class)->breakdown($this->week(), 'source')['rows'], 'key'));
    }

    public function test_what_was_written_down_this_minute_is_not_told_in_seconds(): void
    {
        $this->assertSame(translate('a_moment_ago'), WordsOfTheVisits::howLongAgo(now()->subSeconds(20)->toDateTimeString()));
        $this->assertNotSame(translate('a_moment_ago'), WordsOfTheVisits::howLongAgo(now()->subMinutes(5)->toDateTimeString()));
    }

    public function test_a_refused_destination_is_told_at_its_own_field(): void
    {
        $this->mock(AnalyticsPermissionService::class)->shouldReceive('can')->andReturn(true);
        $request = Request::create(uri: '/admin/analytics/campaign', method: 'POST', parameters: ['name' => 'Test', 'destination_url' => 'https://elsewhere.example/x']);
        $request->setLaravelSession(app('session.store'));
        app()->instance('request', $request);

        app(AnalyticsController::class)->storeCampaign($request);

        $this->assertSame(session('error'), session('errors')->first('destination_url'));
        $this->assertNotEmpty(session('error'));
    }

    public function test_the_days_of_ones_own_travel_with_the_window(): void
    {
        $this->assertSame(['range' => '30d'], Window::make('30d')->asked());
        $this->assertSame(['from' => '2026-12-14', 'to' => '2026-12-20'], $this->week()->asked());
    }

    /** Eight fields filled in for nothing is what a refused link cost before. */
    public function test_a_refused_campaign_link_keeps_what_was_filled_in(): void
    {
        $this->mock(AnalyticsPermissionService::class)->shouldReceive('can')->andReturn(true);
        $this->mock(CampaignService::class)->shouldReceive('create')->andReturn(['ok' => false, 'error' => 'a_campaign_name_is_required', 'campaign' => null]);
        $request = Request::create(uri: '/admin/analytics/campaign', method: 'POST', parameters: ['utm_source' => 'whatsapp', 'utm_medium' => 'social']);
        $request->setLaravelSession(app('session.store'));
        app()->instance('request', $request);

        app(AnalyticsController::class)->storeCampaign($request);

        $this->assertSame('whatsapp', session()->getOldInput('utm_source'));
        $this->assertSame('social', session()->getOldInput('utm_medium'));
    }

    private function week(): Window
    {
        return Window::between('2026-12-14', '2026-12-20');
    }

    /**
     * @param array<string, mixed> $session
     * @param array{0: float|int, 1: string|null}|null $sold
     * @param list<string> $pages
     */
    private function bought(int $id, int $customer, string $at, float $amount, ?string $currency = 'SAR', string $status = 'delivered', ?string $basket = null, bool $isAGuest = false): void
    {
        $this->insertSellerMarketOrder(id: $id, sellerId: 1, country: null, currency: $currency);
        DB::table('orders')->where('id', $id)->update([
            'customer_id' => $customer, 'is_guest' => (int) $isAGuest, 'order_status' => $status, 'order_amount' => $amount, 'order_group_id' => $basket ?? 'def-order-group', 'created_at' => $at . ' 10:00:00',
        ]);
    }

    private function aVisit(string $at, array $session = [], ?array $sold = null, array $pages = []): void
    {
        $sequence = DB::table('analytics_sessions')->count() + 1;
        $visit = ['visitor_id' => "visitor-{$sequence}", 'is_bot' => 0, 'is_internal' => 0];
        $id = DB::table('analytics_sessions')->insertGetId([
            ...$visit, 'session_id' => "session-{$sequence}", 'started_at' => $at, 'last_activity_at' => $at, 'last_seen_at' => $at, 'source' => 'direct', 'pageviews' => count($pages), ...$session,
        ]);

        foreach ($pages as $page) {
            DB::table('analytics_events')->insert([...$visit, 'session_id' => $id, 'name' => AnalyticsEvent::PAGE_VIEWED, 'path' => $page, 'occurred_at' => $at]);
        }

        if ($sold !== null) {
            DB::table('analytics_events')->insert([
                ...$visit, 'session_id' => $id, 'name' => AnalyticsEvent::ORDER_PLACED, 'entity_type' => 'order', 'entity_id' => (string) $id, 'value' => $sold[0], 'currency' => $sold[1], 'occurred_at' => $at,
            ]);
        }
    }
}
