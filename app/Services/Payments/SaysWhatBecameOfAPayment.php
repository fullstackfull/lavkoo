<?php

namespace App\Services\Payments;

use App\Models\PaymentRequest;

/**
 * A gateway that can be asked about a payment whose customer never came back.
 *
 * The question takes nothing and gives nothing back: a payment that is only agreed to, or whose money is only held, is left as it stands.
 */
interface SaysWhatBecameOfAPayment
{
    /** What the gateway says of this payment, and unknown where it cannot say or nothing was kept to ask it with. */
    public function whatBecameOf(PaymentRequest $payment): GatewayTransactionState;
}
