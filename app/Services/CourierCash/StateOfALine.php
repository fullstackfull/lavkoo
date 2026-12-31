<?php

namespace App\Services\CourierCash;

/** What a line of a courier's sheet says beside what the shop knows of its order. */
enum StateOfALine: string
{
    case Paid = 'paid';
    case Short = 'short';
    case TooMuch = 'too_much';
    case NotDeliveredHere = 'not_delivered_here';
    case OtherMoney = 'other_money';
    case Unknown = 'unknown';

    /** All the lines of the order count, on whichever sheet they stand, so that a sum paid in two parts is no difference. */
    public static function of(string $currency, ?CashOfAnOrder $cash): self
    {
        return match (true) {
            $cash === null => self::Unknown,
            $cash->currency !== $currency => self::OtherMoney,
            !$cash->hasArrived => self::NotDeliveredHere,
            $cash->left()->isPositive() => self::Short,
            $cash->left()->isNegative() => self::TooMuch,
            default => self::Paid,
        };
    }

    public function inWords(): string
    {
        return match ($this) {
            self::Paid => translate('paid_in_full'),
            self::Short => translate('less_than_was_owed'),
            self::TooMuch => translate('more_than_was_owed'),
            self::NotDeliveredHere => translate('not_delivered_in_the_shop'),
            self::OtherMoney => translate('the_order_is_in_another_currency'),
            self::Unknown => translate('no_order_was_found_for_it'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Short, self::Unknown => 'danger',
            default => 'warning',
        };
    }
}
