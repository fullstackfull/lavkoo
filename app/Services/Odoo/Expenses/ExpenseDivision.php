<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ShareKind;
use App\Exceptions\ExpenseRefusedException;
use App\Models\ShopExpense;
use App\Models\ShopExpenseShare;
use App\Services\OperationalCosts\Support\Money;
use InvalidArgumentException;

/**
 * Who bears an expense. The parts of a divided expense are whole coins of its currency and add up to it exactly; what nobody was given stays in sight as undivided.
 *
 * Within one company a part is only a way of looking at the cost. A part of another company moves nothing by itself: it stays a cost of the company that got the bill
 * until a paper between the two is written down.
 */
final readonly class ExpenseDivision
{
    public function __construct(private ExpenseMoney $money)
    {
    }

    /**
     * @param list<array{kind: string, country?: string|null, target?: string|null, percent?: string|null, amount?: string|null}> $asked all by percentage, or all by amount
     * @return list<array<string, mixed>> the rows, not kept yet
     */
    public function parts(array $asked, string $country, string $currency, Money $total, Money $cost): array
    {
        $asked = array_values(array_filter($asked, static fn (array $part): bool => filled($part['percent'] ?? null) || filled($part['amount'] ?? null)));
        if ($asked === []) {
            return [];
        }
        $byPercent = array_filter($asked, static fn (array $part): bool => filled($part['percent'] ?? null));
        if ($byPercent !== [] && count($byPercent) !== count($asked)) {
            throw new ExpenseRefusedException(reason: 'expense_divide_by_percent_or_by_amount');
        }
        $decimals = $this->money->decimalsOf(currency: $currency);
        [$amounts, $percents] = $byPercent === [] ? $this->byAmount(asked: $asked, currency: $currency, total: $total) : $this->byPercent(asked: $asked, total: $total, decimals: $decimals);
        $costs = $this->costsOf(amounts: $amounts, total: $total, cost: $cost, decimals: $decimals);

        $seen = [];
        $rows = [];
        foreach ($asked as $index => $part) {
            $kind = ShareKind::tryFrom((string) ($part['kind'] ?? '')) ?? throw new ExpenseRefusedException(reason: 'expense_a_part_names_nobody');
            $bearer = $kind === ShareKind::Shop ? (string) ($part['country'] ?? '') : $country;
            $target = $kind === ShareKind::Shop ? null : trim((string) ($part['target'] ?? ''));
            if ($target === '' || ($kind === ShareKind::Shop && !in_array($bearer, ExpenseAccess::companies(), true))) {
                throw new ExpenseRefusedException(reason: 'expense_a_part_names_nobody');
            }
            if (isset($seen[$kind->value . '|' . $bearer . '|' . $target])) {
                throw new ExpenseRefusedException(reason: 'expense_a_part_is_named_twice');
            }
            $seen[$kind->value . '|' . $bearer . '|' . $target] = true;
            if (!$amounts[$index]->isPositive()) {
                throw new ExpenseRefusedException(reason: 'expense_a_part_is_nothing');
            }
            $rows[] = [
                'kind' => $kind->value,
                'country' => $bearer,
                'target' => $target,
                'percent' => $percents[$index] ?? null,
                'amount' => $amounts[$index]->toStorage(),
                'cost' => $costs[$index]->toStorage(),
                'is_between_companies' => $bearer !== $country,
            ];
        }
        if (count(array_unique(array_column($rows, 'kind'))) > 1) {
            throw new ExpenseRefusedException(reason: 'expense_divide_in_one_way');
        }

        return $rows;
    }

    /** What of an expense nobody was given to bear. */
    public function undivided(ShopExpense $expense): Money
    {
        return Money::of($expense->total)->minus(Money::sum($expense->shares->map(static fn (ShopExpenseShare $share): string => (string) $share->amount)));
    }

    /**
     * @param list<array<string, mixed>> $asked
     * @return array{0: list<Money>, 1: list<string>}
     */
    private function byPercent(array $asked, Money $total, int $decimals): array
    {
        try {
            $percents = array_map(static fn (array $part): Money => Money::of((string) $part['percent']), $asked);
        } catch (InvalidArgumentException) {
            throw new ExpenseRefusedException(reason: 'expense_an_amount_is_not_a_number');
        }
        $sum = Money::sum($percents);
        if ($sum->compareTo(100) > 0 || array_filter($percents, static fn (Money $percent): bool => $percent->isNegative()) !== []) {
            throw new ExpenseRefusedException(reason: 'expense_the_parts_are_more_than_the_whole');
        }
        $divided = $total->times($sum)->dividedBy(100, 12)->round($decimals);
        $exact = array_map(static fn (Money $percent): Money => $total->times($percent)->dividedBy(100, 12), $percents);

        return [$divided->acrossParts(exactParts: $exact, scale: $decimals), array_map(static fn (Money $percent): string => $percent->toStorage(), $percents)];
    }

    /**
     * @param list<array<string, mixed>> $asked
     * @return array{0: list<Money>, 1: array{}}
     */
    private function byAmount(array $asked, string $currency, Money $total): array
    {
        $amounts = array_map(fn (array $part): Money => $this->money->read(typed: $part['amount'] ?? null, currency: $currency), $asked);
        if (Money::sum($amounts)->compareTo($total) > 0) {
            throw new ExpenseRefusedException(reason: 'expense_the_parts_are_more_than_the_whole');
        }

        return [$amounts, []];
    }

    /**
     * @param list<Money> $amounts
     * @return list<Money>
     */
    private function costsOf(array $amounts, Money $total, Money $cost, int $decimals): array
    {
        $exact = array_map(static fn (Money $amount): Money => $amount->times($cost)->dividedBy($total, 12), $amounts);
        $divided = Money::sum($amounts)->times($cost)->dividedBy($total, 12)->round($decimals);

        return $divided->acrossParts(exactParts: $exact, scale: $decimals);
    }
}
