<?php

namespace App\Enums\Expenses;

/** What bears a part of an expense. */
enum ShareKind: string
{
    case Shop = 'shop';
    case Department = 'department';
    case Channel = 'channel';
    case Campaign = 'campaign';
    case Product = 'product';
    case Order = 'order';

    public function label(): string
    {
        return translate('expense_share_' . $this->value);
    }
}
