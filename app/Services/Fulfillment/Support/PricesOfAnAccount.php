<?php

namespace App\Services\Fulfillment\Support;

/**
 * What an account of a carrier says its goods cost, against what a product of ours is priced in.
 *
 * Neither figure names a currency: the account's are in what the account settles in, and a product's are in the money of the shop it is sold in.
 * Where the two are one money a figure is converted between them as it always was. Where they are not, no figure can be made of the other, and it is
 * left out rather than read as if it were: five dinars listed by a warehouse are not a price of five riyals.
 */
final class PricesOfAnAccount
{
    /** The setting of an account whose catalogue is stated in another currency than it settles in. One that keeps none states it in that. */
    public const CATALOGUE_CURRENCY = 'catalogue_currency';

    /** @param non-empty-list<string> $settlesIn */
    private function __construct(private readonly ProviderCurrency $currency, private readonly array $settlesIn)
    {
    }

    /** @param string|null $market the country of the shop the product is sold in, null for the platform's own unit */
    public static function of(ProviderCurrency $currency, ProviderConfig $account, ?string $market): self
    {
        $stated = CurrencyCode::canonical($account->string(self::CATALOGUE_CURRENCY));

        return new self(currency: $currency->forMarket($market), settlesIn: $stated === null ? WhatACourierIsPaidIn::settledBy($account) : [$stated]);
    }

    /** The ISO code of the account's own figures. */
    public function code(): string
    {
        return $this->areInOneMoney() ? $this->currency->code() : $this->settlesIn[0];
    }

    /** A price of ours as the account would state it, or null when it states none in that money. */
    public function fromStored(float|int|string|null $stored): ?float
    {
        return $this->areInOneMoney() ? $this->currency->fromStored($stored) : null;
    }

    /** A price of the account's as a product of ours stores it, or null when it is in another money. */
    public function toStored(float|int|string|null $stated): ?float
    {
        return $this->areInOneMoney() ? $this->currency->toStored($stated) : null;
    }

    private function areInOneMoney(): bool
    {
        return in_array($this->currency->code(), $this->settlesIn, true);
    }
}
