<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseState;
use App\Models\ShopExpense;
use App\Models\ShopExpensePayment;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What one company owes to one supplier, or to one employee who paid with their own money: each bill, correction and payment by its day, with what stays open after it. */
final readonly class ExpenseStatement
{
    public const HEADS = ['currency', 'day', 'what', 'expense', 'number', 'owed', 'paid', 'open_after'];

    public function __construct(private ExpenseMoney $money)
    {
    }

    /** @param Builder<ShopExpense> $visible what the reader may see @return Collection<int, list<string|null>> two currencies are never one balance */
    public function of(ShopExpense $expense, Builder $visible): Collection
    {
        $theirs = $visible->counted()->where(['country' => $expense->country, 'state' => ExpenseState::Approved->value, 'paid_by' => $expense->paid_by])
            ->where(match (true) {
                $expense->isPaidByAnEmployee() => ['employee_id' => $expense->employee_id],
                $expense->supplier_id !== null => ['supplier_id' => $expense->supplier_id],
                default => ['supplier_id' => null, 'party_name' => $expense->party_name],
            })->with('payments')->get();

        return $theirs->groupBy('currency')->sortKeys()->flatMap(fn (Collection $ofACurrency, string $currency): array => $this->lines(expenses: $ofACurrency, currency: $currency))->values();
    }

    /** @param Collection<int, ShopExpense> $expenses @return list<list<string|null>> */
    private function lines(Collection $expenses, string $currency): array
    {
        $decimals = $this->money->decimalsOf(currency: $currency);
        $moments = $expenses->flatMap(static fn (ShopExpense $expense): array => [
            ['day' => $expense->issued_on->toDateString(), 'order' => 0, 'what' => $expense->document_type->value, 'expense' => $expense->name(), 'number' => $expense->document_number, 'change' => Money::of((string) $expense->total)->times($expense->document_type->sign())],
            ...$expense->payments->map(static fn (ShopExpensePayment $payment): array => [
                'day' => $payment->paid_on->toDateString(), 'order' => 1, 'what' => 'payment', 'expense' => $expense->name(), 'number' => $payment->reference, 'change' => Money::of((string) $payment->amount)->times(-$expense->document_type->sign()),
            ])->all(),
        ])->sortBy([['day', 'asc'], ['order', 'asc'], ['expense', 'asc']]);

        $open = Money::zero();
        $lines = [];
        foreach ($moments as $moment) {
            $open = $open->plus($moment['change']);
            $isOwed = $moment['what'] !== 'payment';
            $amount = bcadd($isOwed ? $moment['change']->toStorage() : $moment['change']->times(-1)->toStorage(), '0', $decimals);
            $lines[] = [$currency, $moment['day'], $moment['what'], $moment['expense'], $moment['number'], $isOwed ? $amount : '', $isOwed ? '' : $amount, bcadd($open->toStorage(), '0', $decimals)];
        }

        return $lines;
    }
}
