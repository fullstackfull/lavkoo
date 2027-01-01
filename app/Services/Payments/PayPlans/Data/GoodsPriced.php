<?php

namespace App\Services\Payments\PayPlans\Data;

/** What the settings may ask of one product under a price, or of one line of a basket. */
final readonly class GoodsPriced
{
    /** @param list<int> $categories its category and the ones below it */
    public function __construct(public int $product, public array $categories, public int $seller, public bool $isOnOffer)
    {
    }
}
