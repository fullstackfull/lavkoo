<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Expenses\ExpenseSource;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\ShareKind;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpenseMoment;
use App\Models\ShopExpensePaper;
use App\Models\ShopExpensePayment;
use App\Models\ShopExpenseShare;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;

/**
 * The expenses as the management app reads and changes them: one company at a time, by the same services and the same questions of who may do what as the pages.
 * Amounts are written as text with the decimals of their currency.
 */
final readonly class ExpensesOnThePhone
{
    public const NOT_THERE = 'expense_is_not_there';

    public function __construct(
        private ExpenseAccess $access,
        private ExpenseApprovals $approvals,
        private ExpenseBook $book,
        private ExpenseChoices $choices,
        private ExpenseDesk $desk,
        private ExpenseMoney $money,
        private ExpensePapers $papers,
    ) {
    }

    /** @return array{total: int, expenses: list<array<string, mixed>>} */
    public function rows(Admin $admin, string $country, ExpenseFilters $filters, int $offset, int $limit): array
    {
        $asked = $filters->on(expenses: $this->of(admin: $admin, country: $country));

        return [
            'total' => (clone $asked)->count(),
            'expenses' => $asked->withCount('papers')->orderByDesc('issued_on')->orderByDesc('id')->offset($offset)->limit($limit)->get()
                ->map(fn (ShopExpense $expense): array => $this->row(expense: $expense, admin: $admin))->all(),
        ];
    }

    /** @return array<string, mixed> what the first page and the form of the app offer to this employee in this company */
    public function desk(Admin $admin, string $country): array
    {
        $currency = $this->money->currencyOf(country: $country);
        $stage = $this->desk->stage(admin: $admin, country: $country);
        $said = fn (Money $amount): string => $this->said(amount: $amount->toStorage(), currency: $currency);

        return [
            'currency' => $currency,
            'decimals' => $this->money->decimalsOf(currency: $currency),
            // Null for whoever sees only their own: what the whole company spent is not theirs to read.
            'month' => $stage === null ? null : ['cost' => $said($stage['cost']), 'before' => $said($stage['before']), 'waiting' => $said($stage['waiting']), 'not_divided' => $said($stage['undivided'])],
            'counts' => $this->desk->counts(admin: $admin, filters: new ExpenseFilters(country: $country)),
            'may' => array_map(fn (ExpenseAbility $ability): bool => $this->access->mayIn(admin: $admin, ability: $ability, country: $country), [
                'enter' => ExpenseAbility::Enter, 'read_all' => ExpenseAbility::ReadAll, 'approve' => ExpenseAbility::Approve, 'pay' => ExpenseAbility::Pay,
            ]),
            'categories' => self::offered($this->choices->categoriesFor(admin: $admin, country: $country)),
            'natures' => self::offered(ExpenseNature::cases()),
            'documents' => self::offered(ExpenseDocument::cases()),
        ];
    }

    /** @return array<string, mixed> */
    public function one(Admin $admin, string $country, int $id): array
    {
        $expense = $this->find(admin: $admin, country: $country, id: $id)->load(['shares', 'papers', 'payments', 'moments'])->loadCount('papers');
        $said = fn (mixed $amount): string => $this->said(amount: $amount, currency: $expense->currency);
        $companies = $this->access->countriesOf(admin: $admin);
        $may = fn (ExpenseAbility $ability): bool => $this->access->mayIn(admin: $admin, ability: $ability, country: $country);

        return $this->row(expense: $expense, admin: $admin) + [
            'description' => $expense->description,
            'note' => $expense->note,
            'served_on' => $expense->served_on?->toDateString(),
            'paid_by' => $expense->paid_by,
            'net' => $said($expense->net),
            'discount' => $said($expense->discount),
            'tax_recoverable' => $said($expense->tax_recoverable),
            'tax_not_recoverable' => $said($expense->tax_not_recoverable),
            'sending_state' => $expense->sending_state->value,
            'posting_state' => $expense->posting_state->value,
            'matching_state' => $expense->matching_state->value,
            // What an approval is given to: when anything that matters changed since it was read, the approval is refused.
            'seal' => ExpenseSeal::of(expense: $expense),
            'may_hand_in' => $may(ExpenseAbility::Enter) && $expense->evidence_of_id === null && in_array($expense->state, [ExpenseState::Draft, ExpenseState::Returned], true),
            'may_pay' => $may(ExpenseAbility::Pay) && $expense->isOwed(),
            'shares' => $expense->shares->map(static function (ShopExpenseShare $share) use ($said, $companies): array {
                $isHidden = $share->kind === ShareKind::Shop && !in_array($share->country, $companies, true);

                return ['kind' => $share->kind->value, 'target' => $isHidden ? null : ($share->country ?? $share->target), 'amount' => $isHidden ? null : $said($share->amount)];
            })->all(),
            'papers' => $expense->papers->map(static fn (ShopExpensePaper $paper): array => ['id' => $paper->id, 'kind' => $paper->kind, 'name' => $paper->name, 'type' => $paper->mime, 'bytes' => (int) $paper->size])->all(),
            'payments' => $expense->payments->map(static fn (ShopExpensePayment $payment): array => ['paid_on' => $payment->paid_on->toDateString(), 'amount' => $said($payment->amount), 'reference' => $payment->reference])->all(),
            'history' => $expense->moments->sortByDesc('id')->values()->map(static fn (ShopExpenseMoment $moment): array => ['what' => $moment->what, 'name' => translate('expense_moment_' . $moment->what), 'at' => $moment->created_at->toIso8601ZuluString()])->all(),
        ];
    }

    /**
     * @param array<string, mixed> $typed
     * @param list<UploadedFile> $papers
     * @param string $requestKey made by the app once for each form: a form sent twice, because its answer was lost on the way, is one expense
     *
     * @return array{expense: ShopExpense, is_new: bool, held_because: string|null}
     */
    public function write(Admin $admin, string $country, array $typed, array $papers, string $paperKind, string $requestKey, bool $isHandedIn): array
    {
        $sourceKey = "phone:{$admin->id}:{$requestKey}";
        $written = static fn (): ?int => ShopExpense::query()->where('source_key', $sourceKey)->value('id');
        $there = $written();
        if ($there === null) {
            try {
                $expense = $this->book->write(typed: ['country' => $country] + $typed, admin: $admin, source: ExpenseSource::Phone, sourceKey: $sourceKey);
            } catch (UniqueConstraintViolationException $twice) {
                // The same form arrived twice at the same moment.
                $there = $written() ?? throw $twice;
            }
        }
        if ($there !== null) {
            return ['expense' => $this->find(admin: $admin, country: $country, id: $there), 'is_new' => false, 'held_because' => null];
        }
        foreach ($papers as $paper) {
            $this->papers->keep(expense: $expense, file: $paper, kind: $paperKind, admin: $admin);
        }
        if (!$isHandedIn) {
            return ['expense' => $expense->refresh(), 'is_new' => true, 'held_because' => null];
        }
        try {
            return ['expense' => $this->approvals->submit(expense: $expense->refresh(), admin: $admin), 'is_new' => true, 'held_because' => null];
        } catch (ExpenseRefusedException $refused) {
            return ['expense' => $expense->refresh(), 'is_new' => true, 'held_because' => $refused->said()];
        }
    }

    /** Another company's expense, and one this employee may not see, are not there. */
    public function find(Admin $admin, string $country, int $id): ShopExpense
    {
        return $this->of(admin: $admin, country: $country)->find($id) ?? throw new ExpenseRefusedException(reason: self::NOT_THERE);
    }

    public function said(mixed $amount, string $currency): string
    {
        return bcadd((string) ($amount ?? '0'), '0', $this->money->decimalsOf(currency: $currency));
    }

    /** @return Builder<ShopExpense> */
    private function of(Admin $admin, string $country): Builder
    {
        return $this->access->visibleTo(admin: $admin)->where('country', $country);
    }

    /** @return array<string, mixed> */
    private function row(ShopExpense $expense, Admin $admin): array
    {
        return [
            'id' => $expense->id,
            'name' => $expense->name(),
            'party' => $expense->party_name,
            'category' => $expense->category->value,
            'nature' => $expense->nature->value,
            'document_type' => $expense->document_type->value,
            'document_number' => $expense->document_number,
            'issued_on' => $expense->issued_on->toDateString(),
            'due_on' => $expense->due_on?->toDateString(),
            'is_overdue' => $expense->isOverdue(),
            'currency' => $expense->currency,
            'total' => $this->said(amount: $expense->total, currency: $expense->currency),
            'open' => $this->said(amount: $expense->open_amount, currency: $expense->currency),
            'state' => $expense->state->value,
            'payment_state' => $expense->payment_state->value,
            'papers_count' => (int) $expense->papers_count,
            'may_be_a_second_one' => $expense->likeness->value === 'possible',
            'waits_for_me' => $this->approvals->mayDecide(expense: $expense, admin: $admin),
        ];
    }

    /** @param list<ExpenseCategory|ExpenseNature|ExpenseDocument> $cases @return list<array{value: string, name: string}> */
    private static function offered(array $cases): array
    {
        return array_map(static fn (ExpenseCategory|ExpenseNature|ExpenseDocument $case): array => ['value' => $case->value, 'name' => $case->label()], $cases);
    }
}
