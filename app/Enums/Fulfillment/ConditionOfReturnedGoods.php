<?php

namespace App\Enums\Fulfillment;

/** What somebody saw when they looked at goods that came back. Only what is sealed goes on sale again. */
enum ConditionOfReturnedGoods: string
{
    case Sealed = 'sealed';
    case Opened = 'opened';
    case Damaged = 'damaged';
    case Expired = 'expired';
    case Missing = 'missing';

    public function mayBeSoldAgain(): bool
    {
        return $this === self::Sealed;
    }

    public function labelKey(): string
    {
        return 'returned_goods_' . $this->value;
    }
}
