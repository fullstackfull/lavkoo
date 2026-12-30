<?php

namespace App\Services\Payments;

use App\Services\Monitoring\Support\Clock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What the scheduler runs over the money, and how the last run of each ended: the page of the books shows it. Read from the runs the monitoring writes
 * down; where it writes nothing, a check is said never to have been seen and not to be well.
 */
final class ChecksOfTheMoney
{
    /** The scheduler runs it on the shop's own database, where it only reads. */
    public const ORDERS = 'orders:reconcile --allow-production-read-only --only-new';

    public const TAX_ROWS = 'orders:tax-rows-reconcile --only-new';

    /**
     * @return list<array{name: string, status: ?string, at: ?Carbon, said: ?string, open: ?array{at: Carbon, count: int, kinds: array<string, list<string>>}}> `status` is null where no run was seen;
     *     `open` is every difference the last run found, also the ones it did not warn of
     */
    public static function lastRuns(): array
    {
        return array_map(static function (string $command, string $name): array {
            $run = self::lastRunOf(command: $command);

            return [
                'name' => $name,
                'status' => $run?->status,
                'at' => $run === null ? null : Clock::display($run->started_at),
                'said' => trim((string) ($run?->output ?: $run?->error)) ?: null,
                'open' => DifferencesOfACheck::lastFoundBy(check: $command),
            ];
        }, array_keys(self::all()), self::all());
    }

    /** @return array<string, string> what each is called on the page, by its command */
    private static function all(): array
    {
        return [
            FollowsUpPayments::COMMAND => translate('payments_nobody_came_back_from_are_asked_about'),
            self::ORDERS => translate('orders_against_their_payments_and_refunds'),
            self::TAX_ROWS => translate('the_tax_of_an_order_against_its_lines'),
        ];
    }

    private static function lastRunOf(string $command): ?object
    {
        try {
            return DB::connection(config('monitoring.connection', 'monitoring'))->table('monitoring_scheduled_runs')
                ->where('task', $command)->orderByDesc('id')->first(['status', 'started_at', 'output', 'error']);
        } catch (Throwable) {
            return null;
        }
    }
}
