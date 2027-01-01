<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\ChosenWay;
use Illuminate\Container\Attributes\Singleton;

/**
 * Some numbers stay open at the provider until their own end, whoever asks. Whoever takes one cannot go over to another way before that, so it is said to
 * them before they choose it, and to the person who lets them pay another way all the same.
 */
#[Singleton]
final class WhatNobodyCanEnd
{
    public function __construct(private readonly PaymentConnectors $connectors)
    {
    }

    /** What the connector says of its ways; and a number of one that ends nothing at all. */
    public function is(string $gateway, ?ChosenWay $way): bool
    {
        $described = $this->connectors->describe($gateway);

        return $way !== null && $described !== null && ($described->isAmong(way: $way, ways: $described->nobodyEnds)
            || ($way->kind === PaymentMethodKind::PAY_CODE && !$this->connectors->connector($gateway) instanceof EndsWhatWaits));
    }

    /** One the customer holds now and nobody can take back from them. */
    public function isHeld(PaymentAttempt $attempt): bool
    {
        return $attempt->mayBePaidElsewhere() && $this->is(gateway: $attempt->gateway, way: $attempt->chosenWay());
    }
}
