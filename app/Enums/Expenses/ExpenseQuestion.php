<?php

namespace App\Enums\Expenses;

/** What nobody but the owner decides, company by company. Until somebody answers, each is closed. */
enum ExpenseQuestion: string
{
    case CostOfGoods = 'cost_of_goods';
    case Payroll = 'payroll';
    case BetweenCompanies = 'between_companies';

    /** @return list<ExpenseAnswer> */
    public function answers(): array
    {
        return match ($this) {
            self::CostOfGoods => [ExpenseAnswer::Closed, ExpenseAnswer::StaysACost, ExpenseAnswer::ByValue, ExpenseAnswer::ByQuantity],
            self::Payroll => [ExpenseAnswer::Closed, ExpenseAnswer::Elsewhere, ExpenseAnswer::MonthlyTotal],
            self::BetweenCompanies => [ExpenseAnswer::Closed, ExpenseAnswer::ByTheAccountants, ExpenseAnswer::AtCost, ExpenseAnswer::WithAMargin],
        };
    }

    public function label(): string
    {
        return translate('expense_question_' . $this->value);
    }
}
