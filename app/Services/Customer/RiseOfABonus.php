<?php

namespace App\Services\Customer;

use App\Models\AddFundBonusCategories;

/**
 * How the bonus of a top-up grows with the money that is put in, as `Helpers::add_fund_to_wallet_bonus()` works it out: nothing below the least amount, a share that
 * grows from there until its cap, and level from there on. A fixed bonus is level from the first moment.
 */
final readonly class RiseOfABonus
{
    /**
     * @param float $starts the bonus of the least amount, as a share of the highest bonus there is: from 0 to 1
     * @param float|null $stopsAt the amount from which on the bonus grows no more, and null where it never grew
     */
    private function __construct(public float $starts, public ?float $stopsAt, public bool $givesNothing)
    {
    }

    public static function of(AddFundBonusCategories $bonus): self
    {
        if ($bonus->bonus_type !== 'percentage') {
            return new self(starts: 1, stopsAt: null, givesNothing: $bonus->bonus_amount <= 0);
        }

        if ($bonus->bonus_amount <= 0 || $bonus->max_bonus_amount <= 0) {
            return new self(starts: 0, stopsAt: null, givesNothing: true);
        }

        $first = $bonus->min_add_money_amount * $bonus->bonus_amount / 100;
        $isLevel = $first >= $bonus->max_bonus_amount;

        return new self(
            starts: $isLevel ? 1 : $first / $bonus->max_bonus_amount,
            stopsAt: $isLevel ? null : $bonus->max_bonus_amount / $bonus->bonus_amount * 100,
            givesNothing: false,
        );
    }
}
