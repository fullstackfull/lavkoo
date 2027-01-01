<?php

namespace App\Enums\Expenses;

enum ExpenseAnswer: string
{
    case Closed = 'closed';
    case StaysACost = 'stays_a_cost';
    case ByValue = 'by_value';
    case ByQuantity = 'by_quantity';
    case Elsewhere = 'elsewhere';
    case MonthlyTotal = 'monthly_total';
    case ByTheAccountants = 'by_the_accountants';
    case AtCost = 'at_cost';
    case WithAMargin = 'with_a_margin';

    /** Whether the shop may do something by it. The others say that it may not, and that somebody has decided so. */
    public function opensSomething(): bool
    {
        return in_array($this, [self::ByValue, self::ByQuantity, self::MonthlyTotal, self::AtCost, self::WithAMargin], true);
    }

    public function label(): string
    {
        return translate('expense_answer_' . $this->value);
    }
}
