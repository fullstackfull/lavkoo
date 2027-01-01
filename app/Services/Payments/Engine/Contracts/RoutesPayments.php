<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingDecision;

/**
 * The one answer to "which ways to pay, in which order, and through whose account". The preview, the website, the app, a pay link, paying again and the
 * start of a payment all ask here. It calls no provider.
 */
interface RoutesPayments
{
    public function decide(PaymentContext $context): RoutingDecision;

    /** Is the new way of choosing in force for this gateway in this market? Where it is not, the gateway runs on its old settings, exactly as before. */
    public function governs(string $gateway, string $market): bool;
}
