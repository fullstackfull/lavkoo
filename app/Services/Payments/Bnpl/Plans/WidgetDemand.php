<?php

namespace App\Services\Payments\Bnpl\Plans;

/** What a provider demands to be shown, and the official text that says so. */
final readonly class WidgetDemand
{
    /**
     * @param string $words a translation key
     * @param string $source the address of the official text
     * @param string $readOn when it was read, Y-m-d
     */
    public function __construct(public string $words, public string $source, public string $readOn, public bool $onProduct = true, public bool $inCart = false)
    {
    }

    public function isFor(string $place): bool
    {
        return $place === PriceShown::CART ? $this->inCart : $this->onProduct;
    }
}
