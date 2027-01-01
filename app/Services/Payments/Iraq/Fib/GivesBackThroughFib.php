<?php

namespace App\Services\Payments\Iraq\Fib;

use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\RefundAnswer;

/**
 * Gives a payment back whole, as the bank's own packages for shops do; its guide for the web does not speak of it. The bank answers that it took the request
 * and no more, so the money has gone back only when the status of the payment says so.
 */
final class GivesBackThroughFib
{
    /** Kept with an attempt that was made to be given back, and for how long. */
    public const KEPT = 'fib_refundable_for';

    private const ACCEPTED = 202;

    public function __construct(private readonly FibClient $fib, private readonly ReadsAFibPayment $payments)
    {
    }

    public function give(AccountInUse $account, Attempt $attempt, ExactAmount $amount): RefundAnswer
    {
        $paymentId = (string) $attempt->providerReference;
        $refusal = match (true) {
            $paymentId === '' => 'payment_has_no_number_to_ask_by',
            blank($attempt->kept[self::KEPT] ?? null) => 'refund_needs_the_contract',
            $amount->currency !== FibConnector::CURRENCY => 'another_currency',
            $amount->units !== $attempt->route->units => 'only_the_whole_payment_goes_back',
            default => null,
        };
        if ($refusal !== null) {
            return self::notSent($refusal);
        }
        $status = $this->payments->statusOf(account: $account, paymentId: $paymentId);
        if ($status !== 'PAID') {
            return self::standingOf(status: $status, paymentId: $paymentId) ?? self::notSent($status === null ? 'nobody_says_how_the_payment_stands' : 'payment_is_' . strtolower($status));
        }

        $reply = $this->fib->refund(account: $account, paymentId: $paymentId);

        return match (true) {
            $reply === null => self::notSent('token_not_given'),
            $reply->status === self::ACCEPTED => $this->read(account: $account, paymentId: $paymentId),
            $reply->isTurnedDown() => new RefundAnswer(state: RefundState::REFUSED, said: $reply->said('refund')),
            default => new RefundAnswer(state: RefundState::UNKNOWN, reference: $paymentId, said: $reply->said('refund')),
        };
    }

    /** That the status still says PAID is no refusal: nobody published that it changes, so a person may have to say what became of it. */
    public function read(AccountInUse $account, string $paymentId): RefundAnswer
    {
        $status = $this->payments->statusOf(account: $account, paymentId: $paymentId);

        return self::standingOf(status: $status, paymentId: $paymentId)
            ?? new RefundAnswer(state: RefundState::UNKNOWN, reference: $paymentId, said: $status === null ? 'refund_not_told' : 'asked_for_and_not_told_as_done');
    }

    private static function standingOf(?string $status, string $paymentId): ?RefundAnswer
    {
        return match ($status) {
            ReadsAFibPayment::REFUNDED => new RefundAnswer(state: RefundState::GIVEN_BACK, reference: $paymentId, said: 'status_refunded'),
            ReadsAFibPayment::REFUND_REQUESTED => new RefundAnswer(state: RefundState::WAITING, reference: $paymentId, said: 'status_refund_requested'),
            default => null,
        };
    }

    private static function notSent(string $why): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $why);
    }
}
