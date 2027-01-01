<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\Likeness;
use App\Enums\Expenses\MatchingState;
use App\Enums\Expenses\PaymentState;
use App\Enums\Expenses\SendingState;
use App\Models\ShopExpense;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Throwable;

/** What of the expenses a page, a file or the phone asks for. */
final readonly class ExpenseFilters
{
    public const ALL = 'all';
    public const WAITING = 'waiting';
    public const DUE = 'due';
    public const OVERDUE = 'overdue';
    public const PAID = 'paid';
    public const RECURRING = 'recurring';
    public const WITHOUT_PAPER = 'without_paper';
    public const REFUSED = 'refused';
    public const UNMATCHED = 'unmatched';
    public const ALIKE = 'alike';
    public const OVER_BUDGET = 'over_budget';

    public const VIEWS = [self::ALL, self::WAITING, self::DUE, self::OVERDUE, self::PAID, self::RECURRING, self::WITHOUT_PAPER, self::OVER_BUDGET, self::ALIKE, self::UNMATCHED, self::REFUSED];

    public function __construct(
        public string $view = self::ALL,
        public ?string $search = null,
        public ?string $country = null,
        public ?ExpenseCategory $category = null,
        public ?ExpenseNature $nature = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?int $supplierId = null,
        public ?int $employeeId = null,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $word = static fn (string $name): ?string => is_string($request->query($name)) && trim($request->query($name)) !== '' ? trim($request->query($name)) : null;
        $number = static fn (string $name): ?int => ctype_digit((string) $word($name)) ? (int) $word($name) : null;

        return new self(
            view: in_array($word('view'), self::VIEWS, true) ? $word('view') : self::ALL,
            search: $word('q') === null ? null : mb_substr($word('q'), 0, 120),
            country: $word('country'),
            category: ExpenseCategory::tryFrom((string) $word('category')),
            nature: ExpenseNature::tryFrom((string) $word('nature')),
            from: self::day($word('from')),
            to: self::day($word('to')),
            supplierId: $number('supplier'),
            employeeId: $number('employee'),
        );
    }

    /** @return array<string, string|int> what an address needs to ask for the same again */
    public function parameters(): array
    {
        return array_filter([
            'view' => $this->view === self::ALL ? null : $this->view,
            'q' => $this->search,
            'country' => $this->country,
            'category' => $this->category?->value,
            'nature' => $this->nature?->value,
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'supplier' => $this->supplierId,
            'employee' => $this->employeeId,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function isNarrowed(): bool
    {
        return $this->parameters() !== [];
    }

    /** @param Builder<ShopExpense> $expenses @return Builder<ShopExpense> */
    public function on(Builder $expenses): Builder
    {
        $expenses = $this->narrowed(expenses: $expenses);

        return self::ofView(expenses: $expenses, view: $this->view);
    }

    /** Everything but the view, so that each view can be counted beside the others. @param Builder<ShopExpense> $expenses @return Builder<ShopExpense> */
    public function narrowed(Builder $expenses): Builder
    {
        return $expenses
            ->when($this->search, function (Builder $query, string $search): void {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $number = preg_match('/^(?:EX-)?0*(\d+)$/i', $search, $found) === 1 ? (int) $found[1] : null;
                $query->where(static fn (Builder $any): Builder => $any->where('party_name', 'like', $like)->orWhere('document_number', 'like', $like)->orWhere('description', 'like', $like)
                    ->when($number, static fn (Builder $byNumber): Builder => $byNumber->orWhere('id', $number)));
            })
            ->when($this->country, static fn (Builder $query, string $country): Builder => $query->where('country', $country))
            ->when($this->category, static fn (Builder $query, ExpenseCategory $category): Builder => $query->where('category', $category->value))
            ->when($this->nature, static fn (Builder $query, ExpenseNature $nature): Builder => $query->where('nature', $nature->value))
            ->when($this->from, static fn (Builder $query, CarbonImmutable $from): Builder => $query->whereDate('issued_on', '>=', $from))
            ->when($this->to, static fn (Builder $query, CarbonImmutable $to): Builder => $query->whereDate('issued_on', '<=', $to))
            ->when($this->supplierId, static fn (Builder $query, int $id): Builder => $query->where('supplier_id', $id))
            ->when($this->employeeId, static fn (Builder $query, int $id): Builder => $query->where('employee_id', $id));
    }

    /** @param Builder<ShopExpense> $expenses @return Builder<ShopExpense> */
    public static function ofView(Builder $expenses, string $view): Builder
    {
        $open = static fn (Builder $query): Builder => $query->counted()->where('state', ExpenseState::Approved->value)->where('payment_state', '!=', PaymentState::Paid->value);

        return match ($view) {
            self::WAITING => $expenses->where('state', ExpenseState::Submitted->value),
            self::DUE => $open($expenses),
            self::OVERDUE => $open($expenses)->whereDate('due_on', '<', today()),
            self::PAID => $expenses->counted()->where('payment_state', PaymentState::Paid->value),
            self::RECURRING => $expenses->whereNotNull('contract_id'),
            self::WITHOUT_PAPER => $expenses->counted()->whereDoesntHave('papers'),
            self::OVER_BUDGET => app(ExpenseSums::class)->onlyOverBudget(expenses: $expenses),
            self::ALIKE => $expenses->where('likeness', Likeness::Possible->value)->counted(),
            self::UNMATCHED => $expenses->counted()->whereIn('sending_state', [SendingState::Sent->value, SendingState::Unknown->value, SendingState::FromOdoo->value])->where('matching_state', '!=', MatchingState::Matched->value),
            self::REFUSED => $expenses->whereIn('state', [ExpenseState::Refused->value, ExpenseState::Returned->value]),
            default => $expenses->whereNull('evidence_of_id'),
        };
    }

    private static function day(?string $typed): ?CarbonImmutable
    {
        try {
            return $typed === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $typed);
        } catch (Throwable) {
            return null;
        }
    }
}
