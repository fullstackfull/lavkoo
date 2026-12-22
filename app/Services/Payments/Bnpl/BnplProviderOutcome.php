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
 *
 * **What `amount` is an amount OF follows the question.** About the payment itself -- a start, a read, a find -- it is the whole
 * that was promised, however much of that has been taken since; what was taken is `capturedAmount`. About one capture or one refund
 * it is what THAT operation moved, and null where the provider did not name a figure, which is read as "what was asked".
 */
final readonly class BnplProviderOutcome
{
    /** `last_error_code` and `last_error_message`, on the attempts table and on the operations table alike. */
    private const ERROR_CODE_LENGTH = 96;

    private const ERROR_MESSAGE_LENGTH = 255;

    /**
     * @param AttemptStatus $status what this platform may do next, per the provider's answer
     * @param string|null $providerReference the provider's id for the promise, where its answer carries one, in at most 64 characters: it is stored
     *                                       on the attempt, on the payment and on the order, and it is what each of them is found again by
     * @param string|null $amount what the provider says the figure is, as a decimal string
     * @param string|null $currency the currency the provider says that figure is in
     * @param string|null $redirectUrl where the customer should be sent: on a start, and on a read or a find for as long as the payment is open,
     *                                 because a customer who comes back is sent there again
     * @param string|null $errorCode safe to display and to store: a code, never a payload
     * @param string|null $errorMessage safe to display and to store: a sentence, never a token
     * @param \DateTimeImmutable|null $expiresAt when the provider says the promise lapses
     * @param string|null $capturedAmount how much of the promise was taken already, on a start, a read or a find. Required with `PartlyCaptured`;
     *                                    `Captured` without it is the whole amount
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
        public ?string $capturedAmount = null,
    ) {
    }

    /** Did the provider do what was asked? A refusal is an ordinary answer, and this is how it is read. */
    public function succeeded(): bool
    {
        return !in_array($this->status, [AttemptStatus::Failed, AttemptStatus::Mismatch], true);
    }

    /**
     * The provider's code and sentence at the length the tables keep. An answer that is too long to store must still be recorded:
     * the alternative is a refusal that throws while it is being written down.
     */
    public function storableErrorCode(): ?string
    {
        return $this->errorCode === null ? null : mb_substr($this->errorCode, 0, self::ERROR_CODE_LENGTH);
    }

    public function storableErrorMessage(): ?string
    {
        return $this->errorMessage === null ? null : mb_substr($this->errorMessage, 0, self::ERROR_MESSAGE_LENGTH);
    }

    public static function failed(string $code, string $message): self
    {
        return new self(status: AttemptStatus::Failed, errorCode: $code, errorMessage: $message);
    }
}
