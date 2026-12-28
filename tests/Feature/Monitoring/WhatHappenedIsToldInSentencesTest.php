<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Alerting\AlertEvaluator;
use App\Services\Monitoring\AlarmsInWords;
use App\Services\Monitoring\EventsInWords;
use App\Services\Monitoring\InWords;
use App\Services\Monitoring\Panels\BackupsPanel;
use App\Services\Monitoring\Panels\DeploymentsPanel;
use App\Services\Monitoring\Support\StripOfTime;
use App\Services\Monitoring\Support\WallOfDays;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClassConstant;
use ReflectionMethod;
use Tests\TestCase;

/** The diary of the monitoring keeps English titles; the panel tells them as sentences, and a day nobody looked at is no good day. */
class WhatHappenedIsToldInSentencesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        clearWebConfigCacheKeys();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_settings');
        clearWebConfigCacheKeys();
        parent::tearDown();
    }

    public function test_the_title_of_an_incident_is_freed_of_what_was_piled_on_it(): void
    {
        $this->assertSame([translate('alarm_the_processor_is_overrun'), 'critical'], AlarmsInWords::title(title: '3 signals: 2 signals: CPU is saturated — critical'));
        $this->assertSame(['Test bell', null], AlarmsInWords::title(title: 'Test bell'), 'a name somebody gave stays as it was given');
    }

    public function test_a_rule_that_came_with_the_shop_says_in_the_language_of_the_reader_what_it_is_for(): void
    {
        $shipped = (new ReflectionMethod(AlertEvaluator::class, 'defaultRules'))->invoke(app(AlertEvaluator::class), []);
        $this->assertNotEmpty($shipped);
        foreach ($shipped as $rule) {
            $this->assertNotSame($rule['description'], AlarmsInWords::about(description: $rule['description']), $rule['key'] . ' has no sentence of its own');
            $this->assertArrayHasKey($rule['name'], (new ReflectionClassConstant(AlarmsInWords::class, 'NAMES'))->getValue(), $rule['key'] . ' has no name of its own');
        }

        $this->assertSame('Test: ask the host first', AlarmsInWords::about(description: 'Test: ask the host first'), 'what somebody wrote stays as it was written');
        $this->assertNull(AlarmsInWords::about(description: null));
    }

    public function test_one_and_two_are_said_with_a_word_and_never_with_a_bare_figure(): void
    {
        session()->put('local', 'sa');
        $this->assertSame(['مرة واحدة', 'مرتين', countOf(of: 'time', count: 3)], array_map(static fn (int $count): string => InWords::counted(of: 'time', count: $count), [1, 2, 3]));
        $this->assertSame("ساعة\u{00A0}واحدة", InWords::counted(of: 'hour', count: 1));
    }

    public function test_a_stretch_of_time_is_said_as_people_say_it(): void
    {
        $this->assertSame(translate('in_the_last_hour'), InWords::lately(range: '1h'));
        $this->assertSame(strtr(translate('in_the_last_:time'), [':time' => InWords::counted(of: 'day', count: 7)]), InWords::lately(range: '7d'));
    }

    /** A copy is taken once a day: with the last hour chosen the good one of yesterday still stands on the shelf, and is counted for that hour by nobody. */
    #[DataProvider('shelves')]
    public function test_the_last_copies_and_versions_stand_there_however_short_the_time_is(string $table, string $panel, string $list, array $row): void
    {
        config(['monitoring.connection' => config('database.default')]);
        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            foreach (['kind', 'status', 'destination', 'release', 'commit_sha', 'branch', 'environment', 'deployed_by', 'notes', 'error', 'restore_test_result', 'before_metrics', 'after_metrics'] as $text) {
                $blueprint->string($text)->nullable();
            }
            foreach (['size_bytes', 'duration_seconds', 'migrations_run'] as $number) {
                $blueprint->unsignedBigInteger($number)->nullable();
            }
            foreach (['started_at', 'finished_at', 'deployed_at', 'restore_tested_at'] as $moment) {
                $blueprint->timestamp($moment)->nullable();
            }
            $blueprint->timestamps();
        });
        DB::table($table)->insert($row + ['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);

        $shown = app($panel)->data('1h', Request::create('/'))[$list];

        Schema::drop($table);
        $this->assertCount(1, $shown['rows'], (string) ($shown['note'] ?? ''));
        $this->assertFalse($shown['rows'][0]['in_window']);
    }

    public static function shelves(): array
    {
        return [
            'a copy' => ['monitoring_backups', BackupsPanel::class, 'history', ['kind' => 'database', 'status' => 'success', 'started_at' => now()->subDays(3)]],
            'a version' => ['monitoring_deployments', DeploymentsPanel::class, 'releases', ['release' => '1.0.1', 'status' => 'success', 'deployed_at' => now()->subDays(3)]],
        ];
    }

    #[DataProvider('titles')]
    public function test_a_title_of_the_diary_becomes_a_sentence(string $title, string $sentence, string $name): void
    {
        $this->assertSame(strtr(translate($sentence), [':name' => $name]), EventsInWords::said(title: $title));
    }

    public static function titles(): array
    {
        return [
            'a closed incident' => ['Incident #7 resolved', 'incident_:name_was_closed_by_hand', '7'],
            'a new version' => ['Deployed 1.0.1', 'version_:name_was_put_in_place', '1.0.1'],
            'a bell' => ['Alert rule created: Test bell', 'a_bell_was_hung_:name', 'Test bell'],
            'a check' => ['Test stop is failing', 'a_check_does_not_succeed_:name', 'Test stop'],
        ];
    }

    public function test_what_somebody_wrote_by_hand_stays_as_it_was_written(): void
    {
        $this->assertSame('We moved to a larger server', EventsInWords::said(title: 'We moved to a larger server'));
    }

    public function test_a_day_nobody_looked_at_has_no_stone(): void
    {
        $this->assertSame(['none', 'broken', 'cracked', 'whole'], array_map(WallOfDays::stone(...), [null, 89.9, 98.9, 99.0]));
    }

    public function test_a_moment_stands_where_it_belongs_on_the_strip(): void
    {
        $strip = new StripOfTime(since: '2026-03-10 00:00:00', until: '2026-03-11 00:00:00');

        $this->assertSame([0.0, 25.0, 100.0], [$strip->at(moment: '2026-03-09 12:00:00'), $strip->at(moment: '2026-03-10 06:00:00'), $strip->at(moment: null)]);
        $this->assertSame(75.0, $strip->length(from: '2026-03-10 06:00:00', to: null), 'what has no end is still going on');
        $this->assertLessThanOrEqual(6, count($strip->marks()));
    }

    public function test_what_stands_under_an_event_of_a_rule_is_a_sentence_too(): void
    {
        app()->setLocale('sa');

        $this->assertStringContainsString('CPU over the red line', AlarmsInWords::about(description: 'First signal: CPU over the red line'));
        $this->assertStringNotContainsString('First signal', AlarmsInWords::about(description: 'First signal: CPU over the red line'));
        $this->assertDoesNotMatchRegularExpression('/server\.cpu|>/', AlarmsInWords::about(description: 'server.cpu.usage_pct > 90'));
        $this->assertStringContainsString('90', AlarmsInWords::about(description: 'server.cpu.usage_pct > 90'));
        $this->assertSame('What somebody wrote > by hand', AlarmsInWords::about(description: 'What somebody wrote > by hand'));
        $this->assertNull(AlarmsInWords::about(description: null));
    }
}
