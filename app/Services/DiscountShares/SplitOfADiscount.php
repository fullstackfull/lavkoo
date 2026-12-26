<?php

namespace App\Services\DiscountShares;

/**
 * How an amount of a discount is divided, in whole coins of the order's currency and by the largest remainder, so that the parts are the amount again.
 *
 * What is smaller than a coin is money nobody can pay by itself. Where an amount holds some, as a percentage of a price does, it stays in one place: with the
 * heaviest line when an amount is spread over lines, and with the platform when a discount is shared with a shop.
 */
final class SplitOfADiscount
{
    /** Below this a difference is the arithmetic of the machine and never money. */
    private const NOISE = 1e-7;

    private const DECIMALS_KEPT = 12;

    /**
     * An amount over the lines that carry it, by weight. Equal remainders are settled by the order of the lines.
     *
     * @param array<int|string, float|int> $weights
     * @return array<int|string, float> by the keys of the weights
     */
    public static function over(float $amount, array $weights, int $decimals): array
    {
        $total = array_sum($weights);
        if ($total <= 0) {
            $first = array_key_first($weights);

            return array_map(static fn (int|string $line): float => $line === $first ? $amount : 0.0, array_combine(array_keys($weights), array_keys($weights)));
        }

        $scale = 10 ** $decimals;
        $coins = self::wholeCoins($amount * $scale);
        $parts = self::byLargestRemainder(
            coins: $coins,
            exact: array_map(static fn (float|int $weight): float => $coins * $weight / $total, $weights),
        );

        $heaviest = array_search(max($weights), $weights, true);
        $lessThanACoin = $amount - $coins / $scale;

        return self::map($parts, static fn (int $part, int|string $line): float => round(
            $part / $scale + ($line === $heaviest ? $lessThanACoin : 0),
            self::DECIMALS_KEPT,
        ));
    }

    /**
     * The discount of each line, between the platform and the shop that sold it.
     *
     * The shop's part is settled once for all the lines and then laid on them, so an order of many small lines costs it no more than one line of the same
     * discount. A line gives the shop no more than its own discount, and the platform bears what is left of it.
     *
     * @param array<int|string, float> $discounts
     * @return array<int|string, array{platform: float, shop: float}>
     */
    public static function betweenThePlatformAndTheShop(array $discounts, float $shopPercent, int $decimals): array
    {
        if ($shopPercent <= 0 || $shopPercent >= 100) {
            return array_map(
                static fn (float $discount): array => $shopPercent <= 0 ? ['platform' => $discount, 'shop' => 0.0] : ['platform' => 0.0, 'shop' => $discount],
                $discounts,
            );
        }

        $scale = 10 ** $decimals;
        $exact = array_map(static fn (float $discount): float => $discount * $scale * $shopPercent / 100, $discounts);
        $parts = self::byLargestRemainder(
            coins: (int) round(array_sum($exact) + self::NOISE),
            exact: $exact,
            most: array_map(static fn (float $discount): int => self::wholeCoins($discount * $scale), $discounts),
        );

        return self::map($parts, static fn (int $part, int|string $line): array => [
            'platform' => round($discounts[$line] - $part / $scale, self::DECIMALS_KEPT),
            'shop' => round($part / $scale, self::DECIMALS_KEPT),
        ]);
    }

    /**
     * @param array<int|string, float> $exact the part of each, in coins, before it is made whole
     * @param array<int|string, int>|null $most the coins each may be given at the most
     * @return array<int|string, int>
     */
    private static function byLargestRemainder(int $coins, array $exact, ?array $most = null): array
    {
        $parts = array_map(self::wholeCoins(...), $exact);
        $remainders = self::map($exact, static fn (float $part, int|string $line): float => round($part - $parts[$line], 6));
        arsort($remainders);

        $left = $coins - array_sum($parts);
        foreach (array_keys($remainders) as $line) {
            if ($left <= 0) {
                break;
            }
            if ($most === null || $parts[$line] < $most[$line]) {
                $parts[$line]++;
                $left--;
            }
        }

        return $parts;
    }

    private static function wholeCoins(float $coins): int
    {
        return (int) floor($coins + self::NOISE);
    }

    /**
     * @template T
     * @param array<int|string, mixed> $values
     * @param callable(mixed, int|string): T $callback
     * @return array<int|string, T>
     */
    private static function map(array $values, callable $callback): array
    {
        $mapped = [];
        foreach ($values as $key => $value) {
            $mapped[$key] = $callback($value, $key);
        }

        return $mapped;
    }
}
