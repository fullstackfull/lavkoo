<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\PaymentThatKeptNoBasket;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks the provider about everything that was sent to it and never answered, and finishes what a stopped process left half done (D2-09).
 *
 * Three things are written down before they are sent, so that a lost answer leaves a row and not a question nobody can ask: the start of a
 * payment (a `created` attempt with its own identifier), an authorisation the customer never came back from, and a capture, a cancel or a
 * refund (a `requested` operation that goes on holding its amount). And a release is two marks, so one that stopped between them is a row
 * too. This reads the four, asks, and hands each answer to the service that would have had it in time -- nothing here decides what an
 * answer means.
 *
 * A row is left alone until it has been quiet for `minimum_age_minutes`: until then the process that wrote it is still the one to answer
 * for it. Every row that was asked about is touched, so a provider that never answers about one of them does not keep the batch from
 * reaching the next -- and nor does one that fails here, for whatever reason: it is logged by its kind, and the next is asked about.
 *
 * And it is where a cancelled order gives its promise up. An order is cancelled from many places -- the panel, the seller's app, the
 * customer's, a courier's message -- and the rule holds for all of them because it is read here off the promises that still stand, and not
 * asked of each place.
 *
 * Two things are looked at however long nothing happens to them. **A confirmed promise can end at the provider without anybody here having asked**:
 * each is asked about once a day, and once as soon as the day it was to lapse on has passed. **And what waits for a person goes on being counted
 * and said**, once a day for each, until it is settled: a customer who paid and has no order, a promise that did not match, money that does not add
 * up, an order on its way whose payment is gone.
 *
 * With the switch off it asks nothing, reads nothing and answers zeros.
 */
final class BnplReconciliation
{
    /** A promise that lapses within this many hours without being captured is money about to be lost, and is said out loud. */
    private const LAPSES_SOON_IN_HOURS = 24;

    /** Promises whose orders are read with one statement. */
    private const READ_TOGETHER = 200;

    /** How often a promise that stands is asked about, and what waits for a person is said again. */
    private const ONCE_A_DAY_IN_HOURS = 24;

    /** How long after a promise ended the orders it paid for are looked at. */
    private const ORDERS_OF_AN_ENDED_PROMISE_IN_DAYS = 30;

    public function __construct(
        private readonly BnplMode $mode,
        private readonly BnplAdapters $adapters,
        private readonly BnplAuthorisation $authorisation,
        private readonly BnplOrderRelease $release,
        private readonly BnplSettlement $settlement,
        private readonly BnplOrderDesk $desk,
    ) {
    }

    /**
     * @return array{
     *     attempts: int, authorised: int, over: int, operations: int, settled: int, unanswered: int,
     *     orders: int, no_order: int, ended: int, given_up: int, lapsing: int, waiting_for_a_person: int, orders_without_payment: int
     * } attempts and operations asked about; how many of each came to something; how many could not be asked or gave no conclusion; orders
     *   finished and orders still missing; confirmed promises the provider has ended; promises of cancelled orders given up; promises about to
     *   lapse uncaptured; promises nothing here will settle; orders that stand although the promise that paid for them is over
     */
    public function sweep(?int $limit = null): array
    {
        $found = [
            'attempts' => 0, 'authorised' => 0, 'over' => 0, 'operations' => 0, 'settled' => 0, 'unanswered' => 0,
            'orders' => 0, 'no_order' => 0, 'ended' => 0, 'given_up' => 0, 'lapsing' => 0, 'waiting_for_a_person' => 0, 'orders_without_payment' => 0,
        ];

        if (!$this->mode->isOn()) {
            return $found;
        }

        $limit ??= $this->setting('batch', 100);

        $this->askAboutAttempts($found, $limit);
        $this->askAboutOperations($found, $limit);
        $this->finishReleases($found, $limit);
        $this->askWhatStillStands($found, $limit);
        $this->giveUpForCancelledOrders($found, $limit);
        $this->sayWhatLapses($found);
        $this->sayWhatWaitsForAPerson($found);
        $this->sayWhichOrdersAreNotPaidForAnyMore($found);

        return $found;
    }

    /** @param array<string, int> $found */
    private function askAboutAttempts(array &$found, int $limit): void
    {
        $attempts = BnplPaymentAttempt::query()
            ->inFlight()
            ->where('updated_at', '<=', $this->quietSince())
            // A customer who left days ago is not coming back to a provider's page, and the provider has forgotten it too.
            ->where('created_at', '>=', now()->subDays($this->setting('oldest_days', 7)))
            ->orderBy('updated_at')
            ->limit($limit)
            ->get();

        $this->each($attempts, $found, function (BnplPaymentAttempt $attempt) use (&$found): void {
            $found['attempts']++;
            $adapter = $this->adapters->of($attempt);
            $answered = $adapter === null ? null : $this->authorisation->verify($attempt, $adapter);

            $status = $answered?->statusEnum();
            $found[match (true) {
                $status === null || $status->isInFlight() => 'unanswered',
                $status->mayReleaseAnOrder() => 'authorised',
                default => 'over',
            }]++;

            if ($status?->mayReleaseAnOrder()) {
                $this->buildTheOrderOf($attempt, $found);
            }
        });
    }

