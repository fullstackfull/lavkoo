<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\GatewayAbility;

/** What a provider says of itself in its own papers, country by country, as the code ships it. Tag `payments.abilities`. */
interface KnowsAbilities
{
    /** @return iterable<GatewayAbility> */
    public function abilities(): iterable;
}
