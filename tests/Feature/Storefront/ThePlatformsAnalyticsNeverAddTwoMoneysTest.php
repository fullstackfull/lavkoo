<?php

namespace Tests\Feature\Storefront;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\Reporting\AnalyticsReporting;
use App\Services\Analytics\Reporting\TakingsByCurrency;
use App\Services\Analytics\Reporting\Window;
use App\Services\Marketplace\SellerMarketTotals;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The platform's own analytics pages, whose `revenue` was one sum of every order whatever money it was in (the platform's half of K-04.2).
 *
 * `analytics_daily`, `analytics_sessions`, `analytics_visitors` and `analytics_campaigns` each keep one `revenue` with no currency beside it, so a day that
 * sold in riyals and in dinars held a number that was neither. The rollup now also keeps what the day took in each currency, and a page prints a sum only of a
 * window that was in one. The counts are never withheld: a sale in Riyadh and one in Kuwait are two sales.
 */
class ThePlatformsAnalyticsNeverAddTwoMoneysTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use RestoresLanguageFiles;

    private const TABLES = ['analytics_events', 'analytics_daily', 'analytics_sessions', 'analytics_visitors', 'analytics_campaigns', 'analytics_health'];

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
        array_map(Schema::dropIfExists(...), self::TABLES);
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_a_shop_of_one_money_reads_what_it_always_read(): void
    {
        $this->aVisitThatBought(100.50, 'SAR', daysAgo: 1);
        $this->aVisitThatBought(49.50, null, daysAgo: 1);
        $this->rollUp(days: 2);

        $totals = $this->reporting()->totals($this->week());

        $this->assertSame(150.0, $totals['revenue']['value']);
        $this->assertSame(75.0, (float) $totals['average_order_value']['value']);
        $this->assertArrayNotHasKey('by_currency', $totals['revenue']);
        $this->assertSame(150.0, array_sum(array_column($this->reporting()->trend($this->week()), 'revenue')));
        $this->assertSame([150.0], array_column($this->reporting()->breakdown($this->week(), 'source')['rows'], 'revenue'));
        $this->assertTrue($this->reporting()->hasOnlyEverSoldInOneCurrency());
        $this->assertStringContainsString('150.00', $this->metric($totals['revenue']));
    }

    public function test_riyals_and_dinars_are_said_each_by_itself(): void
    {
        $this->aVisitThatBought(1100, 'SAR', daysAgo: 1);
        $this->aVisitThatBought(12.831, 'KWD', daysAgo: 1);
        $this->aVisitThatBought(0.335, 'KWD', daysAgo: 1);
        $this->rollUp(days: 2);

        $totals = $this->reporting()->totals($this->week());

        $this->assertNull($totals['revenue']['value']);
        $this->assertNull($totals['average_order_value']['value']);
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $totals['revenue']['refused_because']);
        $this->assertSame([['currency_code' => 'KWD', 'revenue' => 13.166], ['currency_code' => 'SAR', 'revenue' => 1100.0]], $totals['revenue']['by_currency']);
        $this->assertSame(3, $totals['orders']['value'], 'a count has no money in it and is not withheld');

        $trend = $this->reporting()->trend($this->week());
        $this->assertSame([null], array_values(array_unique(array_column($trend, 'revenue'))));
        $this->assertSame(3, array_sum(array_column($trend, 'orders')));
        $this->assertSame([null], array_column($this->reporting()->breakdown($this->week(), 'source')['rows'], 'revenue'));

        $printed = $this->metric($totals['revenue']);
        $this->assertStringContainsString('13.166 KWD', $printed);
        $this->assertStringContainsString('1,100.00 SAR', $printed);
        $this->assertStringNotContainsString('1,113', $printed);
    }

    /** Today is read from the events themselves, so the page does not wait for the rollup to find that a second money came in. */
    public function test_a_dinar_sale_of_this_morning_is_told_apart_before_it_is_rolled_up(): void
    {
        $this->aVisitThatBought(100, 'SAR', daysAgo: 1);
        $this->rollUp(days: 2);
        $this->aVisitThatBought(5, 'KWD', daysAgo: 0);

        $this->assertSame(
            [['currency_code' => 'KWD', 'revenue' => 5.0], ['currency_code' => 'SAR', 'revenue' => 100.0]],
            $this->reporting()->totals($this->week())['revenue']['by_currency'],
        );
    }

    /** The events are pruned long before the days are, and a rebuilt day keeps no currency it no longer sold in. */
    public function test_the_days_remember_the_money_after_the_events_are_gone(): void
    {
        $this->aVisitThatBought(100, 'SAR', daysAgo: 1);
        $this->aVisitThatBought(5, 'KWD', daysAgo: 1);
        $this->rollUp(days: 1, date: '2026-12-19');
        DB::table('analytics_events')->delete();

        $this->assertNull($this->reporting()->totals($this->week())['revenue']['value']);
        $this->assertFalse($this->reporting()->hasOnlyEverSoldInOneCurrency());

        $this->rollUp(days: 1, date: '2026-12-19');
        $this->assertSame(0, DB::table('analytics_daily')->where('dimension', TakingsByCurrency::DIMENSION)->where('revenue', '>', 0)->count());
    }

    /** A period of dinars is not compared with one of riyals: "+900%" would be the rate of exchange. */
    public function test_a_period_is_compared_only_with_one_in_the_same_money(): void
    {
        $this->aVisitThatBought(100, 'SAR', daysAgo: 10);
        $this->aVisitThatBought(5, 'KWD', daysAgo: 1);
        $this->rollUp(days: 12);

        $revenue = $this->reporting()->totals($this->week())['revenue'];

        $this->assertSame(5.0, $revenue['value']);
        $this->assertNull($revenue['change_pct']);
    }

    /** As the clock runs it at night: an order that arrived after yesterday was counted is counted, and what is past its lifetime goes. */
    public function test_the_nightly_run_counts_yesterday_again_and_forgets_the_events_that_are_too_old(): void
    {
        $this->aVisitThatBought(100, 'SAR', daysAgo: 1);
        $this->rollUp(days: 1, date: '2026-12-19');
        $this->aVisitThatBought(50, 'SAR', daysAgo: 1);
        $this->aVisitThatBought(7, 'SAR', daysAgo: 500);

        $this->artisan('analytics:rollup', ['--days' => 2, '--prune' => true])->assertSuccessful();

        $this->assertSame(150.0, $this->reporting()->totals($this->week())['revenue']['value']);
        $this->assertSame([2, 2], [DB::table('analytics_events')->count(), DB::table('analytics_sessions')->count()]);
    }

    private function reporting(): AnalyticsReporting
    {
        return app(AnalyticsReporting::class);
    }

    private function week(): Window
    {
        return Window::between('2026-12-14', '2026-12-20');
    }

    private function rollUp(int $days, string $date = '2026-12-20'): void
    {
        $this->assertSame(0, Artisan::call('analytics:rollup', ['--date' => $date, '--days' => $days]));
    }

    /** @param array<string, mixed> $metric */
    private function metric(array $metric): string
    {
        return view('admin-views.analytics.sections._metric', ['label' => 'revenue', 'metric' => $metric, 'format' => 'money'])->render();
    }

    private function aVisitThatBought(float $amount, ?string $currency, int $daysAgo): void
    {
        $sequence = DB::table('analytics_events')->count() + DB::table('analytics_sessions')->count() + 1;
        $at = now()->subDays($daysAgo)->toDateTimeString();
        $visit = ['visitor_id' => "visitor-{$sequence}", 'session_id' => "session-{$sequence}", 'is_bot' => 0, 'is_internal' => 0];

        DB::table('analytics_sessions')->insert($visit + ['started_at' => $at, 'last_seen_at' => $at, 'source' => 'direct', 'orders' => 1, 'revenue' => $amount]);
        DB::table('analytics_events')->insert($visit + [
            'name' => AnalyticsEvent::ORDER_PLACED, 'entity_type' => 'order', 'entity_id' => (string) $sequence, 'value' => $amount, 'currency' => $currency, 'occurred_at' => $at,
        ]);
    }

    /** The columns the rollup and the reading name. The real tables come with the platform's own database, which is not in the repository. */
    private function buildTheAnalyticsTables(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES);

        Schema::create('analytics_events', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 48);
            $table->string('visitor_id', 64)->nullable();
            $table->string('session_id', 64)->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->string('entity_type', 24)->nullable();
            $table->string('entity_id', 64)->nullable();
            $table->string('path')->nullable();
            $table->decimal('value', 24, 4)->nullable();
            $table->string('currency', 16)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->boolean('is_internal')->default(false);
            $table->dateTime('occurred_at');
        });
        Schema::create('analytics_sessions', static function (Blueprint $table): void {
            $table->id();
            $table->string('session_id', 64);
            $table->string('visitor_id', 64);
            $table->unsignedBigInteger('campaign_id')->nullable();
            foreach (['source', 'medium', 'campaign', 'device', 'device_type', 'os', 'browser', 'country', 'language', 'app_version', 'landing_path', 'attribution_basis', 'identity_basis', 'channel'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['is_new_visitor', 'is_bounce', 'is_engaged', 'is_bot', 'is_internal'] as $column) {
                $table->boolean($column)->default(false);
            }
            foreach (['pageviews', 'events', 'duration_seconds', 'cart_adds', 'checkouts', 'orders'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            $table->decimal('revenue', 24, 4)->default(0);
            $table->dateTime('started_at');
            $table->dateTime('last_seen_at')->nullable();
        });
        Schema::create('analytics_daily', static function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            $table->string('dimension', 32);
            $table->string('dimension_key', 191);
            foreach (['sessions', 'visitors', 'new_visitors', 'pageviews', 'events', 'bounces', 'engaged_sessions', 'duration_seconds', 'cart_adds', 'checkouts', 'orders'] as $column) {
                $table->unsignedInteger($column)->nullable();
            }
            $table->decimal('revenue', 24, 4)->default(0);
            $table->dateTime('computed_at')->nullable();
        });
        Schema::create('analytics_visitors', static function (Blueprint $table): void {
            $table->id();
            $table->string('visitor_id', 64);
            $table->decimal('revenue', 24, 4)->default(0);
        });
        Schema::create('analytics_campaigns', static function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('analytics_health', static function (Blueprint $table): void {
            $table->id();
            $table->string('signal', 48)->unique();
            $table->unsignedInteger('count')->default(0);
            $table->string('detail')->nullable();
            $table->dateTime('occurred_at')->nullable();
            $table->timestamps();
        });
    }
}
