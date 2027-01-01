<?php

namespace App\Services\Payments\Iraq\ZainCash;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\ProviderReply;

/** One transaction as ZainCash tells it, from the answer to its creation or to a question about it. */
final readonly class ZainCashTransaction
{
    private const STATES = [
        'PENDING' => PaymentState::WAITING,
        'OTP_SENT' => PaymentState::WAITING,
        'CUSTOMER_AUTHENTICATION_REQUIRED' => PaymentState::WAITING,
        'SUCCESS' => PaymentState::COLLECTED,
        'COMPLETED' => PaymentState::COLLECTED,
        'FAILED' => PaymentState::FAILED,
        'EXPIRED' => PaymentState::EXPIRED,
        // Money that came and went before the shop heard of it: a person has to say what it paid for.
        'REFUNDED' => PaymentState::IN_REVIEW,
        'PARTIALLY_REFUNDED' => PaymentState::IN_REVIEW,
    ];

    public function __construct(private ProviderReply $reply)
    {
    }

    public function page(): string
    {
        return $this->reply->text('redirectUrl');
    }

    public function answer(?PaymentState $instead = null, ?string $because = null, ?string $redirectTo = null): ProviderAnswer
    {
        $status = strtoupper($this->reply->text('status'));

        return new ProviderAnswer(
            state: $instead ?? $this->stateOf(status: $status),
            reference: $this->reply->text('transactionDetails.transactionId') ?: null,
            units: $this->reply->whole('transactionDetails.amount.value'),
            currency: $this->reply->text('transactionDetails.amount.currency') ?: null,
            ourReference: $this->reply->text('transactionDetails.externalReferenceId') ?: null,
            redirectTo: $redirectTo,
            said: $because ?? ($status ?: 'no_status'),
        );
    }

    /** A sum with a fraction is none this gateway was asked for, so nobody but a person may call it paid. */
    private function stateOf(string $status): PaymentState
    {
        $state = self::STATES[$status] ?? PaymentState::UNKNOWN;
        $isUnreadable = $this->reply->field('transactionDetails.amount.value') !== null && $this->reply->whole('transactionDetails.amount.value') === null;

        return $state === PaymentState::COLLECTED && $isUnreadable ? PaymentState::IN_REVIEW : $state;
    }
}
