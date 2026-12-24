<?php

namespace App\Services\Payments;

use App\Models\PaymentRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * What is written down of a return that left its payment as it was (D2-11).
 *
 * An outcome that is not known settles nothing and fails nothing, and the money may have moved all the same. The customer reads "not confirmed" and the
 * payment stays open, so a person has to be able to look it up at the gateway: which payment of the shop's, under which reference of the gateway's.
 */
final class GatewayReturnLog
{
    /** Part of what is written down comes with a request, and none of these fields is longer than this at any gateway. */
    private const LONGEST_FIELD = 100;

    /**
     * @param string $gateway the key this shop stores the gateway's settings and payments under
     * @param string $reference what the gateway calls the transaction, empty while it has not said
     * @param string $status the gateway's own word for what became of it, empty where it gave no answer
     */
    public static function leftOpen(string $gateway, PaymentRequest $payment, GatewayTransactionState $state, string $reference, string $status): void
    {
        if (!$state->isUnknown()) {
            return;
        }

        Log::warning('gateway.outcome_is_not_known', [
            'gateway' => $gateway,
            'payment' => $payment->id,
            'reference' => Str::limit($reference, self::LONGEST_FIELD),
            'status' => Str::limit($status, self::LONGEST_FIELD),
        ]);
    }

    /** A return that carries a signature which is not the gateway's: a stranger's, or the gateway's own while the key saved here is another one. */
    public static function doesNotHold(string $gateway, PaymentRequest $payment, string $reference): void
    {
        Log::warning($gateway . '.return_does_not_hold', ['payment' => $payment->id, 'reference' => Str::limit($reference, self::LONGEST_FIELD)]);
    }
}
