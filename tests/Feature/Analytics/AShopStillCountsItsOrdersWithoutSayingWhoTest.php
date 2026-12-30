<?php

namespace Tests\Feature\Analytics;

use App\Http\Middleware\RecordAnalytics;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\EventRecorder;
use App\Services\Analytics\Reporting\AnalyticsReporting;
use App\Services\Analytics\Reporting\Window;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Privacy\ConsentRules;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * Where a visitor is asked first, an order of somebody who said nothing or no stands in the figures of the shop and on no person: the app that was built before
 * it could answer is counted the same way, and what else a refusing visitor does is not counted at all.
 */
class AShopStillCountsItsOrdersWithoutSayingWhoTest extends TestCase
{
    use SetsAnOperatingRule;

    private const APP = ['HTTP_X_APP_VERSION' => '15.0', 'HTTP_X_PLATFORM' => 'android', 'HTTP_X_CLIENT_ID' => 'the-phone'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 12:00:00');
        $this->operatingRule(key: 'language', value: []);
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
        $this->operatingRule(key: 'analytics_enabled', value: true);
        $this->plainTable(name: 'analytics_visitors', columns: 'id visitor_id user_type user_id identified_at identity_basis first_source first_medium first_campaign first_referrer first_landing_path sessions_count pageviews_count events_count orders_count revenue is_bot is_internal device country sessions pageviews events orders first_seen_at last_seen_at created_at updated_at');
        $this->plainTable(name: 'analytics_sessions', columns: 'id visitor_id channel user_type user_id source medium campaign content term referrer_domain campaign_id attribution_basis landing_path exit_path device os browser language country app_version ip_hash pageviews events duration_seconds cart_adds checkouts orders revenue is_engaged is_bounce is_new_visitor is_bot is_internal started_at last_activity_at');
        $this->plainTable(name: 'analytics_events', columns: 'id name category visitor_id session_id channel user_type user_id entity_type entity_id vendor_id value currency quantity path properties dedupe_key is_bot is_internal occurred_at');
        $this->plainTable(name: 'analytics_daily', columns: 'id date dimension dimension_key sessions visitors new_visitors pageviews events bounces engaged_sessions duration_seconds cart_adds checkouts orders revenue computed_at updated_at created_at');
        $this->plainTable(name: 'analytics_health', columns: 'id signal count detail occurred_at created_at updated_at');
    }

    public function test_an_old_app_is_counted_and_nobody_is_on_it(): void
    {
        $this->anActOf(server: self::APP, address: '/api/v1/cart/add', order: 100101);

        $this->assertSame([AnalyticsEvent::CART_ADDED, AnalyticsEvent::ORDER_PLACED], DB::table('analytics_events')->orderBy('id')->pluck('name')->all());
        $this->assertSame([EventRecorder::NOBODY, null, null, null], array_values((array) DB::table('analytics_events')->select('visitor_id', 'session_id', 'user_type', 'user_id')->distinct()->sole()));
        $this->assertSame([0, 0], [DB::table('analytics_sessions')->count(), DB::table('analytics_visitors')->count()]);
    }

    public function test_an_app_that_brings_a_yes_is_measured_and_one_that_brings_a_no_leaves_only_its_order(): void
    {
        $this->anActOf(server: self::APP + ['HTTP_X_PRIVACY_CONSENT' => 'accepted'], address: '/api/v1/cart/add', order: 100101);
        $this->assertSame(1, DB::table('analytics_sessions')->count());
        $this->assertSame(0, DB::table('analytics_events')->where('visitor_id', EventRecorder::NOBODY)->count());

        DB::table('analytics_events')->delete();
        $this->anActOf(server: self::APP + ['HTTP_X_PRIVACY_CONSENT' => 'refused'], address: '/api/v1/cart/add', order: 100102);
        $this->assertSame([[AnalyticsEvent::ORDER_PLACED, EventRecorder::NOBODY]], DB::table('analytics_events')->get()->map(static fn (object $event): array => [$event->name, $event->visitor_id])->all());
        $this->assertSame(1, DB::table('analytics_sessions')->count(), 'A refusal opens no visit.');
    }

    public function test_a_visitor_of_the_website_who_refused_leaves_only_the_order(): void
    {
        $this->anActOf(server: [], address: '/checkout', order: 100103, cookies: [PrivacyGate::CONSENT_COOKIE => PrivacyGate::REFUSED]);

        $this->assertSame([AnalyticsEvent::ORDER_PLACED], DB::table('analytics_events')->pluck('name')->all());
        $this->assertSame(EventRecorder::NOBODY, DB::table('analytics_events')->value('visitor_id'));
    }

    public function test_the_orders_of_nobody_stand_in_the_figures_of_the_shop_today_and_after_the_day_was_added_up(): void
    {
        $this->anActOf(server: self::APP, address: '/api/v1/customer/order/place', order: 100101);
        $this->assertSame([1, 80.0], $this->sold());

        $this->travelTo('2026-06-16 12:00:00');
        Artisan::call('analytics:rollup', ['--date' => '2026-06-15', '--days' => 1]);
        $this->assertSame([1, 80.0], $this->sold());
        $this->anActOf(server: self::APP, address: '/api/v1/customer/order/place', order: 100102);
        $this->assertSame([2, 160.0], $this->sold());
    }

    /** @return array{0: int, 1: float} */
    private function sold(): array
    {
        $totals = app(AnalyticsReporting::class)->totals(Window::make('7d'));

        return [(int) $totals['orders']['value'], (float) $totals['revenue']['value']];
    }

    private function anActOf(array $server, string $address, int $order, array $cookies = []): void
    {
        foreach ([VisitorContext::class, PrivacyGate::class, EventRecorder::class, Analytics::class] as $ofOneRequest) {
            $this->app->forgetInstance($ofOneRequest);
        }
        $request = Request::create($address, 'POST', [], $cookies, [], $server + ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0 Safari/537.36']);
        $this->app->instance('request', $request);
        $middleware = $this->app->make(RecordAnalytics::class);
        $middleware->handle($request, function () use ($order): Response {
            $analytics = app(Analytics::class);
            app(EventRecorder::class)->record(new AnalyticsEvent(name: AnalyticsEvent::CART_ADDED, entityType: 'product', entityId: '12'));
            $analytics->orderPlaced(orderId: $order, amount: 80.0);

            return new Response();
        });
        $middleware->terminate($request, new Response());
    }
}
