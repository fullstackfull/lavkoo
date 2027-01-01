<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptEvent;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\PaymentFollowUps;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * A person ends an attempt whose start got no answer, or whose answer nobody could compare, so that the same basket can be paid again.
 *
 * They looked at the provider first and say what they saw. What the customer still holds to pay with is ended at the provider where that can be done; where
 * it was not, the attempt stays open until the person says that they know it can still be paid. Money that is named later all the same is recorded and shown
 * ({@see CollectedMoney}), and writes no order: the customer may have paid another way since.
 */
#[Singleton]
final class EndsAnAttempt
{
    public const MINUTES_TO_WAIT = 30;

    private const DEADLOCKS_TRIED_AGAIN = 5;

    public function __construct(
        private readonly AsksTheProvider $provider,
        private readonly CollectedMoney $collected,
        private readonly PaymentFollowUps $followUps,
        private readonly KeepsTheGoodsForACode $goods,
    ) {
    }

    /** Why it cannot be ended by a person now, as a key to translate, or null where it can. */
    public function whyNot(PaymentAttempt $attempt): ?string
    {
        $isUnanswered = in_array($attempt->state, [PaymentState::SENT, PaymentState::UNKNOWN], true);
        $isHeld = $attempt->mayBePaidElsewhere();
        $isDoubted = $attempt->state === PaymentState::IN_REVIEW && $attempt->raised === AttemptRaised::IN_REVIEW_AT_THE_GATEWAY;

        return match (true) {
            !$isUnanswered && !$isDoubted && !$isHeld => 'only_a_payment_the_gateway_gave_no_clear_answer_to_is_ended_by_hand',
            $attempt->sent_at !== null && $attempt->sent_at > now()->subMinutes(self::MINUTES_TO_WAIT) => 'wait_half_an_hour_before_you_end_this_payment_the_customer_may_be_paying',
            default => null,
        };
    }

    /**
     * Asks the provider once more where it can be asked, ends it there where that can be done, and ends the attempt only if that says nothing new.
     *
     * @param bool $knowingItIsOpen the person was told that the provider did not end it, and lets the customer pay another way all the same
     * @throws DomainException with a key to translate
     */
    public function end(string $attemptId, string $because, int $by, bool $knowingItIsOpen = false): Attempt
    {
        if (trim($because) === '') {
            throw new DomainException('write_what_you_saw_at_the_gateway');
        }
        $this->refuse(why: $this->whyNot(attempt: PaymentAttempt::query()->findOrFail($attemptId)));
        $read = $this->provider->read(attemptId: $attemptId, kind: 'before_the_end');
        $this->refuse(why: $this->whyNot(attempt: PaymentAttempt::query()->findOrFail($attemptId)));
        if ($read->state !== PaymentState::IN_REVIEW && $this->provider->canEnd(gateway: $read->route->gateway)) {
            $this->provider->end(attemptId: $attemptId, because: 'ended_for_a_person');
        }

        $about = PaymentAttempt::query()->findOrFail($attemptId, ['id', 'subject']);

        return DB::transaction(function () use ($attemptId, $because, $by, $knowingItIsOpen, $about): Attempt {
            $attempt = $this->collected->hold(attempt: $about)->firstWhere('id', $attemptId);
            $this->refuse(why: $this->hasEndedAtTheProvider(attempt: $attempt) ? null : $this->whyNot(attempt: $attempt) ?? $this->whyItStaysOpen(attempt: $attempt, isKnown: $knowingItIsOpen));
            PaymentAttemptEvent::query()->insertOrIgnore([
                'attempt_id' => $attempt->id,
                'kind' => 'ended_by_a_person',
                'state' => PaymentState::CANCELLED->value,
                'fingerprint' => hash('sha256', 'ended_by_a_person'),
                'created_at' => now(),
            ]);
            $attempt->forceFill([
                'state' => PaymentState::CANCELLED,
                'raised' => null,
                'ended_by' => $by,
                'ended_at' => now(),
                'ended_because' => mb_substr(trim($because), 0, 500),
            ])->save();
            $this->followUps->closeWhatIsCarriedOut(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id));
            $this->goods->letGoWhenOver(attempt: $attempt);

            return $attempt->toAttempt();
        }, self::DEADLOCKS_TRIED_AGAIN);
    }

    private function hasEndedAtTheProvider(PaymentAttempt $attempt): bool
    {
        return in_array($attempt->state, [PaymentState::CANCELLED, PaymentState::EXPIRED, PaymentState::FAILED], true) && $attempt->ended_at === null;
    }

    private function whyItStaysOpen(PaymentAttempt $attempt, bool $isKnown): ?string
    {
        $couldBePaid = $attempt->mayBePaidElsewhere() || ($attempt->state !== PaymentState::IN_REVIEW && $this->provider->canEnd(gateway: $attempt->gateway));

        return $couldBePaid && !$isKnown ? 'the_gateway_did_not_end_this_payment_so_it_can_still_be_paid_there' : null;
    }

    private function refuse(?string $why): void
    {
        if ($why !== null) {
            throw new DomainException($why);
        }
    }
}
