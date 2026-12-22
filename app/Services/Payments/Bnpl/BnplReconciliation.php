<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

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
 * reaching the next.
 *
 * And it is where a cancelled order gives its promise up. An order is cancelled from many places -- the panel, the seller's app, the
 * customer's, a courier's message -- and the rule holds for all of them because it is read here off the promises that still stand, and not
 * asked of each place.
 *
 * With the switch off it asks nothing, reads nothing and answers zeros.
 */
final class BnplReconciliation
{
    /** A promise that lapses within this many hours without being captured is money about to be lost, and is said out loud. */
    private const LAPSES_SOON_IN_HOURS = 24;

    /** Promises whose orders are read with one statement. */
    private const READ_TOGETHER = 200;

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
     *     orders: int, no_order: int, given_up: int, lapsing: int
     * } attempts and operations asked about; how many of each came to something; how many could not be asked or gave no conclusion; orders
     *   finished and orders still missing; promises of cancelled orders given up; promises about to lapse uncaptured
     */
    public function sweep(?int $limit = null): array
    {
        $found = [
            'attempts' => 0, 'authorised' => 0, 'over' => 0, 'operations' => 0, 'settled' => 0, 'unanswered' => 0,
            'orders' => 0, 'no_order' => 0, 'given_up' => 0, 'lapsing' => 0,
        ];

        if (!$this->mode->isOn()) {
            return $found;
        }

        $limit ??= $this->setting('batch', 100);

        $this->askAboutAttempts($found, $limit);
        $this->askAboutOperations($found, $limit);
        $this->finishReleases($found, $limit);
        $this->giveUpForCancelledOrders($found, $limit);
        $this->sayWhatLapses($found);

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

        foreach ($attempts as $attempt) {
            $found['attempts']++;
            $adapter = $this->adapters->of($attempt);
            $answered = $adapter === null ? null : $this->authorisation->verify($attempt, $adapter);
            $attempt->touch();

            $status = $answered?->statusEnum();
            $found[match (true) {
                $status === null || $status->isInFlight() => 'unanswered',
                $status->mayReleaseAnOrder() => 'authorised',
                default => 'over',
            }]++;

            if ($status?->mayReleaseAnOrder()) {
                $this->buildTheOrderOf($attempt, $found);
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

        foreach ($operations as $operation) {
            $found['operations']++;
            $outcome = $this->whatBecameOf($operation);
            $result = $outcome === null ? null : $this->settlement->recordAnswer($operation, $outcome);
            $operation->touch();

            $found[$result === null || $result->isUnanswered ? 'unanswered' : 'settled']++;
        }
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

        foreach ($owed as $attempt) {
            $this->buildTheOrderOf($attempt, $found);
            $attempt->touch();
        }
    }

    /** @param array<string, int> $found */
    private function buildTheOrderOf(BnplPaymentAttempt $attempt, array &$found): void
    {
        $attempt->hook_attempts === 0 ? $this->release->release($attempt) : $this->release->finish($attempt);

        $found[$attempt->hook_completed_at !== null ? 'orders' : 'no_order']++;
    }

    /**
     * Every promise that stands is looked at, however old, and one whose orders are all cancelled is given up. Asked of the provider once: what
     * became of it is an operation like any other, and a provider's no is a person's to deal with, at the order.
     *
     * @param array<string, int> $found
     */
    private function giveUpForCancelledOrders(array &$found, int $limit): void
    {
        $asked = 0;

        BnplPaymentAttempt::query()
            ->where('status', AttemptStatus::Authorised->value)
            ->whereDoesntHave('operations', static fn (Builder $operations): Builder => $operations->where('operation', Operation::Cancel->value))
            ->chunkById(self::READ_TOGETHER, function (Collection $standing) use (&$found, &$asked, $limit): bool {
                foreach ($this->desk->whoseOrdersAreAllCancelled($standing)->take($limit - $asked) as $promise) {
                    $asked++;
                    $found['given_up'] += $this->desk->giveUpForCancelledOrders($promise)->isDone() ? 1 : 0;
                }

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

    private function quietSince(): Carbon
    {
        return now()->subMinutes($this->setting('minimum_age_minutes', 15));
    }

    private function setting(string $name, int $default): int
    {
        return max(1, (int) config('gcc.payments.bnpl.reconciliation.' . $name, $default));
    }
}
