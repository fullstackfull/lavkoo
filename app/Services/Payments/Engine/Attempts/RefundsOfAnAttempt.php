<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Contracts\GivesBack;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Refund;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Refund\MoneyGivenAnotherWay;
use App\Services\Refund\NotHandedOver;
use DomainException;
use Illuminate\Container\Attributes\Singleton;

/** {@see GivesMoneyBack} for the other parts, which know an attempt and a refund by what they say and not by their rows. */
#[Singleton]
final class RefundsOfAnAttempt implements GivesBack
{
    public function __construct(private readonly GivesMoneyBack $money, private readonly MoneyGivenAnotherWay $recorded)
    {
    }

    public function leftOf(Attempt $attempt): string
    {
        return $this->money->left(attempt: $this->rowOf(attempt: $attempt));
    }

    public function refundsOf(Attempt $attempt): array
    {
        return PaymentAttemptRefund::query()->where('attempt_id', $attempt->id)->orderBy('created_at')->orderBy('id')->get()->map($this->written(...))->all();
    }

    public function askRefund(Attempt $attempt, string $amount, string $idempotencyKey, ?string $reason = null, ?int $by = null, ?NotHandedOver $said = null): Refund
    {
        $row = $this->rowOf(attempt: $attempt);
        $orders = $this->recorded->ordersOf(paymentId: (string) $row->payment_request_id);

        return $this->written(refund: $this->money->ask(asked: new RefundAsked(
            attempt: $row,
            amount: $amount,
            askedAs: $idempotencyKey,
            reason: $reason,
            by: $by,
            isStillDue: fn () => $this->refuseWhatWasGivenAnotherWay(attempt: $row, orders: $orders, amount: $amount, askedAs: $idempotencyKey, said: $said),
        )));
    }

    /** @param list<int> $orders */
    private function refuseWhatWasGivenAnotherWay(PaymentAttempt $attempt, array $orders, string $amount, string $askedAs, ?NotHandedOver $said): void
    {
        $judged = $this->recorded->judge(paymentId: (string) $attempt->payment_request_id, orderIds: $orders, paid: (string) $attempt->amount, amount: $amount, said: $said);
        if ($judged->recorded === [] || PaymentAttemptRefund::query()->where(['attempt_id' => $attempt->id, 'asked_as' => $askedAs])->exists()) {
            return;
        }
        if ($judged->refusal !== null) {
            throw new DomainException($judged->refusal);
        }
        $this->recorded->correct(judged: $judged);
    }

    public function hearRefund(Attempt $attempt, RefundAnswer $answer, string $idempotencyKey): ?Refund
    {
        $refund = PaymentAttemptRefund::query()->where(['attempt_id' => $attempt->id, 'asked_as' => $idempotencyKey])->first();

        return $refund === null ? null : $this->written(refund: $this->money->heard(refund: $refund, answer: $answer));
    }

    private function rowOf(Attempt $attempt): PaymentAttempt
    {
        return PaymentAttempt::query()->findOrFail($attempt->id);
    }

    private function written(PaymentAttemptRefund $refund): Refund
    {
        return new Refund(
            id: (string) $refund->id,
            askedAs: (string) $refund->asked_as,
            amount: (string) $refund->amount,
            currency: (string) $refund->currency,
            state: $refund->state,
            providerReference: $refund->provider_reference,
            reason: $refund->reason,
            said: $refund->said,
        );
    }
}
