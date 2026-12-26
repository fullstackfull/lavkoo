<?php

namespace Tests\Unit\DiscountShares;

use App\Services\DiscountShares\SplitOfADiscount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A discount is shared in whole coins, and its parts are the discount again to the last of them. */
class SplitOfADiscountTest extends TestCase
{
    /** @return iterable<string, array{float, list<float>, int, list<float>}> the amount, the weights, the decimals and each part */
    public static function amountsOverLines(): iterable
    {
        yield 'a riyal over three equal lines' => [1.0, [10, 10, 10], 2, [0.34, 0.33, 0.33]];
        yield 'the coin goes to the largest remainder' => [1.0, [1, 2, 4], 2, [0.14, 0.29, 0.57]];
        yield 'a dinar over three equal lines' => [1.0, [10, 10, 10], 3, [0.334, 0.333, 0.333]];
        yield 'five fils over two lines' => [0.005, [1, 1], 3, [0.003, 0.002]];
        yield 'nothing to share' => [0.0, [1, 1], 2, [0.0, 0.0]];
        yield 'a line that costs nothing carries nothing' => [2.5, [0, 5], 2, [0.0, 2.5]];
        yield 'lines that all cost nothing' => [2.5, [0, 0], 2, [2.5, 0.0]];
        yield 'less than a coin stays whole on the heaviest line' => [3.3333, [1, 2], 2, [1.11, 2.2233]];
    }

    /** @param list<float> $weights */
    #[DataProvider('amountsOverLines')]
    public function test_an_amount_is_spread_over_lines_by_the_largest_remainder(float $amount, array $weights, int $decimals, array $expected): void
    {
        $parts = SplitOfADiscount::over(amount: $amount, weights: $weights, decimals: $decimals);

        $this->assertEqualsWithDelta($expected, $parts, 1e-12);
        $this->assertEqualsWithDelta($amount, array_sum($parts), 1e-9);
    }

    /** @return iterable<string, array{array<string, float>, float, int, array<string, float>}> the discount of each line, the shop's per cent, the decimals, and the shop's part */
    public static function sharedDiscounts(): iterable
    {
        yield 'half of ten riyals' => [['a' => 10.0], 50, 2, ['a' => 5.0]];
        yield 'the shop pays a third of ten riyals' => [['a' => 10.0], 33.33, 2, ['a' => 3.33]];
        yield 'half a halala goes to the shop once for the order and not once for the line' => [['a' => 0.01, 'b' => 0.01, 'c' => 0.01], 50, 2, ['a' => 0.01, 'b' => 0.01, 'c' => 0.0]];
        yield 'dinars keep their fils' => [['a' => 1.235, 'b' => 0.617], 40, 3, ['a' => 0.494, 'b' => 0.247]];
        yield 'the shop pays all of it' => [['a' => 3.3333, 'b' => 1.0], 100, 2, ['a' => 3.3333, 'b' => 1.0]];
        yield 'the platform pays all of it' => [['a' => 3.3333], 0, 2, ['a' => 0.0]];
        yield 'less than a coin is never given to the shop' => [['a' => 0.004], 99, 2, ['a' => 0.0]];
    }

    /** @param array<string, float> $discounts */
    #[DataProvider('sharedDiscounts')]
    public function test_a_discount_is_shared_between_the_platform_and_the_shop(array $discounts, float $percent, int $decimals, array $expected): void
    {
        $shares = SplitOfADiscount::betweenThePlatformAndTheShop(discounts: $discounts, shopPercent: $percent, decimals: $decimals);

        $this->assertEqualsWithDelta($expected, array_map(static fn (array $share): float => $share['shop'], $shares), 1e-12);
        foreach ($discounts as $line => $discount) {
            $this->assertEqualsWithDelta($discount, $shares[$line]['shop'] + $shares[$line]['platform'], 1e-12);
        }
    }

    public function test_over_many_random_discounts_no_part_is_lost_negative_or_above_its_line(): void
    {
        mt_srand(20261226);
        for ($run = 0; $run < 4000; $run++) {
            $decimals = $run % 2 === 0 ? 2 : 3;
            $coin = 10 ** -$decimals;
            $lines = [];
            for ($line = mt_rand(1, 7); $line > 0; $line--) {
                $lines[$line] = mt_rand(0, 3) === 0 ? mt_rand(0, 999999) / 100000 : mt_rand(0, 90000) * $coin;
            }
            $percent = mt_rand(0, 10000) / 100;
            $shares = SplitOfADiscount::betweenThePlatformAndTheShop(discounts: $lines, shopPercent: $percent, decimals: $decimals);
            $ofTheShop = 0.0;
            foreach ($lines as $line => $discount) {
                $this->assertGreaterThanOrEqual(0.0, $shares[$line]['shop']);
                $this->assertGreaterThanOrEqual(0.0, $shares[$line]['platform']);
                $this->assertEqualsWithDelta($discount, $shares[$line]['shop'] + $shares[$line]['platform'], 1e-9);
                $ofTheShop += $shares[$line]['shop'];
            }
            $this->assertLessThanOrEqual(count($lines) * $coin, abs($ofTheShop - array_sum($lines) * $percent / 100));

            $amount = mt_rand(0, 5000000) / 10000;
            $spread = SplitOfADiscount::over(amount: $amount, weights: $lines, decimals: $decimals);
            $this->assertSame(array_keys($lines), array_keys($spread));
            $this->assertEqualsWithDelta($amount, array_sum($spread), 1e-9);
            $this->assertGreaterThanOrEqual(0.0, min($spread));
        }
    }
}
