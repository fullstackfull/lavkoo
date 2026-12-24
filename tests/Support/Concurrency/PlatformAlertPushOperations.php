<?php

namespace Tests\Support\Concurrency;

use App\Services\PlatformAdmin\PlatformAdminPushTransport;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\RecordingPushTransport;

/**
 * What a worker process does in the races over the task that tells the operators' phones of an alert
 * (tests/Feature/Concurrency/PlatformAlertPushConcurrencyTest.php).
 */
final class PlatformAlertPushOperations
{
    public const FIRST_IS_HELD = 'the-first-run-is-held';

    public const SECOND_IS_OVER = 'the-second-run-is-over';

    /** Longer than a run takes on a busy machine. It is a limit and not a wait: the first run goes on the moment the second one is over. */
    private const A_WHOLE_RUN_SECONDS = 90.0;

    /**
     * One run of the scheduled command, as the clock starts it, with a push service that records and speaks to nobody.
     *
     * @param array{now: string, held_at?: 'reading'|'sending', after?: string} $args `held_at` holds this process once it has read what was told, or while its
     *                                                                                first push is on its way, until the other run is over
     *
     * @return array{exit: int, told: list<string>}
     */
    public static function run(array $args): array
    {
        Carbon::setTestNow($args['now']);
        config([
            'gcc.platform_admin.enabled' => true,
            'gcc.platform_admin.alerts.push' => ['enabled' => true, 'severities' => 'warning,critical', 'project' => 'the-project-the-owner-named'],
            'gcc.platform_admin.alerts.zero_stock_warning_count' => 1,
        ]);
        $push = new RecordingPushTransport();
        app()->instance(PlatformAdminPushTransport::class, $push);
        self::hold(push: $push, at: $args['held_at'] ?? null);

        if (isset($args['after'])) {
            Rendezvous::waitFor((string) $args['after']);
        }

        $exit = Artisan::call('gcc:platform-admin:alerts:push');

        if (isset($args['after'])) {
            Rendezvous::mark(self::SECOND_IS_OVER);
        }

        return ['exit' => $exit, 'told' => array_map(static fn (array $sent): string => "{$sent['topic']} {$sent['payload']['code']}", $push->sent)];
    }

    private static function hold(RecordingPushTransport $push, ?string $at): void
    {
        $held = false;
        $holdOnce = static function () use (&$held): void {
            if (!$held) {
                $held = true;
                Rendezvous::mark(self::FIRST_IS_HELD);
                Rendezvous::waitFor(self::SECOND_IS_OVER, seconds: self::A_WHOLE_RUN_SECONDS);
            }
        };

        if ($at === 'sending') {
            $push->whileSending = $holdOnce;
        }

        if ($at === 'reading') {
            DB::listen(static function (QueryExecuted $query) use ($holdOnce): void {
                if (str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from `platform_alert_pushes`')) {
                    $holdOnce();
                }
            });
        }
    }
}
