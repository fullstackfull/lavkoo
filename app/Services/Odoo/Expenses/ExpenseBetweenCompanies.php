<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseState;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpenseShare;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;

/** Writes down the paper by which one company hands its part of an expense to another. The shop makes no such paper: it is told of the one the accountants made. */
final readonly class ExpenseBetweenCompanies
{
    public function __construct(private ExpenseAccess $access, private ExpenseMoney $money, private ExpenseHistory $history)
    {
    }

    public function writeThePaper(ShopExpenseShare $share, string $number, string $day, string $amount, Admin $admin): void
    {
        DB::transaction(function () use ($share, $number, $day, $amount, $admin): void {
            $expense = ShopExpense::query()->whereKey($share->expense_id)->lockForUpdate()->firstOrFail();
            $locked = $expense->shares()->whereKey($share->id)->firstOrFail();
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Send, country: $expense->country);
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Send, country: $locked->country);
            if (!$locked->is_between_companies || $expense->state !== ExpenseState::Approved || $locked->paper_number !== null || trim($number) === '') {
                throw new ExpenseRefusedException(reason: 'expense_paper_between_companies_after_approval');
            }
            $currency = $this->money->currencyOf(country: $locked->country);
            $received = $this->money->read(typed: $amount, currency: $currency);
            if (!$received->isPositive() || ($currency === $expense->currency && !$received->equals(Money::of((string) $locked->cost)))) {
                throw new ExpenseRefusedException(reason: 'expense_paper_says_another_amount');
            }
            $locked->forceFill(['paper_number' => trim($number), 'paper_on' => $day, 'paper_by' => $admin->id, 'received_cost' => $received->toStorage()])->save();
            $this->history->tell(expense: $expense, what: 'handed_to_another_company', admin: $admin, facts: ['country' => $locked->country, 'paper' => trim($number)]);
        });
    }
}
