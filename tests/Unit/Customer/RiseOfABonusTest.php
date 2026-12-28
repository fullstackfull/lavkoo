<?php

namespace Tests\Unit\Customer;

use App\Models\AddFundBonusCategories;
use App\Services\Customer\RiseOfABonus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The drawing of a top-up bonus says what the shop gives: where it starts, how high that is beside the most there is, and from which amount on it grows no more. */
class RiseOfABonusTest extends TestCase
{
    /** @return array<string, array{array<string, mixed>, float, ?float, bool}> */
    public static function bonuses(): array
    {
        return [
            'a tenth of 200 up to 75' => [['bonus_type' => 'percentage', 'bonus_amount' => 10, 'min_add_money_amount' => 200, 'max_bonus_amount' => 75], 20 / 75, 750.0, false],
            'a share that is at its most from the first amount' => [['bonus_type' => 'percentage', 'bonus_amount' => 50, 'min_add_money_amount' => 200, 'max_bonus_amount' => 75], 1.0, null, false],
            'the same for everybody' => [['bonus_type' => 'fixed', 'bonus_amount' => 5, 'min_add_money_amount' => 100, 'max_bonus_amount' => 0], 1.0, null, false],
            'a share with a nought as its most' => [['bonus_type' => 'percentage', 'bonus_amount' => 10, 'min_add_money_amount' => 200, 'max_bonus_amount' => 0], 0.0, null, true],
            'a share of nothing' => [['bonus_type' => 'percentage', 'bonus_amount' => 0, 'min_add_money_amount' => 200, 'max_bonus_amount' => 75], 0.0, null, true],
        ];
    }

    #[DataProvider('bonuses')]
    public function test_it_rises_as_the_shop_gives_it(array $row, float $starts, ?float $stopsAt, bool $givesNothing): void
    {
        $rise = RiseOfABonus::of(bonus: new AddFundBonusCategories($row));

        $this->assertEqualsWithDelta($starts, $rise->starts, .0001);
        $this->assertSame($stopsAt, $rise->stopsAt);
        $this->assertSame($givesNothing, $rise->givesNothing);
    }
}
