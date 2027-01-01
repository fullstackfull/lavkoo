<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseAnswer;
use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseQuestion;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpenseChoice;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/** What the owner has decided for each company about the cost of goods, payroll and papers between companies. Nothing is assumed: no answer is a closed door. */
final readonly class ExpenseChoices
{
    /** Costs of bringing goods in. The goods themselves are bought on a purchase order and are no cost beside it. */
    public const MAY_ENTER_GOODS = [ExpenseCategory::Shipping, ExpenseCategory::CustomsClearance, ExpenseCategory::CustomsDuties, ExpenseCategory::Packaging, ExpenseCategory::Warehousing];

    private const LARGEST_MARGIN = 100;

    public function __construct(private ExpenseAccess $access)
    {
    }

    public function standing(string $country, ExpenseQuestion $question): ?ShopExpenseChoice
    {
        return ShopExpenseChoice::query()->where(['country' => $country, 'question' => $question->value])->orderByDesc('id')->first();
    }

    /** The answer that opens something for an expense of this day, or null. */
    public function open(string $country, ExpenseQuestion $question, string $day): ?ShopExpenseChoice
    {
        $choice = $this->standing(country: $country, question: $question);

        return $choice !== null && $choice->answer->opensSomething() && $choice->starts_on?->toDateString() <= $day ? $choice : null;
    }

    /** @throws ExpenseRefusedException */
    public function mustBeOpen(ShopExpense $expense, ExpenseQuestion $question): ShopExpenseChoice
    {
        return $this->open(country: $expense->country, question: $question, day: $expense->issued_on->toDateString()) ?? throw new ExpenseRefusedException(reason: 'expense_nobody_has_chosen_this');
    }

    /** @param array{starts_on?: string|null, categories?: list<string>, margin_percent?: string|null} $facts */
    public function choose(string $country, ExpenseQuestion $question, ExpenseAnswer $answer, string $reason, Admin $admin, array $facts = []): ShopExpenseChoice
    {
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Settle, country: $country);
        if (!in_array($answer, $question->answers(), true)) {
            throw new ExpenseRefusedException(reason: 'expense_that_is_no_answer_to_this');
        }
        if (trim($reason) === '') {
            throw new ExpenseRefusedException(reason: 'expense_a_reason_is_needed');
        }
        if ($answer->opensSomething() && blank($facts['starts_on'] ?? null)) {
            throw new ExpenseRefusedException(reason: 'expense_say_from_which_day');
        }

        return ShopExpenseChoice::query()->create([
            'country' => $country,
            'question' => $question,
            'answer' => $answer,
            'starts_on' => $answer->opensSomething() ? $facts['starts_on'] : null,
            'facts' => match ($answer) {
                ExpenseAnswer::ByValue, ExpenseAnswer::ByQuantity => [ShopExpenseChoice::CATEGORIES => $this->categories(named: $facts['categories'] ?? [])],
                ExpenseAnswer::WithAMargin => [ShopExpenseChoice::MARGIN => $this->margin(typed: $facts['margin_percent'] ?? null)],
                default => null,
            },
            'reason' => trim($reason),
            'decided_by' => $admin->id,
        ]);
    }

    /** @return Collection<string, ShopExpenseChoice> the last answer of each company to each question, by `country|question` */
    public function allStanding(array $countries): Collection
    {
        return ShopExpenseChoice::query()->whereIn('country', $countries)->orderBy('id')->get()->keyBy(static fn (ShopExpenseChoice $choice): string => $choice->country . '|' . $choice->question->value);
    }

    /**
     * The categories an employee is offered. Payroll is not among them until a company of theirs has opened it and their role is named for it.
     *
     * @return list<ExpenseCategory>
     */
    public function categoriesFor(?Admin $admin, ?string $country = null): array
    {
        $countries = $admin === null ? [] : ($country === null ? $this->access->countriesOf(admin: $admin) : [$country]);
        $hasPayroll = $countries !== [] && $this->access->may(admin: $admin, ability: ExpenseAbility::Payroll)
            && array_filter($countries, fn (string $one): bool => $this->standing(country: $one, question: ExpenseQuestion::Payroll)?->answer === ExpenseAnswer::MonthlyTotal) !== [];

        return array_values(array_filter(ExpenseCategory::cases(), static fn (ExpenseCategory $category): bool => $category !== ExpenseCategory::Payroll || $hasPayroll));
    }

    /** @param list<string> $named @return list<string> */
    private function categories(array $named): array
    {
        $chosen = array_values(array_intersect(array_column(self::MAY_ENTER_GOODS, 'value'), $named));

        return $chosen === [] ? throw new ExpenseRefusedException(reason: 'expense_name_the_costs_that_enter_goods') : $chosen;
    }

    private function margin(?string $typed): string
    {
        $margin = preg_match('/^\d{1,3}(\.\d{1,6})?$/', trim((string) $typed)) === 1 ? Money::of(trim((string) $typed)) : Money::zero();

        return $margin->isPositive() && $margin->compareTo(self::LARGEST_MARGIN) <= 0 ? $margin->toStorage() : throw new ExpenseRefusedException(reason: 'expense_say_which_margin');
    }
}
