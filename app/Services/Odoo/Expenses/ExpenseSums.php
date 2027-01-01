<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseNature;
use App\Enums\Expenses\ExpenseState;
use App\Models\ShopExpense;
use App\Models\ShopExpenseBudget;
use App\Models\ShopExpenseShare;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What running one company cost over some days, in its own currency.
 *
 * Only approved running costs count, each once. What is still waiting, what has no known rate, what may stand in the cost of the sales already and what nobody was given to
 * bear are said beside the sum and never put into it in silence.
 */
final readonly class ExpenseSums
{
    public function __construct(private ExpenseMoney $money)
    {
    }

    /**
     * @return array{
     *     currency: string, cost: Money, undivided: Money, waiting: Money, waiting_count: int, unknown_rate: int, unclear: Money, unclear_count: int, in_cost_of_sales: Money,
     *     handed_on: Money, taken_over: Money, not_costs: array<string, Money>, by_category: array<string, Money>, by_bearer: list<array{kind: string, name: string|null, cost: Money}>
     * }
     */
    public function of(string $country, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sums = [
            'currency' => $this->money->currencyOf(country: $country), 'cost' => Money::zero(), 'undivided' => Money::zero(), 'waiting' => Money::zero(), 'waiting_count' => 0, 'unknown_rate' => 0,
            'unclear' => Money::zero(), 'unclear_count' => 0, 'in_cost_of_sales' => Money::zero(), 'handed_on' => Money::zero(), 'taken_over' => Money::zero(),
            'not_costs' => [], 'by_category' => [], 'by_bearer' => [],
        ];
        $bearers = [];
        foreach ($this->between(country: $country, from: $from, to: $to)->with('shares')->lazyById() as $expense) {
            $this->add(sums: $sums, bearers: $bearers, expense: $expense);
        }
        foreach ($this->takenOver(country: $country, from: $from, to: $to) as $share) {
            $cost = Money::of((string) $share->received_cost);
            $sums['taken_over'] = $sums['taken_over']->plus($cost);
            $sums['cost'] = $sums['cost']->plus($cost);
            $category = $share->expense->category->value;
            $sums['by_category'][$category] = ($sums['by_category'][$category] ?? Money::zero())->plus($cost);
        }
        uasort($sums['by_category'], static fn (Money $a, Money $b): int => $b->compareTo($a));
        uasort($bearers, static fn (array $a, array $b): int => $b['cost']->compareTo($a['cost']));
        $sums['by_bearer'] = array_values($bearers);

        return $sums;
    }

    /**
     * What was planned for the days beside what was spent.
     *
     * @return Collection<int, array{budget: ShopExpenseBudget, spent: Money, is_over: bool}>
     */
    public function budgets(string $country, CarbonImmutable $month): Collection
    {
        return ShopExpenseBudget::query()->where('country', $country)->whereIn('period', [$month->format('Y-m'), $month->format('Y')])->orderBy('period')->orderBy('category')->get()
            ->map(function (ShopExpenseBudget $budget) use ($country, $month): array {
                $isYear = strlen($budget->period) === 4;
                $spent = $this->of(country: $country, from: $isYear ? $month->startOfYear() : $month->startOfMonth(), to: $isYear ? $month->endOfYear() : $month->endOfMonth())['by_category'][$budget->category] ?? Money::zero();

                return ['budget' => $budget, 'spent' => $spent, 'is_over' => $spent->compareTo((string) $budget->amount) > 0];
            });
    }

    /**
     * The expenses of every category that cost more than was planned for its month or its year, of this year and the one before.
     *
     * @param Builder<ShopExpense> $expenses
     *
     * @return Builder<ShopExpense>
     */
    public function onlyOverBudget(Builder $expenses): Builder
    {
        $over = $this->overspent();
        $running = $expenses->counted()->where(['state' => ExpenseState::Approved->value, 'nature' => ExpenseNature::Running->value]);

        return $over === [] ? $running->whereKey([]) : $running->where(static function (Builder $any) use ($over): void {
            foreach ($over as $budget) {
                [$from, $to] = self::daysOf(period: $budget->period);
                $any->orWhere(static fn (Builder $one): Builder => $one->where(['country' => $budget->country, 'category' => $budget->category])->whereDate('issued_on', '>=', $from)->whereDate('issued_on', '<=', $to));
            }
        });
    }

    /** @return list<ShopExpenseBudget> */
    private function overspent(): array
    {
        $over = [];
        $plans = ShopExpenseBudget::query()->where('period', '>=', (string) (today()->year - 1))->get()->groupBy(static fn (ShopExpenseBudget $budget): string => $budget->country . '|' . $budget->period);
        foreach ($plans as $ofAPeriod) {
            [$from, $to] = self::daysOf(period: $ofAPeriod[0]->period);
            $spent = $this->of(country: $ofAPeriod[0]->country, from: $from, to: $to)['by_category'];
            foreach ($ofAPeriod as $budget) {
                if (($spent[$budget->category] ?? Money::zero())->compareTo((string) $budget->amount) > 0) {
                    $over[] = $budget;
                }
            }
        }

        return $over;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function daysOf(string $period): array
    {
        $isYear = strlen($period) === 4;
        $from = CarbonImmutable::createFromFormat('!Y-m', $isYear ? $period . '-01' : $period);

        return [$from, $isYear ? $from->endOfYear() : $from->endOfMonth()];
    }

    /** Whether this expense, once it counts, takes its category over what was planned for its month or its year. */
    public function takesItOver(ShopExpense $expense): ?ShopExpenseBudget
    {
        if (!$expense->nature->isRunningCost() || $expense->company_cost === null) {
            return null;
        }
        $mine = $expense->state === ExpenseState::Approved ? Money::zero() : Money::of((string) $expense->company_cost)->times($expense->document_type->sign());
        foreach ($this->budgets(country: $expense->country, month: CarbonImmutable::parse($expense->issued_on)) as $line) {
            if ($line['budget']->category === $expense->category->value && $line['spent']->plus($mine)->compareTo((string) $line['budget']->amount) > 0) {
                return $line['budget'];
            }
        }

        return null;
    }

    /** @return Builder<ShopExpense> */
    private function between(string $country, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return ShopExpense::query()->counted()->where('country', $country)->whereDate('issued_on', '>=', $from)->whereDate('issued_on', '<=', $to);
    }

    /** @param array<string, mixed> $sums @param array<string, array{kind: string, name: string|null, cost: Money}> $bearers */
    private function add(array &$sums, array &$bearers, ShopExpense $expense): void
    {
        if ($expense->company_cost === null) {
            $sums['unknown_rate']++;

            return;
        }
        $sign = $expense->document_type->sign();
        $cost = Money::of((string) $expense->company_cost)->times($sign);
        if ($expense->state !== ExpenseState::Approved) {
            $sums['waiting'] = $sums['waiting']->plus($cost);
            $sums['waiting_count']++;

            return;
        }
        if (!$expense->nature->isRunningCost()) {
            $sums['not_costs'][$expense->nature->value] = ($sums['not_costs'][$expense->nature->value] ?? Money::zero())->plus($cost);

            return;
        }
        if ($expense->cost_invoice_id !== null) {
            $sums['in_cost_of_sales'] = $sums['in_cost_of_sales']->plus($cost);

            return;
        }

        $handedOn = Money::zero();
        $parts = Money::zero();
        foreach ($expense->shares as $share) {
            $part = $this->inTheMoneyOfTheCompany(amount: (string) $share->cost, expense: $expense)->times($sign);
            $parts = $parts->plus($part);
            if ($share->is_between_companies && $share->paper_number !== null) {
                $handedOn = $handedOn->plus($part);
                continue;
            }
            $name = $share->target ?? $share->country;
            $key = $share->kind->value . '|' . $name;
            $bearers[$key] = ['kind' => $share->kind->value, 'name' => $name, 'cost' => ($bearers[$key]['cost'] ?? Money::zero())->plus($part)];
        }
        $borne = $cost->minus($handedOn);
        $sums['handed_on'] = $sums['handed_on']->plus($handedOn);
        $sums['cost'] = $sums['cost']->plus($borne);
        $sums['undivided'] = $sums['undivided']->plus($cost->minus($parts));
        $category = $expense->category->value;
        $sums['by_category'][$category] = ($sums['by_category'][$category] ?? Money::zero())->plus($borne);
        if ($expense->category->mayBeInTheCostOfSales()) {
            $sums['unclear'] = $sums['unclear']->plus($borne);
            $sums['unclear_count']++;
        }
    }

    private function inTheMoneyOfTheCompany(string $amount, ShopExpense $expense): Money
    {
        return Money::of($amount)->times((string) $expense->rate)->round($this->money->decimalsOf(currency: $expense->company_currency));
    }

    /** Parts of the expenses of other companies that a paper has handed to this one. @return Collection<int, ShopExpenseShare> */
    private function takenOver(string $country, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return ShopExpenseShare::query()->with('expense')->where(['country' => $country, 'is_between_companies' => true])->whereNotNull('received_cost')
            ->whereDate('paper_on', '>=', $from)->whereDate('paper_on', '<=', $to)
            ->whereHas('expense', static fn (Builder $expense): Builder => $expense->counted()->where(['state' => ExpenseState::Approved->value, 'nature' => ExpenseNature::Running->value]))
            ->get();
    }
}
