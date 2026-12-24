<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PlatformAdmin\PlatformAdminTestCase;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Concurrency\PlatformAlertPushOperations;
use Tests\Support\SeedsPlatformMarketData;

/**
 * Two runs of the task that tells the operators' phones of an alert, at the same moment, against a real engine: each alert is told by one of them.
 *
 * The clock does not start a run while the last one works, and an operator at a console may. The first run is held at the two moments at which a second one
 * could still take an alert for one nobody was told of: once it has read what was told, and while its first push is on its way. It is held there until the
 * second run is over, so what the second one did is what the first one finds, however busy the machine is.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so there is nobody to race.
 */
class PlatformAlertPushConcurrencyTest extends PlatformAdminTestCase
{
    use SeedsPlatformMarketData;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two runs cannot race.');
        }

        $this->seedMarketScenario();
    }

    /** @return array<string, array{0: string}> */
    public static function whereTheFirstRunIsHeld(): array
    {
        return ['once it has read what was told' => ['reading'], 'while its first push is on its way' => ['sending']];
    }

    #[DataProvider('whereTheFirstRunIsHeld')]
    public function test_two_runs_at_once_tell_each_alert_once_between_them(string $heldAt): void
    {
        $reports = ConcurrentRunner::run('platform_admin.push_alerts', [
            ['now' => '2026-11-17 12:00:00', 'held_at' => $heldAt],
            ['now' => '2026-11-17 12:00:00', 'after' => PlatformAlertPushOperations::FIRST_IS_HELD],
        ]);

        $this->assertSame([true, true], array_column($reports, 'ok'), (string) json_encode($reports));
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
        $this->assertSame([0, 0], array_map(static fn (array $report): int => $report['result']['exit'], $reports));

        $told = array_merge(...array_map(static fn (array $report): array => $report['result']['told'], $reports));
        sort($told);
        $this->assertSame(['lavkoo_pa_kw stock_zero', 'lavkoo_pa_sa stock_zero'], $told);
        $this->assertSame(2, DB::table('platform_alert_pushes')->whereNull('ended_at')->whereNotNull('pushed_at')->count());
    }
}
