<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Services\Storefront\StorefrontCurrency;

/** The amounts of one market in its own currency. An empty one is none: no smallest order, no free shipping, no limit that was decided. */
class MarketAmountsRequest extends StorefrontDefaultRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_fill_keys(StorefrontCurrency::STOREFRONT_AMOUNTS, ['nullable', 'string', 'max:18', 'regex:/^\d+(\.\d+)?$/']);
    }

    /** @return array<string, ?string> the amounts the form asked for; null takes one away */
    public function amounts(): array
    {
        return array_map(
            static fn (?string $amount): ?string => $amount === null || trim($amount) === '' ? null : trim($amount),
            array_intersect_key($this->validated(), array_flip(StorefrontCurrency::STOREFRONT_AMOUNTS)),
        );
    }
}