    /**
     * One after the other, and none of them the last because of what went wrong with it: a payment this shop can no longer ask about must not keep
     * every other shop's from being asked about. Touched whatever happened, and by a statement of its own, because a row that failed half way may
     * carry changes that were never to be written.
     *
     * @template TRow of Model
     *
     * @param Collection<int, TRow> $rows
     * @param array<string, int> $found
     * @param Closure(TRow): void $handle
     */
    private function each(Collection $rows, array &$found, Closure $handle, bool $touch = true): void
    {
        foreach ($rows as $row) {
            try {
                $handle($row);
            } catch (Throwable $failure) {
                $found['unanswered']++;
                // The kind of failure and never its message: a failed query carries the values it was made with.
                Log::error('bnpl.the_sweep_could_not_finish_with_a_row', [
                    'table' => $row->getTable(), 'id' => $row->getKey(), 'failure' => $failure::class . ' at ' . basename($failure->getFile()) . ':' . $failure->getLine(),
                ]);
            }

            if ($touch) {
                $row->newQuery()->whereKey($row->getKey())->touch();
            }
        }
    }

    /**
     * However old: an attempt nobody finished is over, and a capture nobody heard about is money that may have moved.
     *
     * @param array<string, int> $found
     */
    private function askAboutOperations(array &$found, int $limit): void
    {
        $operations = BnplAttemptOperation::query()
            ->unanswered()
            ->where('updated_at', '<=', $this->quietSince())
            ->with('attempt')
            ->orderBy('updated_at')
            ->limit($limit)
            ->get();

        $this->each($operations, $found, function (BnplAttemptOperation $operation) use (&$found): void {
            $found['operations']++;
            $outcome = $this->whatBecameOf($operation);
            $result = $outcome === null ? null : $this->settlement->recordWhatBecameOf($operation, $outcome);

            $found[$result === null || $result->isUnanswered ? 'unanswered' : 'settled']++;
        });
    }

    private function whatBecameOf(BnplAttemptOperation $operation): ?BnplProviderOutcome
    {
        $adapter = $this->adapters->of($operation->attempt);

        return $adapter === null ? null : BnplAnswer::to(
            question: static fn (): BnplProviderOutcome => $adapter->readOperation(
                (string) $operation->attempt->provider_reference,
                $operation->operationEnum(),
                (string) $operation->idempotency_key,
            ),
            logged: 'bnpl.an_operation_could_not_be_asked_about',
            about: ['operation_id' => $operation->getKey(), 'operation' => $operation->operation],
        );
    }

    /**
     * Every confirmed promise whose order is not there: the one nobody claimed, the one claimed by a process that stopped, and the one whose
     * hook began and did not finish.
     *
     * @param array<string, int> $found
     */
    private function finishReleases(array &$found, int $limit): void
    {
        $owed = BnplPaymentAttempt::query()
            ->owedAnOrder()
            ->where('hook_attempts', '<', BnplOrderRelease::MOST_RUNS)
            ->where('updated_at', '<=', $this->quietSince())
            ->orderBy('updated_at')
            ->limit($limit)
            ->get();

        $this->each($owed, $found, function (BnplPaymentAttempt $attempt) use (&$found): void {
            $this->buildTheOrderOf($attempt, $found);
        });
    }

    /** @param array<string, int> $found */
    private function buildTheOrderOf(BnplPaymentAttempt $attempt, array &$found): void
    {
        app(PaymentThatKeptNoBasket::class)->withNobodyThere(fn () => $attempt->hook_attempts === 0 ? $this->release->release($attempt) : $this->release->finish($attempt));

        $found[$attempt->hook_completed_at !== null ? 'orders' : 'no_order']++;
    }

    /**
     * Whether a promise that stands here still stands there. Asked once a day while nothing else happens to it, and at once when the moment it was to
     * lapse at has passed: `updated_at` is when it was last asked about or moved, so one that was asked before that moment is due again.
     *
     * @param array<string, int> $found
     */
    private function askWhatStillStands(array &$found, int $limit): void
    {
        $due = BnplPaymentAttempt::query()
            ->standing()
            ->where(static fn (Builder $attempts): Builder => $attempts
                ->where('updated_at', '<=', now()->subHours(self::ONCE_A_DAY_IN_HOURS))
                ->orWhere(static fn (Builder $lapsed): Builder => $lapsed
                    ->where('expires_at', '<=', now())
                    ->whereColumn('updated_at', '<', 'expires_at')))
            ->orderBy('updated_at')
            ->limit($limit)
            ->get();

        $this->each($due, $found, function (BnplPaymentAttempt $attempt) use (&$found): void {
            $adapter = $this->adapters->of($attempt);
            $asked = $adapter === null ? null : $this->authorisation->askAgain($attempt, $adapter);

            if ($asked === null) {
                $found['unanswered']++;
            } elseif ($asked->isOver() || !$asked->statusEnum()->mayStillBeOwed()) {
                $found['ended']++;
            }
        });
    }

