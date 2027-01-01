<?php

namespace App\Services\Payments\Engine\Move;

/** A gateway a person wants moved in one market, with what the old settings cannot say. */
final readonly class MoveAsked
{
    /**
     * @param int|null $owner whose merchant account the keys of the shared settings are of
     * @param string|null $merchant the merchant's number at the provider, where it is known
     */
    public function __construct(public string $gateway, public string $market, public ?int $owner = null, public ?string $region = null, public ?string $merchant = null)
    {
    }
}
