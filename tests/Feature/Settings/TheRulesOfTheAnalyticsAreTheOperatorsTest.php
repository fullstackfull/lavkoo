<?php

namespace Tests\Feature\Settings;

use App\Http\Middleware\EncryptCookies;
use App\Http\Middleware\RecordAnalytics;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\EventRecorder;
use App\Services\Analytics\Support\AnalyticsPolicy;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Analytics\VisitorContext;
use App\Services\Telemetry\TelemetryRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** What is measured of a visit, how it is counted and how long it is kept follow what the operator saved on the settings of the analytics. */
class TheRulesOfTheAnalyticsAreTheOperatorsTest extends TestCase
{
    use SetsAnOperatingRule;

    private const VISITOR = 'the-visitor';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 12:00:00');
        $this->operatingRule(key: 'language', value: []);
        $this->plainTable(name: 'analytics_visitors', columns: 'id visitor_id user_type user_id identified_at identity_basis first_source first_medium first_campaign first_referrer first_landing_path sessions_count pageviews_count events_count orders_count revenue is_bot is_internal device country sessions pageviews events orders first_seen_at last_seen_at created_at updated_at');
        $this->plainTable(name: 'analytics_sessions', columns: 'id visitor_id channel user_type user_id source medium campaign content term referrer_domain campaign_id attribution_basis landing_path exit_path device os browser language country app_version ip_hash pageviews events duration_seconds cart_adds checkouts orders revenue is_engaged is_bounce is_new_visitor is_bot is_internal started_at last_activity_at');
        $this->plainTable(name: 'analytics_events', columns: 'id name category visitor_id session_id channel user_type user_id entity_type entity_id vendor_id value currency quantity path properties dedupe_key is_bot is_internal occurred_at');
        $this->plainTable(name: 'analytics_daily', columns: 'id date dimension dimension_key sessions visitors new_visitors pageviews events bounces engaged_sessions duration_seconds cart_adds checkouts orders revenue computed_at updated_at created_at');
        $this->plainTable(name: 'analytics_health', columns: 'id signal count detail occurred_at created_at updated_at');
    }

    public function test_nothing_is_measured_while_measuring_is_off(): void
    {
        $this->assertSame([0, 1], $this->visitsMeasuredWith(rule: 'analytics_enabled', values: [false, true]));
    }

    public function test_a_visitor_who_asks_not_to_be_tracked_is_left_alone_where_the_operator_honours_it(): void
    {
        $this->assertSame([0, 1], $this->visitsMeasuredWith(rule: 'analytics_respect_do_not_track', values: [true, false], headers: ['HTTP_DNT' => '1']));
    }

    public function test_nothing_is_measured_before_the_cookies_are_accepted_where_the_operator_requires_it(): void
    {
        $this->assertSame([0, 1], $this->visitsMeasuredWith(rule: 'analytics_require_consent', values: [true, false]));
        $this->assertSame([1, 1], $this->visitsMeasuredWith(rule: 'analytics_require_consent', values: [true, false], cookies: [PrivacyGate::CONSENT_COOKIE => 'accepted']));
    }

    /** The log of requests hands out the same cookie, and it asked nobody: a visitor was known by it while the panel said that nothing is measured. */
    public function test_nobody_is_given_a_cookie_to_be_known_by_where_nothing_is_measured_of_them(): void
    {
        $cookieIsHandedOutWith = function (array $cookies): bool {
            Cookie::flushQueuedCookies();
            app()->forgetScopedInstances();
            app(TelemetryRecorder::class)->ensureVisitorCookie(Request::create('/', 'GET', cookies: $cookies));

            return Cookie::hasQueued(TelemetryRecorder::VISITOR_COOKIE);
        };

        $this->assertTrue($cookieIsHandedOutWith([]));
        $this->operatingRule(key: 'analytics_require_consent', value: true);
        $this->assertSame([false, true], [$cookieIsHandedOutWith([]), $cookieIsHandedOutWith([PrivacyGate::CONSENT_COOKIE => 'accepted'])]);
        $this->operatingRule(key: 'analytics_enabled', value: false);
        $this->assertFalse($cookieIsHandedOutWith([PrivacyGate::CONSENT_COOKIE => 'accepted']));
    }

    /** The banner writes its cookie in the browser, as plain text. Taken for an encrypted one it was thrown away on its way in, so consent never arrived. */
    public function test_the_consent_a_visitor_gave_in_the_browser_arrives(): void
    {
        $request = Request::create('/', 'GET', cookies: [PrivacyGate::CONSENT_COOKIE => 'accepted']);
        $arrived = null;

        app(EncryptCookies::class)->handle($request, function (Request $request) use (&$arrived): Response {
            $arrived = $request->cookie(PrivacyGate::CONSENT_COOKIE);

            return new Response();
        });

        $this->assertSame('accepted', $arrived);
    }

    public function test_the_page_is_told_whether_to_load_the_script_that_measures(): void
    {
        foreach ([false, true] as $measured) {
            config(['analytics.enabled' => !$measured]);
            $this->operatingRule(key: 'analytics_enabled', value: $measured);
            app(RecordAnalytics::class)->handle($this->request(server: []), static fn (): Response => new Response());

            $this->assertSame($measured, config('analytics.enabled'));
        }
    }

    public function test_two_addresses_of_one_network_are_one_only_while_the_address_is_masked(): void
    {
        foreach ([[true, 1], [false, 2]] as [$masked, $different]) {
            DB::table('analytics_sessions')->delete();
            $this->operatingRule(key: 'analytics_mask_ip', value: $masked);
            $this->visit(server: ['REMOTE_ADDR' => '203.0.113.9'], visitor: 'one');
            $this->visit(server: ['REMOTE_ADDR' => '203.0.113.77'], visitor: 'two');

            $this->assertCount($different, DB::table('analytics_sessions')->pluck('ip_hash')->unique());
        }
    }

    public function test_the_country_of_a_visit_is_kept_only_where_the_operator_lets_it_be(): void
    {
        config(['services.visitor_country.header' => 'CF-IPCountry']);

        foreach ([[true, 'KW'], [false, null]] as [$kept, $country]) {
            DB::table('analytics_sessions')->delete();
            $this->operatingRule(key: 'analytics_store_country', value: $kept);
            $this->visit(server: ['HTTP_CF_IPCOUNTRY' => 'kw']);

            $this->assertSame($country, DB::table('analytics_sessions')->value('country'));
        }
    }

    public function test_a_header_left_blank_for_the_analytics_is_the_one_the_shop_reads_elsewhere(): void
    {
        foreach ([['', 'CF-IPCountry'], ['X-Country', 'X-Country']] as [$written, $read]) {
            config(['analytics.privacy.country_header' => $written, 'services.visitor_country.header' => 'CF-IPCountry']);

            $this->assertSame($read, app(AnalyticsPolicy::class)->countryHeader());
        }
    }

    public function test_a_pause_longer_than_the_operators_minutes_begins_a_new_visit(): void
    {
        foreach ([[30, 1], [10, 2]] as [$minutes, $visits]) {
            DB::table('analytics_sessions')->delete();
            $this->operatingRule(key: 'analytics_session_gap_minutes', value: $minutes);
            $this->visit();
            $this->travel(20)->minutes();
            $this->visit();

            $this->assertSame($visits, DB::table('analytics_sessions')->count(), "{$minutes} minutes");
        }
    }

    public function test_a_visit_counts_as_engaged_after_the_operators_seconds(): void
    {
        foreach ([[10, 1], [60, 0]] as [$seconds, $engaged]) {
            DB::table('analytics_sessions')->delete();
            $this->operatingRule(key: 'analytics_engaged_after_seconds', value: $seconds);
            $this->context(server: [])->sessionId($this->request(server: []));
            $this->travel(20)->seconds();
            $this->context(server: [])->sessionId($this->request(server: []));

            $this->assertSame($engaged, (int) DB::table('analytics_sessions')->value('is_engaged'), "{$seconds} seconds");
        }
    }

    #[DataProvider('visitsLeftOut')]
    public function test_the_reports_leave_out_whom_the_operator_leaves_out(string $rule, string $mark): void
    {
        foreach ([[true, 1], [false, 2]] as [$leftOut, $counted]) {
            foreach (['analytics_sessions', 'analytics_daily'] as $table) {
                DB::table($table)->delete();
            }
            $visit = ['visitor_id' => 'a', 'started_at' => now(), 'last_activity_at' => now(), 'pageviews' => 1, 'events' => 1, 'is_bot' => 0, 'is_internal' => 0, 'is_new_visitor' => 1, 'is_bounce' => 1, 'is_engaged' => 0, 'duration_seconds' => 1, 'cart_adds' => 0, 'checkouts' => 0, 'orders' => 0, 'revenue' => 0];
            DB::table('analytics_sessions')->insert([$visit, [$mark => 1, 'visitor_id' => 'b'] + $visit]);

            $this->operatingRule(key: $rule, value: $leftOut);
            $this->artisan('analytics:rollup')->assertSuccessful();

            $this->assertSame($counted, (int) DB::table('analytics_daily')->where('dimension', 'totals')->value('sessions'));
        }
    }

    public static function visitsLeftOut(): array
    {
        return ['the bots' => ['analytics_exclude_bots', 'is_bot'], 'the staff' => ['analytics_exclude_internal', 'is_internal']];
    }

    #[DataProvider('whatIsForgotten')]
    public function test_what_is_older_than_the_operators_days_is_forgotten(string $rule, string $table, string $moment): void
    {
        foreach ([[60, 1], [30, 0]] as [$days, $left]) {
            DB::table($table)->delete();
            DB::table($table)->insert([$moment => now()->subDays(45)]);

            $this->operatingRule(key: $rule, value: $days);
            $this->artisan('analytics:rollup', ['--prune' => true])->assertSuccessful();

            $this->assertSame($left, DB::table($table)->where($moment, '<', now()->subDays(40))->count(), "{$days} days");
        }
    }

    public static function whatIsForgotten(): array
    {
        return [
            'the events' => ['analytics_retention_event_days', 'analytics_events', 'occurred_at'],
            'the visits' => ['analytics_retention_session_days', 'analytics_sessions', 'started_at'],
            'the days' => ['analytics_retention_daily_days', 'analytics_daily', 'date'],
        ];
    }

    public function test_the_settings_page_tells_the_rules_that_are_in_force(): void
    {
        $facts = fn (): string => strip_tags((string) preg_replace('#^.*?(?=what_is_collected|What is collected)#s', '', view('admin-views.analytics.sections.settings', [
            'data' => ['fields' => [], 'values' => app(AnalyticsPolicy::class)->all(), 'country_header' => app(AnalyticsPolicy::class)->countryHeader()],
        ])->render()));

        $asShipped = $facts();
        $this->assertStringContainsString(translate('masked_to_the_network_then_hashed'), $asShipped);
        $this->assertStringContainsString(translate('raw_events') . '90', $asShipped);
        $this->assertStringContainsString(translate('not_required'), $asShipped);

        config(['services.visitor_country.header' => 'CF-IPCountry']);
        foreach (['analytics_mask_ip' => 0, 'analytics_retention_event_days' => 21, 'analytics_require_consent' => 1, 'analytics_store_country' => 1, 'analytics_session_gap_minutes' => 17] as $rule => $value) {
            $this->operatingRule(key: $rule, value: $value);
        }
        $changed = $facts();
        $this->assertStringContainsString(translate('hashed_only'), $changed);
        $this->assertStringContainsString(translate('raw_events') . '21', $changed);
        $this->assertStringContainsString(strtr(translate('after_:time_without_a_move'), [':time' => countOf(of: 'minute', count: 17)]), $changed);
        $this->assertStringContainsString(translate('required_before_anything_is_recorded'), $changed);
        $this->assertStringContainsString('CF-IPCountry', $changed);
        $this->assertStringNotContainsString("config('analytics", (string) file_get_contents(resource_path('views/admin-views/analytics/sections/settings.blade.php')));
    }

    /** @return list<int> how many visits stand in the books after one page was asked for under each value */
    private function visitsMeasuredWith(string $rule, array $values, array $headers = [], array $cookies = []): array
    {
        $measured = [];
        foreach ($values as $value) {
            DB::table('analytics_sessions')->delete();
            $this->operatingRule(key: $rule, value: $value);
            $this->visit(server: $headers, cookies: $cookies);
            $measured[] = DB::table('analytics_sessions')->count();
        }

        return $measured;
    }

    private function visit(array $server = [], array $cookies = [], string $visitor = self::VISITOR): void
    {
        foreach ([VisitorContext::class, PrivacyGate::class, EventRecorder::class, Analytics::class] as $ofOneRequest) {
            $this->app->forgetInstance($ofOneRequest);
        }
        $request = $this->request(server: $server, cookies: $cookies, visitor: $visitor);
        $page = (new Response('<html></html>'))->header('Content-Type', 'text/html; charset=UTF-8');
        $middleware = $this->app->make(RecordAnalytics::class);
        $middleware->handle($request, static fn (): Response => $page);
        $middleware->terminate($request, $page);
    }

    private function context(array $server): VisitorContext
    {
        $this->app->forgetInstance(VisitorContext::class);

        return $this->app->make(VisitorContext::class);
    }

    private function request(array $server, array $cookies = [], string $visitor = self::VISITOR): Request
    {
        $request = Request::create('/', 'GET', [], $cookies + [TelemetryRecorder::VISITOR_COOKIE => $visitor], [], $server + ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36', 'HTTP_ACCEPT' => 'text/html']);
        $this->app->instance('request', $request);

        return $request;
    }
}
