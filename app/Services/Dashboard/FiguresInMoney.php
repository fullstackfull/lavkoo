<?php

namespace App\Services\Dashboard;

use App\Services\SellerCenter\Revenue;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;

/**
 * How figures in money are handed to a page that counts them up and draws them.
 *
 * Money of two currencies is never added: there is a block for every currency. What records no currency is read in the money the platform prints it
 * in, as everywhere else, and stands in the block of that money. Each block carries its total, what the total is written as, the total of the period
 * before it with the change between the two, and whatever lines and parts it was given.
 */
final class FiguresInMoney
{
    public function __construct(private readonly StorefrontCurrency $currency)
    {
    }

    /**
     * @param list<array{counted_in: array<string, mixed>, figures: array<string, mixed>}> $portions `figures` holds `value`, `before` (null when there is nothing to
     *        be held against) and lists of amounts by their name
     * @param array<string, mixed> $whenNothing the figures of the one block there is when nothing was sold
     * @return list<array<string, mixed>> the money of the platform's first market in front, then of the others as they are configured; a zero when nothing was sold
     */
    public function blocks(array $portions, ?string $market, array $whenNothing = ['value' => 0.0, 'before' => null]): array
    {
        $blocks = [];

        foreach ($portions as ['counted_in' => $countedIn, 'figures' => $figures]) {
            $code = orderCurrencyCode(order: $countedIn);
            $recorded = strtoupper(trim((string) ($countedIn['currency_code'] ?? '')));
            // A currency the platform no longer keeps is printed in the platform's money and is still not that money, so it is not added to it.
            $key = in_array($recorded, ['', $code], true) ? $code : $code . '|' . $recorded;
            $figures = self::each($figures, static fn (float|int $amount): float => (float) orderAmount(order: $countedIn, amount: $amount));
            $blocks[$key] = ['currency' => $code, 'figures' => isset($blocks[$key]) ? self::added(first: $blocks[$key]['figures'], second: $figures) : $figures];
        }

        $blocks = $blocks ?: [['currency' => $this->currencyToExpect(market: $market), 'figures' => $whenNothing]];
        $places = array_flip(array_values(array_unique(array_map($this->currencyToExpect(...), [null, ...StorefrontResolver::fromConfig()->configuredCountries()]))));
        uksort($blocks, static fn (string|int $first, string|int $second): int => [$places[$first] ?? PHP_INT_MAX, $first] <=> [$places[$second] ?? PHP_INT_MAX, $second]);

        return array_map(fn (array $block): array => $this->block(currencyCode: $block['currency'], figures: $block['figures']), array_values($blocks));
    }

    /** An amount that is already counted in a currency, in the words of the panel. */
    public function written(string $currencyCode, float $amount): string
    {
        return orderMoney(order: self::inItself(currencyCode: $currencyCode), amount: $amount);
    }

    /** The money of a market, or of the one the platform started in. */
    public function currencyToExpect(?string $market): string
    {
        $storefronts = StorefrontResolver::fromConfig();

        return $storefronts->currencyOf($market ?? $storefronts->defaultCountry());
    }

    /** @param array<string, mixed> $figures */
    private function block(string $currencyCode, array $figures): array
    {
        $decimals = $this->currency->decimalsWrittenIn($currencyCode);
        ['value' => $value, 'before' => $before] = $figures;

        return [
            'currency' => $currencyCode,
            'decimals' => $decimals,
            ...self::each($figures, static fn (float|int $amount): float => round($amount, $decimals)),
            'text' => $this->written(currencyCode: $currencyCode, amount: $value),
            'short' => orderMoneyAbbreviated(order: self::inItself(currencyCode: $currencyCode), amount: $value),
            'before_text' => $before === null ? null : $this->written(currencyCode: $currencyCode, amount: $before),
            'change' => $before === null ? null : Revenue::change(current: $value, previous: $before),
        ];
    }

    private static function inItself(string $currencyCode): array
    {
        return ['currency_code' => $currencyCode, 'currency_rate' => 1];
    }

    /** What is null stays null: a day that has not come has sold nothing yet, which is not a zero. */
    private static function each(array $figures, callable $change): array
    {
        return array_map(static fn (mixed $figure): mixed => match (true) {
            $figure === null => null,
            is_array($figure) => self::each($figure, $change),
            default => $change($figure),
        }, $figures);
    }

    private static function added(array $first, array $second): array
    {
        foreach ($second as $name => $figure) {
            $first[$name] = match (true) {
                is_array($figure) => self::added(first: $first[$name] ?? [], second: $figure),
                $figure === null => $first[$name] ?? null,
                default => ($first[$name] ?? 0.0) + $figure,
            };
        }

        return $first;
    }
}
