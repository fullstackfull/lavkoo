<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptDecision;
use App\Models\PaymentAttemptEvent;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\PaymentFollowUps;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * Money that did not fit its payment, decided by people: one reads it at the provider and writes what stands there, another agrees.
 *
 * It is the money of the payment, and then it settles as the provider's own word would, once. Or it is not, and then the same thing can be paid again. Nothing
 * is sent back from here, and no provider is asked.
 */
#[Singleton]
final class DecidesMoneyPutAside
{
    private const DEADLOCKS_TRIED_AGAIN = 5;

    private const LONGEST_EVIDENCE = 500;

    public function __construct(
        private readonly EngineTables $tables,
        private readonly CollectedMoney $collected,
        private readonly AttemptRegister $attempts,
        private readonly CarriesOutAPayment $carriesOut,
        private readonly PaymentFollowUps $followUps,
        private readonly KeepsTheGoodsForACode $goods,
    ) {
    }

    /** Why this cannot be decided by people, as a key to translate, or null where it can. */
    public function whyNot(PaymentAttempt $attempt, bool $isItsMoney): ?string
    {
        $cameAfterTheEnd = $attempt->state === PaymentState::CANCELLED && $attempt->raised === AttemptRaised::AFTER_A_PERSON_ENDED_IT;

        return match (true) {
            !$this->tables->has('payment_attempt_decisions') => 'the_tables_of_payments_are_not_installed_yet',
            $attempt->state !== PaymentState::IN_REVIEW && !($isItsMoney && $cameAfterTheEnd) => 'this_payment_is_not_put_aside_any_more',
            $isItsMoney && $attempt->raised === AttemptRaised::ANOTHER_ENVIRONMENT => 'money_of_a_trial_pays_for_no_order',
            default => null,
        };
    }

    /** @throws DomainException with a key to translate */
    public function thatItIsItsMoney(string $attemptId, string $reference, string $amount, string $currency, string $evidence, int $by): PaymentAttemptDecision
    {
        return $this->write(attemptId: $attemptId, said: [
            'is_its_money' => true, 'reference' => trim($reference), 'amount' => trim($amount), 'currency' => strtoupper(trim($currency)),
        ], evidence: $evidence, by: $by);
    }

    /** @throws DomainException with a key to translate */
    public function thatItIsNot(string $attemptId, string $because, int $by): PaymentAttemptDecision
    {
        return $this->write(attemptId: $attemptId, said: ['is_its_money' => false], evidence: $because, by: $by);
    }

