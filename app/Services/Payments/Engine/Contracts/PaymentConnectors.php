<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\GatewayDescription;

/** Every gateway of this shop under one key: those with a connector, those still on their own controller, those that are only a name, and the ways by hand. */
interface PaymentConnectors
{
    /** @return array<string, GatewayDescription> by key */
    public function all(): array;

    /** An older spelling answers with the gateway it means. */
    public function describe(string $key): ?GatewayDescription;

    public function connector(string $key): ?PaymentConnector;
}
