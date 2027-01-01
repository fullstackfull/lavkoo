<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\PaymentFollowUps;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What money that has just come means for the attempt it came through: carry out what was paid for, or show it to a person first. The money is written
 * down either way.
 *
 * Called inside the transaction that settles, whichever door the news came through, so a gateway that still runs on its own controller is counted and
 * held back by the same rules as a connector.
 */
#[Singleton]
final class CollectedMoney
{
    public const WAITS = 'waits';

    private const CANCELLED = ['canceled', 'cancelled'];

    private const ORDER_THAT_WILL_NOT_BE_SENT = [...self::CANCELLED, 'failed', 'returned'];

    private const FOLLOW_UPS = [
        AttemptRaised::COLLECTED_TWICE->value => PaymentFollowUps::PAID_FOR_ALREADY,
        AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED->value => PaymentFollowUps::ORDER_WAS_CANCELLED,
        AttemptRaised::AFTER_A_PERSON_ENDED_IT->value => PaymentFollowUps::ENDED_BY_A_PERSON,
        AttemptRaised::AFTER_THE_HOLD_ENDED->value => PaymentFollowUps::NO_LONGER_HELD,
    ];

    public function __construct(private readonly EngineTables $tables, private readonly PaymentFollowUps $followUps, private readonly TellsOfMoney $tells)
    {
    }

    /** For a door that knows the payment alone. True where nothing stands in the way, and always for a payment that has no attempt. */
    public function mayBeCarriedOut(PaymentRequest $payment, string $reference): bool
    {
        if (!$this->tables->has('payment_attempts')) {
            return true;
        }
        $attempt = PaymentAttempt::query()->where('payment_request_id', $payment->id)->first();
        if ($attempt === null) {
            return true;
        }
        $held = $this->hold(attempt: $attempt);
        // The door that settled it runs what it causes, as it always did.
        return $this->record(attempt: $held->firstWhere('id', $attempt->id), others: $held, reference: $reference, payment: $payment, carriesOut: false);
    }

    /**
     * Every attempt for the same thing, held in one order so that two answers at one moment wait for each other.
     *
     * The attempt is read before the transaction: under REPEATABLE READ the first plain read fixes what it can see, and what stands behind the lock has to be newer.
     *
     * @return Collection<int, PaymentAttempt>
     */
    public function hold(PaymentAttempt $attempt): Collection
    {
        return PaymentAttempt::query()
            ->when($attempt->subject === null, static fn ($one) => $one->whereKey($attempt->id), static fn ($all) => $all->where('subject', $attempt->subject))
            ->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * @param Collection<int, PaymentAttempt> $others held by {@see hold()}, this one among them
     * @param bool $carriesOut whether the engine runs what the payment causes, or whoever settled it does
     */
    public function record(PaymentAttempt $attempt, Collection $others, string $reference, PaymentRequest $payment, bool $carriesOut): bool
    {
        $before = $others->filter(static fn (PaymentAttempt $other): bool => $other->id !== $attempt->id
            && $other->state->isMoneyTaken()
            && !$other->wasFinishedBefore(attempt: $attempt));
        $raised = $this->whatStandsInTheWay(attempt: $attempt, isTheSecond: $before->isNotEmpty());
        $attempt->forceFill([
            'state' => PaymentState::COLLECTED,
            'provider_reference' => $attempt->provider_reference ?? $reference,
            'heard_at' => now(),
            'collected_at' => now(),
            'raised' => $raised,
            'carrying_out' => $raised === null && $carriesOut ? self::WAITS : null,
            'carried_out_at' => $raised === null && !$carriesOut ? now() : null,
        ])->save();
        $this->tells->collected(attempt: $attempt);
        if ($raised === null) {
            return true;
        }
        if ($raised === AttemptRaised::COLLECTED_TWICE) {
            $before->each(static fn (PaymentAttempt $first) => $first->forceFill(['raised' => AttemptRaised::COLLECTED_TWICE])->save());
        }
        $this->followUps->orderWasNotBuilt(payment: $payment, why: self::FOLLOW_UPS[$raised->value]);

        return false;
    }

    private function whatStandsInTheWay(PaymentAttempt $attempt, bool $isTheSecond): ?AttemptRaised
    {
        return match (true) {
            $isTheSecond => AttemptRaised::COLLECTED_TWICE,
            $attempt->ended_at !== null => AttemptRaised::AFTER_A_PERSON_ENDED_IT,
            $attempt->order_id !== null && $this->willNotBeSent(orderId: $attempt->order_id) => AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED,
            $attempt->held_until !== null && $attempt->held_until < now() => AttemptRaised::AFTER_THE_HOLD_ENDED,
            default => null,
        };
    }

    /** Nothing more is to be taken for it: every order it pays for was cancelled. */
    public function isForNothing(PaymentAttempt $attempt): bool
    {
        if ($attempt->order_id === null && $attempt->order_group_id === null) {
            return false;
        }
        $standing = DB::table('orders')
            ->when($attempt->order_id !== null, static fn ($one) => $one->where('id', $attempt->order_id), static fn ($all) => $all->where('order_group_id', $attempt->order_group_id))
            ->pluck('order_status');

        return $standing->isNotEmpty() && $standing->diff(self::CANCELLED)->isEmpty();
    }

    public static function isCancelled(string $status): bool
    {
        return in_array($status, self::CANCELLED, true);
    }

    private function willNotBeSent(int $orderId): bool
    {
        $status = DB::table('orders')->where('id', $orderId)->lockForUpdate()->value('order_status');

        return $status === null || in_array($status, self::ORDER_THAT_WILL_NOT_BE_SENT, true);
    }
}