    /** @throws DomainException with a key to translate */
    public function agree(int $decisionId, int $by): PaymentAttempt
    {
        $attemptId = PaymentAttemptDecision::query()->findOrFail($decisionId)->attempt_id;
        $about = PaymentAttempt::query()->findOrFail($attemptId, ['id', 'subject']);
        DB::transaction(function () use ($attemptId, $decisionId, $by, $about): void {
            $others = $this->collected->hold(attempt: $about);
            $attempt = $others->firstWhere('id', $attemptId);
            $decision = $this->thatWaits(id: $decisionId);
            $this->refuse(why: $attempt->raised?->value === $decision->based_on ? $this->whyItDoesNotFit(attempt: $attempt, decision: $decision) : 'the_gateway_said_more_since_so_look_at_it_again');
            $decision->update(['decided_by' => $by, 'decided_at' => now(), 'is_approved' => true]);
            if ($decision->is_its_money) {
                $this->note(attempt: $attempt, decision: $decision, kind: 'confirmed_by_people', state: PaymentState::COLLECTED);
                $this->followUps->mayBeOpenedByItsMoney(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id));
                $this->attempts->settleByTheWordOfPeople(attempt: $attempt, others: $others, reference: $decision->reference);
                $this->refuse(why: $attempt->state === PaymentState::COLLECTED ? null : 'this_number_belongs_to_another_payment');

                return;
            }
            $this->note(attempt: $attempt, decision: $decision, kind: 'ended_by_people', state: PaymentState::CANCELLED);
            $attempt->forceFill([
                'state' => PaymentState::CANCELLED, 'raised' => null, 'ended_by' => $by, 'ended_at' => now(), 'ended_because' => $decision->evidence,
            ])->save();
            $this->followUps->closeWhatIsNotItsMoney(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id));
        }, self::DEADLOCKS_TRIED_AGAIN);

        $this->carriesOut->whatWaits(attemptId: $attemptId);
        $attempt = PaymentAttempt::query()->findOrFail($attemptId);
        if ($attempt->carried_out_at !== null) {
            $this->followUps->closeWhatIsCarriedOut(payment: PaymentRequest::query()->findOrFail($attempt->payment_request_id));
        }
        $this->goods->letGoWhenOver(attempt: $attempt);

        return $attempt;
    }

    /** @throws DomainException with a key to translate */
    public function drop(int $decisionId, int $by): void
    {
        DB::transaction(fn () => $this->thatWaits(id: $decisionId)->update(['decided_by' => $by, 'decided_at' => now(), 'is_approved' => false]));
    }

    /** @param array<string, mixed> $said */
    private function write(string $attemptId, array $said, string $evidence, int $by): PaymentAttemptDecision
    {
        return DB::transaction(function () use ($attemptId, $said, $evidence, $by): PaymentAttemptDecision {
            $attempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attemptId);
            $decision = new PaymentAttemptDecision([
                ...$said, 'attempt_id' => $attempt->id, 'based_on' => (string) $attempt->raised?->value,
                'evidence' => mb_substr(trim($evidence), 0, self::LONGEST_EVIDENCE), 'written_by' => $by,
            ]);
            $this->refuse(why: $this->whyItDoesNotFit(attempt: $attempt, decision: $decision));
            $this->refuse(why: PaymentAttemptDecision::query()->thatWait()->where(['attempt_id' => $attempt->id, 'based_on' => $decision->based_on])->exists()
                ? 'somebody_wrote_about_this_payment_already_and_it_waits'
                : null);
            $decision->save();

            return $decision;
        }, self::DEADLOCKS_TRIED_AGAIN);
    }

    private function whyItDoesNotFit(PaymentAttempt $attempt, PaymentAttemptDecision $decision): ?string
    {
        $why = $this->whyNot(attempt: $attempt, isItsMoney: $decision->is_its_money) ?? ($decision->evidence === '' ? 'write_what_you_saw_at_the_gateway' : null);
        if ($why !== null || !$decision->is_its_money) {
            return $why;
        }

        return match (true) {
            strcasecmp((string) $decision->currency, $attempt->currency) !== 0 => 'the_currency_is_not_the_one_of_the_order',
            !self::isTheSame(amount: (string) $decision->amount, as: (string) $attempt->amount) => 'the_amount_is_not_the_one_of_the_order',
            (string) $decision->reference === '' => 'write_the_number_of_the_payment_at_the_gateway',
            !$this->isANumberOfIt(attempt: $attempt, reference: $decision->reference) => 'the_gateway_gave_this_payment_another_number',
            $this->attempts->isOfAnotherAttempt(attempt: $attempt, reference: $decision->reference) => 'this_number_belongs_to_another_payment',
            default => null,
        };
    }

    /** Where the provider named numbers for this payment, it is one of them. Where it never did, the word of two people stands. */
    private function isANumberOfIt(PaymentAttempt $attempt, string $reference): bool
    {
        $named = $attempt->events()->whereNotNull('reference')->pluck('reference')->push($attempt->provider_reference)->filter();

        return $named->isEmpty() || $named->containsStrict($reference);
    }

    private static function isTheSame(string $amount, string $as): bool
    {
        try {
            return BigDecimal::of($amount)->isEqualTo($as);
        } catch (MathException) {
            return false;
        }
    }

    private function thatWaits(int $id): PaymentAttemptDecision
    {
        $decision = PaymentAttemptDecision::query()->lockForUpdate()->findOrFail($id);
        $this->refuse(why: $decision->decided_at === null ? null : 'this_was_decided_already');

        return $decision;
    }

    private function note(PaymentAttempt $attempt, PaymentAttemptDecision $decision, string $kind, PaymentState $state): void
    {
        PaymentAttemptEvent::query()->insertOrIgnore([
            'attempt_id' => $attempt->id,
            'kind' => $kind,
            'state' => $state->value,
            'reference' => $decision->reference,
            'units' => $decision->is_its_money ? $attempt->units : null,
            'currency' => $decision->currency,
            'fingerprint' => hash('sha256', $kind . $decision->id),
            'created_at' => now(),
        ]);
    }

    private function refuse(?string $why): void
    {
        if ($why !== null) {
            throw new DomainException($why);
        }
    }
}
