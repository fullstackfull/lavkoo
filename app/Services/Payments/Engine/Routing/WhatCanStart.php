<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Container\Attributes\Singleton;

/** Whether a payment could be started through a gateway once the new way governs it. The choice offers no other, and no other is moved. */
#[Singleton]
final class WhatCanStart
{
    public function __construct(private readonly PaymentConnectors $connectors)
    {
    }

    public function canStart(string $gateway): bool
    {
        $description = $this->connectors->describe($gateway);
        if ($description === null || !$description->standing->mayStartAPayment()) {
            return false;
        }
        if ($this->connectors->connector($gateway) !== null) {
            return $description->can(PaymentCapability::START);
        }

        // On a controller of its own it is governed only where that controller takes the money through the account it is handed, and not through the settings.
        return $description->standing === GatewayStanding::ADDON
            && $description->can(PaymentCapability::SEVERAL_ACCOUNTS)
            && isset(PaymentGatewayCatalog::startRoutes()[$gateway]);
    }
}
