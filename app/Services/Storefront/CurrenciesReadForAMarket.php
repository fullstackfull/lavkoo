<?php

namespace App\Services\Storefront;

use App\Models\Currency;
use Closure;
use Illuminate\Container\Attributes\Scoped;

/**
 * The rows of `currencies` the money helpers read while a market's money is in force, each read once for a request.
 *
 * A list that prints the products of several countries puts the market of each in force for one amount and takes it out again, and what the helpers
 * keep in the session is put back with it ({@see StorefrontCurrency::within()}). So the next amount found the session without the currency it needed
 * and read the same rows again: two statements or more for every price on the page.
 *
 * Scoped and not a singleton, because one of the figures is a rate: a queue worker drops what is kept here before each job, and a currency that is
 * saved or removed drops it through cacheRemoveByType(). Outside a market nothing is kept, and the helpers read what they always read.
 */
#[Scoped]
final class CurrenciesReadForAMarket
{
    /** @var array<string, Currency|float|int|null> */
    private array $read = [];

    public function __construct(private readonly StorefrontCurrency $storefrontCurrency)
    {
    }

    public function ofId(int|string|null $id): ?Currency
    {
        return $this->once(row: "id:{$id}", read: static fn (): ?Currency => Currency::find($id));
    }

    public function rateOf(string $currencyCode): float|int
    {
        return $this->once(row: "rate:{$currencyCode}", read: static fn (): float|int => exchangeRate(currencyCode: $currencyCode));
    }

    public function forget(): void
    {
        $this->read = [];
    }

    private function once(string $row, Closure $read): Currency|float|int|null
    {
        if (!$this->storefrontCurrency->isWithinAMarket()) {
            return $read();
        }

        if (!array_key_exists($row, $this->read)) {
            $this->read[$row] = $read();
        }

        return $this->read[$row];
    }
}
