<?php

namespace App\Services\Payments\Iraq\Fib;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\ProviderReply;

/** What FIB says of one payment when it is asked. The name and the IBAN of whoever paid come with it and go no further than here. */
final class ReadsAFibPayment
{
    public const REFUND_REQUESTED = 'REFUND_REQUESTED';

    public const REFUNDED = 'REFUNDED';

    public function __construct(private readonly FibClient $fib)
    {
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $reply = $attempt->providerReference === null ? null : $this->fib->status(account: $account, paymentId: $attempt->providerReference);
        $status = self::statusIn(reply: $reply, paymentId: $attempt->providerReference);
        if ($reply === null || $status === null) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, said: match (true) {
                $attempt->providerReference === null => 'payment_has_no_number_to_ask_by',
                $reply === null => 'token_not_given',
                default => $reply->said('status'),
            });
        }
        $state = self::stateOf(status: $status, reason: $reply->text('decliningReason'), attempt: $attempt);

        return new ProviderAnswer(
            state: $state,
            reference: $attempt->providerReference,
            units: self::dinars(text: $reply->text('amount.amount')),
            currency: strtoupper($reply->text('amount.currency')) ?: null,
            said: strtolower(mb_substr('status_' . $status . ($status === 'DECLINED' ? '_' . $reply->text('decliningReason') : ''), 0, 64)),
        );
    }

    /** The word of the bank for this payment; null where it gave none, or one about another payment. */
    public function statusOf(AccountInUse $account, string $paymentId): ?string
    {
        return self::statusIn(reply: $this->fib->status(account: $account, paymentId: $paymentId), paymentId: $paymentId);
    }

    private static function statusIn(?ProviderReply $reply, ?string $paymentId): ?string
    {
        $isOfThisOne = $reply?->isGood() === true && $reply->text('paymentId') === $paymentId;

        return $isOfThisOne ? strtoupper($reply->text('status')) ?: null : null;
    }

    /** The guide names PAID, UNPAID and DECLINED; the others stand in the bank's own package for shops. */
    private static function stateOf(string $status, string $reason, Attempt $attempt): PaymentState
    {
        return match ($status) {
            'PAID' => PaymentState::COLLECTED,
            'UNPAID', 'PENDING' => PaymentState::WAITING,
            'CANCELED', 'CANCELLED' => PaymentState::CANCELLED,
            'DECLINED' => match ($reason) {
                'PAYMENT_EXPIRATION' => PaymentState::EXPIRED,
                'PAYMENT_CANCELLATION' => PaymentState::CANCELLED,
                default => PaymentState::FAILED,
            },
            // Money that was there and goes back. Where nobody here had heard of it, a person looks.
            self::REFUND_REQUESTED, self::REFUNDED => $attempt->state === PaymentState::COLLECTED ? PaymentState::COLLECTED : PaymentState::IN_REVIEW,
            default => PaymentState::UNKNOWN,
        };
    }

    /** Whole dinars, null where nothing is said or something that is no such amount. */
    private static function dinars(string $text): ?int
    {
        if (preg_match('/^\d{1,15}(\.\d+)?$/D', $text) !== 1) {
            return null;
        }
        try {
            return ExactAmount::of(amount: $text, currency: FibConnector::CURRENCY, places: FibConnector::PLACES)->units;
        } catch (AmountNotExact) {
            return null;
        }
    }
}
