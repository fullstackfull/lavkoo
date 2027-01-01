<?php

namespace App\Services\Payments\Iraq\FastPay;

use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;

/**
 * FastPay gives money of an order back once, and says of an order only whether it did. While one refund was sent, a second one could neither be made nor be
 * told from the first.
 */
final class EarlierRefunds
{
    private const MAY_HAVE_BEEN_SENT = [RefundState::ASKED, RefundState::WAITING, RefundState::UNKNOWN, RefundState::GIVEN_BACK];

    /** Of two asked for at one moment neither may go on; nothing was sent then, and a person asks again. */
    public function anotherMayHaveBeenSent(string $refundId, string $attemptId): bool
    {
        return PaymentAttemptRefund::query()
            ->where('attempt_id', $attemptId)
            ->whereKeyNot($refundId)
            ->whereIn('state', self::MAY_HAVE_BEEN_SENT)
            ->exists();
    }
}
