<?php

namespace Tests\Unit\OperationalCosts;

use App\Services\OperationalCosts\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_floats_are_not_added_as_floats(): void
    {
        $this->assertSame('0.300000', Money::of(0.1)->plus(0.2)->toStorage());
        $this->assertSame('1.100000', Money::of('0.7')->plus('0.4')->toStorage());
    }

    public function test_a_split_adds_up_to_exactly_the_whole(): void
    {
        $parts = Money::of('100')->allocate(['a' => 1, 'b' => 1, 'c' => 1]);

        $this->assertSame('100.000000', Money::sum($parts)->toStorage());
        $this->assertSame(['a', 'b', 'c'], array_keys($parts));
    }

    public function test_a_weighted_split_follows_the_weights_and_still_adds_up(): void
    {
        $parts = Money::of('10.00')->allocate([1, 2, 3, 4]);

        $this->assertSame('10.000000', Money::sum($parts)->toStorage());
        $this->assertSame('1.000000', $parts[0]->toStorage());
        $this->assertSame('4.000000', $parts[3]->toStorage());
    }

    public function test_a_split_with_no_usable_weights_is_even(): void
    {
        $parts = Money::of('9')->allocate([0, 0, 0]);

        $this->assertSame(['3.000000', '3.000000', '3.000000'], array_map(static fn (Money $part): string => $part->toStorage(), $parts));
    }

    public function test_a_split_of_a_negative_amount_keeps_its_sign_and_total(): void
    {
        $parts = Money::of('-10')->allocate([1, 1, 1]);

        $this->assertSame('-10.000000', Money::sum($parts)->toStorage());
    }

    /**
     * @param array<array-key, float> $exactParts what each part comes to before any rounding
     * @param array<array-key, string> $wholeUnits what it is written as, and the parts then add up to the total
     */
    #[DataProvider('partsOfARoundedTotal')]
    public function test_parts_written_as_whole_units_add_up_to_the_rounded_total(string $total, array $exactParts, int $scale, array $wholeUnits): void
    {
        $parts = Money::of($total)->acrossParts(exactParts: $exactParts, scale: $scale);

        $this->assertSame($wholeUnits, array_map(static fn (Money $part): string => $part->toStorage(), $parts));
        $this->assertSame(Money::of($total)->toStorage(), Money::sum($parts)->toStorage());
    }

    /** @return array<string, array{0: string, 1: array<array-key, float>, 2: int, 3: array<array-key, string>}> */
    public static function partsOfARoundedTotal(): array
    {
        return [
            'equal parts give the missing units to the earliest' => ['0.50', [0.165, 0.165, 0.165], 2, ['0.170000', '0.170000', '0.160000']],
            'the unit goes to the part the cut took the most from' => ['0.78', [0.5, 0.2, 0.07, 0.005], 2, ['0.500000', '0.200000', '0.070000', '0.010000']],
            // By their size the first part would have been given 10.0048 of the 10.01 and lost the whole number of units it came with.
            'a whole number of units is left alone, however large' => ['10.01', [10.0, 0.0026, 0.0026], 2, ['10.000000', '0.010000', '0.000000']],
            'the keys are kept' => ['0.03', ['vat' => 0.016, 'fee' => 0.014], 2, ['vat' => '0.020000', 'fee' => '0.010000']],
            'the three decimals of a dinar' => ['1.502', [0.75075, 0.75075], 3, ['0.751000', '0.751000']],
            'the noise of a float is not a lost unit' => ['1.01', [1.0099999999999998], 2, ['1.010000']],
            'nothing between no parts' => ['0', [], 2, []],
        ];
    }

    public function test_a_percentage_is_exact(): void
    {
        $this->assertSame('1.500000', Money::of('10')->percent('15')->toStorage());
        $this->assertSame('2.900000', Money::of('100')->percent('2.9')->toStorage());
    }

    public function test_storage_rounds_half_up_to_six_decimals_and_display_to_two(): void
    {
        $this->assertSame('0.123457', Money::of('0.1234565')->toStorage());
        $this->assertSame('1.01', Money::of('1.005')->toDisplay());
    }

    public function test_division_by_zero_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of(1)->dividedBy(0);
    }

    public function test_text_that_is_not_a_number_is_refused_instead_of_becoming_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::of('twelve');
    }

    public function test_sum_skips_unknowns_but_the_caller_still_sees_them_as_null(): void
    {
        $this->assertSame('3.000000', Money::sum([1, null, 2])->toStorage());
        $this->assertNull(Money::ofNullable(null));
        $this->assertNull(Money::ofNullable(''));
    }
}
