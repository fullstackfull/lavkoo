<?php

namespace App\Support;

use App\Jobs\Middleware\ServeInItsStorefront;
use App\Services\Monitoring\Support\Clock;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * What waits for the clock because the customer would wait for it otherwise.
 *
 * A shop on the `sync` driver has no worker, and {@see AfterTheAnswer} only helps where the server can close the answer before the process goes on.
 * Without either, slow work is kept in the shop's own `jobs` table and done by a task that wakes every minute. Where that task does not run, which
 * the monitoring knows from its last run, nothing is left for it: the work is done at once, as before.
 */
final class WorkForTheClock
{
    /** The two tasks of every minute that take it up: one what is kept here, the other the parcels, which stand in a table of their own. */
    public const TAKES_UP_WHAT_IS_KEPT = 'seller:run-stuck-bulk-jobs';

    public const SENDS_THE_PARCELS = 'fulfillment:recover';

    private const CONNECTION = 'database';

    private const QUEUE = 'after-the-answer';

    /** Longer than one turn of the clock and shorter than the ten minutes its lock lasts. */
    private const SECONDS_OF_ONE_PASS = 45;

    /** What of a visitor's session a message is written with. */
    private const READER = ['local', 'direction', 'currency_code', 'currency_symbol', 'currency_exchange_rate'];

    /** The customer waits for whatever this request still does, and somebody comes within the minute who can do it instead. */
    public static function isExpected(string $task = self::TAKES_UP_WHAT_IS_KEPT): bool
    {
        return self::hasNoWorker() && AfterTheAnswer::isWhereSomebodyWaits() && !AfterTheAnswer::canCloseTheAnswerFirst() && self::isRunning(task: $task);
    }

    public static function hasNoWorker(): bool
    {
        return config('queue.connections.' . config('queue.default') . '.driver') === 'sync';
    }

    /** Read from what the task itself wrote down. No record, or none that can be read, is a clock nobody may rely on. */
    public static function isRunning(string $task = self::TAKES_UP_WHAT_IS_KEPT): bool
    {
        try {
            return DB::connection(config('monitoring.connection', 'monitoring'))->table('monitoring_scheduled_runs')
                ->where('task', $task)->where('status', 'success')
                ->where('started_at', '>=', Clock::now()->subMinutes((int) config('monitoring.thresholds.scheduler_late_minutes', 10)))
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }

    /** Keeps the work for the clock, or does it here where it cannot be kept. */
    public static function leave(Closure $work): void
    {
        $country = ServeInItsStorefront::countryOfTheDispatchingProcess();
        $reader = ['local' => getDefaultLanguage()] + Arr::only(session()->all(), self::READER);

        try {
            DB::connection()->transaction(static function () use ($work, $country, $reader): void {
                dispatch(static fn () => self::doAs(country: $country, reader: $reader, work: $work))->onConnection(self::CONNECTION)->onQueue(self::QUEUE);
            });
        } catch (Throwable $failure) {
            report($failure);
            AfterTheAnswer::run($work);
        }
    }

    /** What the clock does with it. Each piece is tried once: what failed stands among the failed work of the monitoring, and a letter is not sent twice. */
    public static function doWhatWaits(Command $clock): void
    {
        if ((self::waiting()['count'] ?? 0) === 0) {
            return;
        }

        Artisan::call('queue:work', [
            'connection' => self::CONNECTION, '--queue' => self::QUEUE, '--stop-when-empty' => true, '--tries' => 1, '--max-time' => self::SECONDS_OF_ONE_PASS,
        ], $clock->getOutput());
    }

    /** @return array{count: int, oldest_seconds: int|null}|null null where nothing can be kept */
    public static function waiting(): ?array
    {
        try {
            $kept = Schema::hasTable('jobs') ? DB::table('jobs')->where('queue', self::QUEUE)->selectRaw('COUNT(*) as pieces, MIN(created_at) as since')->first() : null;
        } catch (Throwable) {
            return null;
        }

        return $kept === null ? null : ['count' => (int) $kept->pieces, 'oldest_seconds' => $kept->since === null ? null : max(0, now()->getTimestamp() - (int) $kept->since)];
    }

    /** In the market, the language and the money of whoever placed the order, and everything put back for the next piece. */
    private static function doAs(?string $country, array $reader, Closure $work): void
    {
        $locale = App::getLocale();
        $before = Arr::only(session()->all(), self::READER);

        (new ServeInItsStorefront(country: $country))->handle(job: new \stdClass(), next: static function () use ($reader, $work, $locale, $before): void {
            session()->forget(self::READER);
            session()->put($reader);
            App::setLocale($reader['local']);

            try {
                $work();
            } finally {
                App::setLocale($locale);
                session()->forget(self::READER);
                session()->put($before);
            }
        });
    }
}
