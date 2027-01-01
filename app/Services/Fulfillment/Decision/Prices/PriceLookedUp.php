<?php

namespace App\Services\Fulfillment\Decision\Prices;

use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\Reason;

/** A price, or why there is none: a price nobody knows is never a free delivery. */
final readonly class PriceLookedUp
{
    private function __construct(public ?KeptPrice $price, public ?Reason $why)
    {
    }

    public static function found(KeptPrice $price): self
    {
        return new self(price: $price, why: null);
    }

    public static function unknown(Reason $why): self
    {
        return new self(price: null, why: $why);
    }
}
