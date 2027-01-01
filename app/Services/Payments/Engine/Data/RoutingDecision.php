<?php

namespace App\Services\Payments\Engine\Data;

/** The answer to one context: what is offered, in the order it is shown, and what is not. An empty list means there is no way to pay, not "ask elsewhere". */
final readonly class RoutingDecision
{
    /**
     * @param list<RoutingOffer> $offers
     * @param list<RoutingExclusion> $excluded
     * @param int $version the settings this was decided by; a payment is started only while they are still the ones in force
     */
    public function __construct(public array $offers, public array $excluded, public int $version)
    {
    }

    public function offerOf(string $gateway): ?RoutingOffer
    {
        foreach ($this->offers as $offer) {
            if ($offer->gateway === $gateway) {
                return $offer;
            }
        }

        return null;
    }
}