    /**
     * Every promise something is left of is looked at, however old, and one whose orders are all cancelled is given up: all of it, or the rest after a
     * part was taken. Asked of the provider once: what became of it is an operation like any other, and a provider's no is a person's to deal with,
     * at the order.
     *
     * @param array<string, int> $found
     */
    private function giveUpForCancelledOrders(array &$found, int $limit): void
    {
        $asked = 0;

        BnplPaymentAttempt::query()
            ->capturable()
            ->whereDoesntHave('operations', static fn (Builder $operations): Builder => $operations->where('operation', Operation::Cancel->value))
            ->chunkById(self::READ_TOGETHER, function (Collection $standing) use (&$found, &$asked, $limit): bool {
                $cancelled = $this->desk->whoseOrdersAreAllCancelled($standing)->take($limit - $asked);
                $asked += $cancelled->count();

                $this->each($cancelled, $found, function (BnplPaymentAttempt $promise) use (&$found): void {
                    $found['given_up'] += $this->desk->giveUpForCancelledOrders($promise)->isDone() ? 1 : 0;
                }, touch: false);

                return $asked < $limit;
            });
    }

    /**
     * Nothing here captures: when the money of an order is taken is the shop's decision and not a sweep's. What a sweep can do is say so in
     * time, once for each promise.
     *
     * @param array<string, int> $found
     */
    private function sayWhatLapses(array &$found): void
    {
        $lapsing = BnplPaymentAttempt::query()
            ->capturable()
            ->whereBetween('expires_at', [now(), now()->addHours(self::LAPSES_SOON_IN_HOURS)])
            ->pluck('external_identifier');

        $found['lapsing'] = $lapsing->count();

        foreach ($lapsing as $attempt) {
            if (Cache::add('bnpl.lapses_soon.' . $attempt, true, now()->addHours(self::LAPSES_SOON_IN_HOURS))) {
                Log::warning('bnpl.a_promise_lapses_uncaptured_within_a_day', ['attempt' => $attempt]);
            }
        }
    }

    /**
     * What no run of this will settle is not left out of what it reports. The list a person works through is the same one
     * ({@see BnplPromiseDesk::waiting()}).
     *
     * @param array<string, int> $found
     */
    private function sayWhatWaitsForAPerson(array &$found): void
    {
        $waiting = BnplPaymentAttempt::query()->needsAPerson()->get(['external_identifier', 'status', 'last_error_code', 'hook_error']);
        $found['waiting_for_a_person'] = $waiting->count();

        foreach ($waiting as $attempt) {
            $this->sayOnceADay('bnpl.a_promise_waits_for_a_person', (string) $attempt->external_identifier, [
                'status' => $attempt->status, 'why' => $attempt->last_error_code ?? $attempt->hook_error,
            ]);
        }
    }

    /** @param array<string, int> $found */
    private function sayWhichOrdersAreNotPaidForAnyMore(array &$found): void
    {
        BnplPaymentAttempt::query()
            ->whereHas('operations', static fn (Builder $operations): Builder => $operations
                ->where('operation', Operation::Cancel->value)
                ->where('state', BnplAttemptOperation::SUCCEEDED)
                ->where('settled_at', '>=', now()->subDays(self::ORDERS_OF_AN_ENDED_PROMISE_IN_DAYS)))
            ->chunkById(self::READ_TOGETHER, function (Collection $ended) use (&$found): void {
                foreach ($this->desk->ordersNotPaidForAnyMore($ended) as $order) {
                    $found['orders_without_payment']++;
                    $this->sayOnceADay('bnpl.an_order_stands_whose_promise_is_over', (string) $order->id, ['reference' => $order->transaction_ref]);
                }
            });
    }

    /** @param array<string, string|null> $about */
    private function sayOnceADay(string $event, string $what, array $about): void
    {
        if (Cache::add("{$event}.{$what}", true, now()->addHours(self::ONCE_A_DAY_IN_HOURS))) {
            Log::critical($event, ['about' => $what] + $about);
        }
    }

    private function quietSince(): Carbon
    {
        return now()->subMinutes($this->setting('minimum_age_minutes', 15));
    }

    private function setting(string $name, int $default): int
    {
        return max(1, (int) config('gcc.payments.bnpl.reconciliation.' . $name, $default));
    }
}
