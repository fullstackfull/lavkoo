<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Collectors\CollectorRegistry;
use App\Services\Monitoring\Ingest\MetricSink;
use App\Services\Monitoring\Metric;
use App\Services\Monitoring\Support\Clock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Support\BuildsMonitoringStore;
use Tests\TestCase;

/** What `monitoring:flush`, `monitoring:rollup`, `monitoring:rollup --prune` and `monitoring:evaluate` write down when the clock runs them. */
class TheMonitoringCommandsKeepWhatHappenedTest extends TestCase
{
    use BuildsMonitoringStore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-20 10:30:10'));
        $this->buildMonitoringStore();
    }

    protected function tearDown(): void
    {
        $this->dropMonitoringStore();
        parent::tearDown();
    }

    public function test_the_minutes_kept_in_memory_are_written_down_with_a_reading_of_every_gauge(): void
    {
        $minute = intdiv(now()->subMinutes(2)->timestamp, 60) * 60;
        $sink = Mockery::mock(MetricSink::class);
        $sink->shouldReceive('isBuffered')->andReturn(true);
        $sink->shouldReceive('driver')->andReturn(MetricSink::DRIVER_REDIS);
        $sink->shouldReceive('drainCompletedMinutes')->once()->andReturn([$minute => ['req|web|GET|/checkout' => ['hits' => 3, 'errors' => 1, 'dur_sum' => 900, 'dur:min' => 100, 'dur:max' => 500]]]);
        $this->app->instance(MetricSink::class, $sink);
        $collectors = Mockery::mock(CollectorRegistry::class);
        $collectors->shouldReceive('gauges')->andReturn(['disk.used_percent@/' => Metric::of(71.5, 'a disk')]);
        $this->app->instance(CollectorRegistry::class, $collectors);

        $this->artisan('monitoring:flush')->expectsOutputToContain('Flushed 1 bucket(s) across 1 minute(s) via redis; sampled 1 gauge(s).')->assertSuccessful();

        $request = DB::table('monitoring_request_buckets')->sole();
        $this->assertSame(['minute', Clock::minuteAt($minute), '/checkout', 3, 1, 900, 500], [$request->resolution, $request->bucket_at, $request->route, (int) $request->hits, (int) $request->errors, (int) $request->duration_sum_ms, (int) $request->duration_max_ms]);
        $gauge = DB::table('monitoring_series')->sole();
        $this->assertSame(['disk.used_percent', '/', 71.5], [$gauge->metric, $gauge->label, (float) $gauge->value_last]);
    }

    public function test_the_minutes_of_an_hour_become_the_hour_and_the_day_and_a_second_run_counts_none_of_them_twice(): void
    {
        foreach (['2026-12-20 09:05:00' => 2, '2026-12-20 09:40:00' => 5, '2026-12-20 10:10:00' => 1] as $moment => $hits) {
            $this->requests(resolution: 'minute', at: $moment, hits: $hits);
        }

        foreach (['the first run', 'the second run'] as $run) {
            $this->artisan('monitoring:rollup')->assertSuccessful();

            $this->assertSame(
                ['2026-12-20 09:00:00' => 7, '2026-12-20 10:00:00' => 1],
                DB::table('monitoring_request_buckets')->where('resolution', 'hour')->orderBy('bucket_at')->pluck('hits', 'bucket_at')->map(static fn ($hits): int => (int) $hits)->all(),
                $run,
            );
            $this->assertSame([8], DB::table('monitoring_request_buckets')->where('resolution', 'day')->pluck('hits')->map(static fn ($hits): int => (int) $hits)->all(), $run);
        }
        $this->assertSame(3, DB::table('monitoring_request_buckets')->where('resolution', 'minute')->count(), 'without --prune nothing is forgotten');
    }

    public function test_the_nightly_run_forgets_what_is_older_than_its_lifetime_and_keeps_an_incident_nobody_resolved(): void
    {
        $this->requests(resolution: 'minute', at: now()->subDays(30)->toDateTimeString(), hits: 1);
        $this->requests(resolution: 'minute', at: now()->subHour()->toDateTimeString(), hits: 1);
        $this->requests(resolution: 'day', at: now()->subDays(30)->startOfDay()->toDateTimeString(), hits: 1);
        foreach (['old and closed' => now()->subDays(499), 'old and open' => null] as $title => $resolvedAt) {
            DB::table('monitoring_incidents')->insert(['reference' => substr(md5($title), 0, 10), 'title' => $title, 'started_at' => now()->subDays(500), 'resolved_at' => $resolvedAt]);
        }

        $this->artisan('monitoring:rollup', ['--prune' => true])->expectsOutputToContain('Pruned 2 row(s) past retention.')->assertSuccessful();

        $this->assertSame([now()->subHour()->toDateTimeString()], DB::table('monitoring_request_buckets')->where('resolution', 'minute')->pluck('bucket_at')->all());
        $this->assertTrue(DB::table('monitoring_request_buckets')->where('resolution', 'day')->where('bucket_at', now()->subDays(30)->startOfDay()->toDateTimeString())->exists(), 'a day is kept longer than a minute');
        $this->assertSame(['old and open'], DB::table('monitoring_incidents')->pluck('title')->all());
    }

    public function test_a_figure_past_its_line_becomes_an_incident_once_it_has_held_and_ends_when_the_figure_comes_back(): void
    {
        DB::table('monitoring_settings')->insert(['key' => 'alert_rules_seeded', 'value' => '1', 'type' => 'boolean']);
        DB::table('monitoring_alert_rules')->insert(['key' => 'disk-full', 'name' => 'Disk is filling', 'metric' => 'disk.used_percent', 'operator' => '>', 'warning_threshold' => 80, 'critical_threshold' => 95, 'for_seconds' => 120, 'recovery_threshold' => 75]);

        $this->reading(97);
        $this->artisan('monitoring:evaluate')->assertSuccessful();
        $this->assertSame('pending', $this->stateOfTheRule());
        $this->assertSame(0, DB::table('monitoring_incidents')->count(), 'one bad minute is not an incident');

        foreach ([1, 2] as $ignored) {
            $this->travel(1)->minutes();
            $this->reading(97);
        }
        $this->artisan('monitoring:evaluate')->assertSuccessful();
        $this->assertSame('critical', $this->stateOfTheRule());
        $this->assertSame(1, DB::table('monitoring_incidents')->whereNull('resolved_at')->count());

        $this->travel(5)->minutes();
        $this->reading(40);
        $this->artisan('monitoring:evaluate')->assertSuccessful();
        $this->assertSame('ok', $this->stateOfTheRule());
        $this->assertSame(['critical', 'success'], DB::table('monitoring_events')->where('type', 'alert')->orderBy('id')->pluck('severity')->all());
    }

    public function test_a_host_that_was_never_given_rules_is_given_the_shipped_ones_by_the_first_run_of_the_clock(): void
    {
        $this->artisan('monitoring:evaluate')->assertSuccessful();

        $rules = DB::table('monitoring_alert_rules')->count();
        $this->assertGreaterThan(0, $rules);
        DB::table('monitoring_alert_rules')->delete();
        $this->artisan('monitoring:evaluate')->assertSuccessful();
        $this->assertSame(0, DB::table('monitoring_alert_rules')->count(), 'rules an operator deleted are not put back');
    }

    private function requests(string $resolution, string $at, int $hits): void
    {
        DB::table('monitoring_request_buckets')->insert(['resolution' => $resolution, 'bucket_at' => $at, 'route' => '/checkout', 'hits' => $hits, 'duration_sum_ms' => $hits * 100, 'duration_buckets' => '[]']);
    }

    private function reading(float $value): void
    {
        DB::table('monitoring_series')->insert(['resolution' => 'minute', 'bucket_at' => now()->startOfMinute(), 'metric' => 'disk.used_percent', 'label' => '/', 'samples' => 1, 'value_sum' => $value, 'value_last' => $value]);
    }

    private function stateOfTheRule(): string
    {
        return DB::table('monitoring_alert_states')->where('rule_key', 'disk-full')->value('state');
    }
}
