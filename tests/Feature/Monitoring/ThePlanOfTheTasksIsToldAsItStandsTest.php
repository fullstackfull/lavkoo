<?php

namespace Tests\Feature\Monitoring;

use App\Console\ScheduleDefinition;
use App\Services\Monitoring\Collectors\SchedulerCollector;
use App\Services\Monitoring\ScheduleInWords;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

/** The scheduler page says when a task runs and what it missed: a task of every five minutes that stood still for hours was called "a little late", because it is always due a moment ago. */
class ThePlanOfTheTasksIsToldAsItStandsTest extends TestCase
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

    private function statusOf(string $expression, string $lastRun, string $status = 'success'): string
    {
        $now = Carbon::parse('2026-03-10 14:02:00', config('app.timezone'));
        $collector = app(SchedulerCollector::class);
        $due = (new ReflectionMethod($collector, 'previousDueAt'))->invoke($collector, $expression, $now);

        return (new ReflectionMethod($collector, 'statusOf'))->invoke($collector, (object) ['status' => $status, 'started_at' => $lastRun], $due, $now, $expression);
    }

    public function test_a_task_that_stood_still_for_hours_missed_its_time_however_often_it_is_due(): void
    {
        $utc = fn (string $time): string => Carbon::parse('2026-03-10 ' . $time, config('app.timezone'))->utc()->toDateTimeString();

        $this->assertSame('missed', $this->statusOf(expression: '*/5 * * * *', lastRun: $utc('03:00:00')));
        $this->assertSame('missed', $this->statusOf(expression: '* * * * *', lastRun: $utc('03:00:00')));
        $this->assertSame('late', $this->statusOf(expression: '*/5 * * * *', lastRun: $utc('13:50:10')));
        $this->assertSame('healthy', $this->statusOf(expression: '*/5 * * * *', lastRun: $utc('14:00:05')));
        $this->assertSame('healthy', $this->statusOf(expression: '0 2 * * *', lastRun: $utc('02:00:03')));
        $this->assertSame('failed', $this->statusOf(expression: '0 2 * * *', lastRun: $utc('02:00:03'), status: 'failed'));
    }

    /** @return array<string, array{0: string, 1: array{0: string, 1: list<int>}|null}> */
    public static function expressions(): array
    {
        return [
            'every minute is the pulse' => ['* * * * *', [ScheduleInWords::PULSE, []]],
            'every five minutes from the second on' => ['2-59/5 * * * *', [ScheduleInWords::PULSE, []]],
            'every quarter of an hour' => ['*/15 * * * *', [ScheduleInWords::HOUR, [0, 15, 30, 45]]],
            'every hour at a minute' => ['22 * * * *', [ScheduleInWords::HOUR, [22]]],
            'every four hours' => ['0 */4 * * *', [ScheduleInWords::DAY, [0, 240, 480, 720, 960, 1200]]],
            'every day' => ['50 3 * * *', [ScheduleInWords::DAY, [230]]],
            'every week' => ['30 3 * * 0', [ScheduleInWords::DAY, [210]]],
            'a list of hours is not drawn' => ['0 1,5 * * *', null],
            'no expression at all' => ['', null],
        ];
    }

    #[DataProvider('expressions')]
    public function test_every_task_stands_on_its_minute_of_the_clock(string $expression, ?array $place): void
    {
        $this->assertSame($place, ScheduleInWords::place(expression: $expression));
    }

    public function test_the_time_is_said_in_words_or_not_at_all(): void
    {
        foreach (['*/5 * * * *', '* * * * *', '12 * * * *', '0 */4 * * *', '50 3 * * *', '30 3 * * 0', '0 6 1 * *'] as $expression) {
            $said = ScheduleInWords::when(expression: $expression);
            $this->assertNotEmpty($said);
            $this->assertStringNotContainsString(':time', $said);
            $this->assertStringNotContainsString(':at', $said);
            $this->assertStringNotContainsString('*', $said);
        }

        $this->assertStringContainsString('03:50', ScheduleInWords::when(expression: '50 3 * * *'));
        $this->assertNull(ScheduleInWords::when(expression: '0 1,5 * * *'));
        $this->assertNull(ScheduleInWords::name(task: 'a:task-nobody-named'));
    }

    public function test_the_audit_trail_and_the_visitors_are_looked_after_once_a_night(): void
    {
        ScheduleDefinition::define(schedule: $schedule = new Schedule());

        foreach (['gcc:audit:verify' => '20 3 * * *', 'gcc:guests:forget' => '35 3 * * *'] as $task => $hour) {
            $found = array_values(array_filter($schedule->events(), static fn (Event $event): bool => str_ends_with((string) $event->command, $task)));

            $this->assertArrayHasKey($task, Artisan::all());
            $this->assertCount(1, $found, $task);
            $this->assertSame($hour, $found[0]->expression);
            $this->assertTrue($found[0]->withoutOverlapping);
            $this->assertNotNull(ScheduleInWords::name(task: $task));
        }
    }
}
