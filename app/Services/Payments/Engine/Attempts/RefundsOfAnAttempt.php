<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Contracts\GivesBack;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Refund;
use App\Services\Payments\Engine\Data\RefundAnswer;
use Illuminate\Container\Attributes\Singleton;

/** {@see GivesMoneyBack} for the other parts, which know an attempt and a refund by what they say and not by their rows. */
#[Singleton]
final class RefundsOfAnAttempt implements GivesBack
{
    public function __construct(private readonly GivesMoneyBack $money)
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

    public function askRefund(Attempt $attempt, string $amount, string $idempotencyKey, ?string $reason = null, ?int $by = null): Refund
    {
        return $this->written(refund: $this->money->ask(asked: new RefundAsked(
            attempt: $this->rowOf(attempt: $attempt),
            amount: $amount,
            askedAs: $idempotencyKey,
            reason: $reason,
            by: $by,
        )));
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
