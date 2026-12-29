<?php

namespace App\Services\Reports;

use Illuminate\Support\HtmlString;

/**
 * The currencies of one report page. Every total is printed once in each of them and none is ever added to another; the page shows one currency at a
 * time, and this says which part belongs to which and which one is open first. A page in one currency has nothing to choose, and says nothing.
 */
final class MoneyOnThePage
{
    /** @param array<string, string> $codes the currency code by the key of its block, in the order of the blocks */
    private function __construct(private readonly array $codes, public readonly string $opened)
    {
    }

    /** @param iterable<mixed> $blocks whatever records the currency and the rate its amounts were made at */
    public static function of(iterable $blocks): self
    {
        $codes = [];

        foreach ($blocks as $block) {
            $codes[self::keyOf(countedIn: $block)] = orderCurrencyCode(order: $block);
        }

        return new self(codes: $codes, opened: (string) (array_search(getCurrencyCode(), $codes, true) ?: array_key_first($codes)));
    }

    public static function keyOf(mixed $countedIn): string
    {
        $rate = data_get($countedIn, 'currency_rate');

        return strtoupper(trim((string) data_get($countedIn, 'currency_code'))) . '|' . (is_numeric($rate) ? (float) $rate : '');
    }

    public function isMany(): bool
    {
        return count($this->codes) > 1;
    }

    /** @return array<string, string> */
    public function codes(): array
    {
        return $this->codes;
    }

    public function isOpen(mixed $countedIn): bool
    {
        return !$this->isMany() || self::keyOf(countedIn: $countedIn) === $this->opened;
    }

    /** The country that trades in the currency, where it is the only one, so that a line can be called by it. A shop that is closed today still sold in its money. */
    public static function countryOf(mixed $countedIn): ?string
    {
        $countries = self::countriesOf(countedIn: $countedIn);

        return count($countries) === 1 ? $countries[0] : null;
    }

    /** @return list<string> every country that trades in the currency, in the order of the markets */
    public static function countriesOf(mixed $countedIn): array
    {
        $code = orderCurrencyCode(order: $countedIn);

        return array_map(strval(...), array_keys(array_filter((array) config('gcc.storefronts.countries'), static fn (array $shop): bool => ($shop['currency'] ?? null) === $code && !isset($shop['country']))));
    }

    /** What a part of the page wears that is counted in one of the currencies. */
    public function marks(mixed $countedIn): HtmlString
    {
        return new HtmlString($this->isMany()
            ? 'data-k-of="' . e(self::keyOf(countedIn: $countedIn)) . '"' . ($this->isOpen(countedIn: $countedIn) ? '' : ' hidden')
            : '');
    }
}
