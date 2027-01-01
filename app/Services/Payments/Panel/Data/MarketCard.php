<?php

namespace App\Services\Payments\Panel\Data;

/** A market of this shop as the pages of paying show it, with the company that sells in it. */
final readonly class MarketCard
{
    public function __construct(
        public string $key,
        public string $name,
        public string $flag,
        public string $currency,
        public int $places,
        public ?int $companyId,
        public ?string $companyName,
    ) {
    }
}
