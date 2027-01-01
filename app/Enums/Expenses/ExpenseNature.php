<?php

namespace App\Enums\Expenses;

/** What a paper is to the books. Only the first lowers the profit of a period; the others are something the company still holds or is owed. */
enum ExpenseNature: string
{
    case Running = 'running';
    case Prepayment = 'prepayment';
    case Asset = 'asset';
    case Deposit = 'deposit';
    case Stock = 'stock';
    case Advance = 'advance';
    case Transfer = 'transfer';

    /** A prepayment becomes a cost month by month in the books of the company, so it is not one on the day it was paid. */
    public function isRunningCost(): bool
    {
        return $this === self::Running;
    }

    public function label(): string
    {
        return translate('expense_nature_' . $this->value);
    }
}
