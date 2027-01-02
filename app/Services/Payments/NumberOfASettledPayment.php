<?php

namespace App\Services\Payments;

use App\Models\PaymentRequest;
use Illuminate\Support\Facades\DB;

/**
 * The number a settled payment is kept under, by which its orders are found everywhere (`orders.transaction_ref`).
 *
 * It is the provider's own, as it always was. Two merchants, or two gateways, may give one number to two payments, and then the order of the first would be
 * taken for the order of the second, whose customer paid and received nothing. The second is therefore kept under the number and a mark of its own. The
 * provider's number stands whole in the attempt and in the register of confirmations.
 */
final class NumberOfASettledPayment
{
    private const LONGEST = 100;

    /** @param bool $isShared whether another merchant of the gateway is known to have given the same number */
    public static function for(string $reference, string $paymentId, bool $isShared = false): string
    {
        $isTaken = $isShared
            || PaymentRequest::query()->where('transaction_id', $reference)->where('is_paid', 1)->whereKeyNot($paymentId)->exists()
            || DB::table('orders')->where('transaction_ref', $reference)->exists();

        return $isTaken ? self::marked(reference: $reference, paymentId: $paymentId) : $reference;
    }

    /** Whether this very transaction settled the payment. */
    public static function isOf(PaymentRequest $payment, string $reference): bool
    {
        return $reference !== ''
            && in_array((string) $payment->transaction_id, [$reference, self::marked(reference: $reference, paymentId: (string) $payment->id)], true);
    }

    private static function marked(string $reference, string $paymentId): string
    {
        $mark = '-' . substr(sha1($paymentId . '|' . $reference), 0, 12);

        return substr($reference, 0, self::LONGEST - strlen($mark)) . $mark;
    }
}
