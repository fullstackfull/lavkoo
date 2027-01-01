<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseQuestion;
use App\Enums\Expenses\ExpenseState;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpenseChoice;
use App\Models\ShopExpenseCompanyPaper;
use App\Models\ShopExpenseShare;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * The paper by which one company hands its part of an expense to another. The shop makes no such paper: it is told of the one the accountants made, and where the owner has
 * chosen how such papers are reckoned it works out beforehand which amount has to stand on it.
 */
final readonly class ExpenseBetweenCompanies
{
    public function __construct(private ExpenseAccess $access, private ExpenseMoney $money, private ExpenseHistory $history, private ExpenseChoices $choices)
    {
    }

    /** Works the amount out again as long as the paper itself is not written down. No tax is put on it: which one belongs there is asked of the accountants. */
    public function prepare(ShopExpenseShare $share, Admin $admin): ShopExpenseCompanyPaper
    {
        return DB::transaction(function () use ($share, $admin): ShopExpenseCompanyPaper {
            [$expense, $locked] = $this->lock(share: $share, admin: $admin);
            $choice = $this->choices->mustBeOpen(expense: $expense, question: ExpenseQuestion::BetweenCompanies);
            $cost = Money::of((string) $locked->cost);
            $margin = Money::of($choice->facts[ShopExpenseChoice::MARGIN] ?? '0');
            $paper = ShopExpenseCompanyPaper::query()->updateOrCreate(['share_id' => $locked->id], [
                'expense_id' => $expense->id, 'choice_id' => $choice->id, 'from_country' => $expense->country, 'to_country' => $locked->country, 'currency' => $expense->currency,
                'cost' => $cost->toStorage(), 'margin_percent' => $margin->toStorage(),
                'net' => $cost->plus((string) $cost->percent((string) $margin))->round($this->money->decimalsOf(currency: $expense->currency))->toStorage(), 'prepared_by' => $admin->id,
            ]);
            $this->history->tell(expense: $expense, what: 'paper_was_reckoned', admin: $admin, facts: ['country' => $locked->country, 'amount' => (string) $paper->net, 'currency' => $expense->currency]);

            return $paper;
        });
    }

    public function writeThePaper(ShopExpenseShare $share, string $number, string $day, string $amount, Admin $admin): void
    {
        DB::transaction(function () use ($share, $number, $day, $amount, $admin): void {
            [$expense, $locked] = $this->lock(share: $share, admin: $admin);
            if (trim($number) === '') {
                throw new ExpenseRefusedException(reason: 'expense_paper_between_companies_after_approval');
            }
            $currency = $this->money->currencyOf(country: $locked->country);
            $expected = ShopExpenseCompanyPaper::query()->where('share_id', $locked->id)->value('net') ?? $locked->cost;
            $received = $this->money->read(typed: $amount, currency: $currency);
            if (!$received->isPositive() || ($currency === $expense->currency && !$received->equals(Money::of((string) $expected)))) {
                throw new ExpenseRefusedException(reason: 'expense_paper_says_another_amount');
            }
            $locked->forceFill(['paper_number' => trim($number), 'paper_on' => $day, 'paper_by' => $admin->id, 'received_cost' => $received->toStorage()])->save();
            $this->history->tell(expense: $expense, what: 'handed_to_another_company', admin: $admin, facts: ['country' => $locked->country, 'paper' => trim($number)]);
        });
    }

    /** @return array{0: ShopExpense, 1: ShopExpenseShare} */
    private function lock(ShopExpenseShare $share, Admin $admin): array
    {
        $expense = ShopExpense::query()->whereKey($share->expense_id)->lockForUpdate()->firstOrFail();
        $locked = $expense->shares()->whereKey($share->id)->firstOrFail();
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Send, country: $expense->country);
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Send, country: $locked->country);
        if (!$locked->is_between_companies || $expense->state !== ExpenseState::Approved || $locked->paper_number !== null) {
            throw new ExpenseRefusedException(reason: 'expense_paper_between_companies_after_approval');
        }

        return [$expense, $locked];
    }
}
