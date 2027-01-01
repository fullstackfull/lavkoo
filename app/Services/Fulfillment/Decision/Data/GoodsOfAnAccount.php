<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Services\Fulfillment\Support\ProviderConfig;

/** Goods of a line, with the account that supplies them and how they leave it. */
final readonly class GoodsOfAnAccount
{
    /**
     * @param ProviderConfig|null $account null where the account that supplies them cannot be opened
     * @param bool $isFurther whether it is an account the company has beside the one of the shop's country
     */
    public function __construct(public ?ProviderConfig $account, public bool $isFurther, public ?string $from, public ?string $service, public bool $mayBePaidAtTheDoor = true)
    {
    }
}
