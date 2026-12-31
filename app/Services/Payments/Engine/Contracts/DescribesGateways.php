<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\GatewayDescription;

/** Descriptions of gateways that have no PaymentConnector: those that run on a controller of their own, names, and ways by hand. Tag `payments.gateways`. */
interface DescribesGateways
{
    /** @return iterable<GatewayDescription> */
    public function gateways(): iterable;
}
