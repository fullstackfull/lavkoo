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

    /** What a part of the page wears that is counted in one of the currencies. */
    public function marks(mixed $countedIn): HtmlString
    {
        return new HtmlString($this->isMany()
            ? 'data-k-of="' . e(self::keyOf(countedIn: $countedIn)) . '"' . ($this->isOpen(countedIn: $countedIn) ? '' : ' hidden')
            : '');
    }
}
