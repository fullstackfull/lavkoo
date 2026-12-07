<?php

namespace App\Services\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;

/**
 * What a buy-now-pay-later provider answered, translated into this platform's own vocabulary (D2-09).
 *
 * An adapter's whole job is to produce one of these. Nothing above it sees a provider's JSON, its status words, its
 * error shapes or its field names, which is what keeps the state machine, the ledger and the order release free of
 * any one provider -- and what lets them be driven by a double before an adapter exists.
 *
 * `amount` and `currency` are what the PROVIDER says, not what was asked for. The difference between the two is the
 * whole of the second criterion: an order is released only when they match the stored request, and a mismatch is a
 * state of its own rather than a rounding question.
 */
final readonly class BnplProviderOutcome
{
    /**
     * @param AttemptStatus $status what this platform may do next, per the provider's answer
     * @param string|null $providerReference the provider's id for the promise, where its answer carries one
     * @param string|null $amount what the provider says the figure is, as a decimal string
     * @param string|null $currency the currency the provider says that figure is in
     * @param string|null $redirectUrl where the customer should be sent, on a start
     * @param string|null $errorCode safe to display and to store: a code, never a payload
     * @param string|null $errorMessage safe to display and to store: a sentence, never a token
     * @param \DateTimeImmutable|null $expiresAt when the provider says the promise lapses
     */
    public function __construct(
        public AttemptStatus $status,
        public ?string $providerReference = null,
        public ?string $amount = null,
        public ?string $currency = null,
        public ?string $redirectUrl = null,
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
        public ?\DateTimeImmutable $expiresAt = null,
    ) {
    }

    /** Did the provider do what was asked? A refusal is an ordinary answer, and this is how it is read. */
    public function succeeded(): bool
    {
        return !in_array($this->status, [AttemptStatus::Failed, AttemptStatus::Mismatch], true);
    }

    public static function failed(string $code, string $message): self
    {
        return new self(status: AttemptStatus::Failed, errorCode: $code, errorMessage: $message);
    }
}
