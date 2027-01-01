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
 * They looked at the provider first and say what they saw. Money that is named later all the same is recorded and shown ({@see CollectedMoney}), and writes
 * no order: the customer may have paid another way since.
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
    ) {
    }

    /** Why it cannot be ended by a person now, as a key to translate, or null where it can. */
    public function whyNot(PaymentAttempt $attempt): ?string
    {
        $isUnanswered = in_array($attempt->state, [PaymentState::SENT, PaymentState::UNKNOWN], true);
        $isDoubted = $attempt->state === PaymentState::IN_REVIEW && $attempt->raised === AttemptRaised::IN_REVIEW_AT_THE_GATEWAY;

        return match (true) {
            !$isUnanswered && !$isDoubted => 'only_a_payment_the_gateway_gave_no_clear_answer_to_is_ended_by_hand',
            $attempt->sent_at !== null && $attempt->sent_at > now()->subMinutes(self::MINUTES_TO_WAIT) => 'wait_half_an_hour_before_you_end_this_payment_the_customer_may_be_paying',
            default => null,
        };
    }

    /**
     * Asks the provider once more where it can be asked, and ends the attempt only if that says nothing new.
     *
     * @throws DomainException with a key to translate
     */
    public function end(string $attemptId, string $because, int $by): Attempt
    {
        if (trim($because) === '') {
            throw new DomainException('write_what_you_saw_at_the_gateway');
        }
        $this->refuse(why: $this->whyNot(attempt: PaymentAttempt::query()->findOrFail($attemptId)));
        $this->provider->read(attemptId: $attemptId, kind: 'before_the_end');

        return DB::transaction(function () use ($attemptId, $because, $by): Attempt {
            $attempt = $this->collected->hold(attempt: PaymentAttempt::query()->findOrFail($attemptId, ['id', 'subject']))->firstWhere('id', $attemptId);
            $this->refuse(why: $this->whyNot(attempt: $attempt));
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

            return $attempt->toAttempt();
        }, self::DEADLOCKS_TRIED_AGAIN);
    }

    private function refuse(?string $why): void
    {
        if ($why !== null) {
            throw new DomainException($why);
        }
    }
}
