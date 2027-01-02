<?php

namespace App\Services\Payments\Iraq\QiCard;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\ProviderReply;

/** One payment as Qi Card tells it, from the answer to its creation or to a question about its state. */
final readonly class QiCardPayment
{
    /** The customer has not begun to pay, which is when Qi Card lets a payment be ended. */
    private const NOT_BEGUN = ['CREATED', 'FORM_SHOWED'];

    private const STATES = [
        'CREATED' => PaymentState::WAITING,
        'FORM_SHOWED' => PaymentState::WAITING,
        'THREE_DS_METHOD_CALL_REQUIRED' => PaymentState::WAITING,
        'AUTHENTICATION_REQUIRED' => PaymentState::WAITING,
        'AUTHENTICATION_STARTED' => PaymentState::WAITING,
        'AUTHENTICATED' => PaymentState::WAITING,
        'INITIALIZED' => PaymentState::WAITING,
        'STARTED' => PaymentState::WAITING,
        'SUCCESS' => PaymentState::COLLECTED,
        'FAILED' => PaymentState::FAILED,
        'AUTHENTICATION_FAILED' => PaymentState::FAILED,
        'ERROR' => PaymentState::FAILED,
        'EXPIRED' => PaymentState::EXPIRED,
    ];

    public function __construct(private ProviderReply $reply)
    {
    }

    public function hasNotBegun(): bool
    {
        return in_array($this->status(), self::NOT_BEGUN, true) && $this->reply->flag('canceled') !== true;
    }

    public function page(): string
    {
        return $this->reply->text('formUrl');
    }

    public function answer(?PaymentState $instead = null, ?string $because = null, ?string $redirectTo = null): ProviderAnswer
    {
        $state = $this->state();
        $isPaid = $this->status() === 'SUCCESS';

        return new ProviderAnswer(
            state: $instead ?? $state,
            reference: $this->reply->text('paymentId') ?: null,
            // What the shop was paid is what was confirmed; what was asked for is told beside it and is not money.
            units: $this->reply->whole($state === PaymentState::COLLECTED ? 'confirmedAmount' : 'amount'),
            currency: $this->reply->text('currency') ?: null,
            ourReference: $this->reply->text('requestId') ?: null,
            redirectTo: $redirectTo,
            said: $because ?? ($this->status() ?: 'no_status') . ($this->reply->flag('canceled') === true ? '_canceled' : ''),
            keep: $isPaid ? array_filter(['qi_card_rrn' => $this->reply->text('details.rrn'), 'qi_card_paid_with' => $this->reply->text('paymentType')]) : [],
        );
    }

    private function state(): PaymentState
    {
        $state = self::STATES[$this->status()] ?? PaymentState::UNKNOWN;
        $isCancelled = $this->reply->flag('canceled') === true;

        return match (true) {
            $state === PaymentState::COLLECTED && $isCancelled => PaymentState::IN_REVIEW,
            $state === PaymentState::COLLECTED => $this->stateOfWhatWasPaid(),
            $isCancelled => PaymentState::CANCELLED,
            default => $state,
        };
    }

    /** SUCCESS is said of a payment that only awaits its confirmation too. Nothing confirmed is a promise, and a sum nobody can read is for a person. */
    private function stateOfWhatWasPaid(): PaymentState
    {
        return match ($this->reply->whole('confirmedAmount')) {
            null => PaymentState::IN_REVIEW,
            0 => PaymentState::AUTHORISED,
            default => PaymentState::COLLECTED,
        };
    }

    private function status(): string
    {
        return strtoupper($this->reply->text('status'));
    }
}
