<?php

namespace App\Services\Payments;

use App\Models\PaymentRequest;
use Illuminate\Support\Str;

/**
 * The reference a payment is started with at a gateway that wants a new one for every attempt.
 *
 * The gateway reports it back with its confirmation, so it has to say which payment the money was for: it is the payment's own id. And a customer who
 * comes back and tries again starts the same payment a second time, which such a gateway refuses under a reference it has seen, so the id is followed by
 * something new each time.
 */
final class PaymentAttemptReference
{
    /** The length of a payment's id, which is a UUID. */
    private const ID_LENGTH = 36;

    /** Forty-five characters in all, within the fifty the shortest of the gateways that use it takes. */
    private const ATTEMPT_LENGTH = 8;

    public static function for(PaymentRequest $payment): string
    {
        return $payment->id . '-' . Str::random(self::ATTEMPT_LENGTH);
    }

    /** The payment such a reference names; empty for a reference of another making, as a payment started before this one was in use comes back with. */
    public static function paymentIdIn(string $reference): string
    {
        $id = substr($reference, 0, self::ID_LENGTH);

        return Str::isUuid($id) ? $id : '';
    }
}
