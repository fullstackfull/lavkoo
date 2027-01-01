<?php

namespace App\Services\Odoo\Expenses;

use App\Models\ShopExpense;
use App\Models\ShopExpenseShare;
use App\Services\OperationalCosts\Support\Money;

/** What an approval is given to: the company, the payee, the amount, what it is and who bears it. When one of these changes the seal does, and the approval falls. */
final class ExpenseSeal
{
    public static function of(ShopExpense $expense): string
    {
        $shares = $expense->shares()->get()->map(static fn (ShopExpenseShare $share): string => implode('/', [
            $share->kind->value, $share->country, $share->target, self::decimal($share->amount),
        ]))->sort()->values()->all();

        return hash('sha256', json_encode([
            $expense->country, $expense->paid_by, $expense->supplier_id, $expense->employee_id, $expense->party_name, $expense->document_type->value,
            $expense->nature->value, $expense->category->value, $expense->currency,
            self::decimal($expense->net), self::decimal($expense->discount), self::decimal($expense->tax_recoverable), self::decimal($expense->tax_not_recoverable), self::decimal($expense->total),
            self::decimal($expense->company_total), $shares,
        ], JSON_THROW_ON_ERROR));
    }

    private static function decimal(mixed $amount): ?string
    {
        return Money::ofNullable($amount)?->toStorage();
    }
}
