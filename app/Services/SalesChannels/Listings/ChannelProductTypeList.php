<?php

namespace App\Services\SalesChannels\Listings;

use Carbon\CarbonImmutable;

/** A channel's own product types, as it gave them for one account, and when it did. */
final readonly class ChannelProductTypeList
{
    /** @param array<int|string, string> $types the value a listing carries => the channel's own name for it */
    public function __construct(
        public array $types,
        public CarbonImmutable $readAt,
    ) {
    }

    public function has(string $productType): bool
    {
        return array_key_exists($productType, $this->types);
    }
}
