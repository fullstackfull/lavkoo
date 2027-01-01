<?php

namespace App\Services\Fulfillment\OwnGoods;

/** What a company needs to know of one parcel beside the shared book, in its own words, and what it asks for it. */
final readonly class FactsOfAParcel
{
    /** @param array<string, mixed> $columns read by nobody but the company's own connector */
    public function __construct(public array $columns, public string $service = '', public ?float $price = null, public ?string $currency = null)
    {
    }
}
