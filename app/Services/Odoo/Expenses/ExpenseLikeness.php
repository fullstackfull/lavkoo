<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\Likeness;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpensePaper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds the expense that may already hold the same money. It never decides alone: what looks alike waits for a person, who says that they are two, or that one is a
 * further paper of the other. The card slip, the bill of the platform and the line of the bank of one fee are three papers and one expense.
 */
final readonly class ExpenseLikeness
{
    public const SAME_NUMBER = 'same_number';
    public const SAME_FILE = 'same_file';
    public const SAME_SETTLEMENT = 'same_settlement';
    public const SAME_AMOUNT = 'same_amount_and_days';
    public const SAME_CONTRACT = 'same_contract_period';

    /** How many days apart two papers of one amount may stand and still be asked about. */
    private const DAYS_APART = 3;

    public function __construct(private ExpenseHistory $history, private ExpenseAccess $access)
    {
    }

    /** One company, one payee, one kind of paper, one number, one year: null while the paper has no number. @param array<string, mixed> $columns */
    public static function keyOf(array $columns): ?string
    {
        $number = preg_replace('/[^\p{L}\p{N}]+/u', '', Str::lower((string) ($columns['document_number'] ?? '')));
        if ($number === '' || $number === null) {
            return null;
        }
        $payee = filled($columns['supplier_id'] ?? null) ? '#' . $columns['supplier_id'] : Str::squish(Str::lower((string) $columns['party_name']));

        return hash('sha256', implode('|', [$columns['country'], $payee, $columns['document_type'], ltrim($number, '0') ?: $number, substr((string) $columns['issued_on'], 0, 4)]));
    }

    /** Looks again, after anything that may change the answer. What a person has cleared is asked again only when it looks like another expense than the one they saw. */
    public function look(ShopExpense $expense): void
    {
        if ($expense->likeness === Likeness::Evidence) {
            return;
        }
        [$reason, $like] = $this->find(expense: $expense);
        if ($expense->likeness === Likeness::Cleared && ($like === null || $like->id === $expense->like_expense_id)) {
            return;
        }
        $expense->forceFill([
            'likeness' => $like === null ? Likeness::None : Likeness::Possible,
            'likeness_reason' => $reason,
            'like_expense_id' => $like?->id,
        ])->save();
    }

    public function sayTheyAreTwo(ShopExpense $expense, Admin $admin): void
    {
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::ReadAll, country: $expense->country);
        if ($expense->likeness !== Likeness::Possible) {
            return;
        }
        $expense->forceFill(['likeness' => Likeness::Cleared])->save();
        $this->history->tell(expense: $expense, what: 'said_to_be_two', admin: $admin, facts: ['like' => $expense->like_expense_id, 'reason' => $expense->likeness_reason]);
    }

    /** Keeps the expense as a further paper of another, which goes on counting alone. */
    public function keepAsEvidence(ShopExpense $expense, ShopExpense $of, Admin $admin): void
    {
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::ReadAll, country: $expense->country);
        DB::transaction(function () use ($expense, $of, $admin): void {
            $both = ShopExpense::query()->whereKey([$expense->id, $of->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            [$paper, $main] = [$both[$expense->id], $both[$of->id] ?? null];
            if ($main === null || $main->id === $paper->id || $main->evidence_of_id !== null || $main->country !== $paper->country || !$main->state->isStanding()) {
                throw new ExpenseRefusedException(reason: 'expense_cannot_be_a_paper_of_that_one');
            }
            if ($paper->state === ExpenseState::Approved || $paper->sending_state->mayStandInOdoo() || $paper->payments()->exists() || $paper->evidence()->exists()) {
                throw new ExpenseRefusedException(reason: 'expense_already_counts_by_itself');
            }
            $paper->forceFill(['evidence_of_id' => $main->id, 'like_expense_id' => $main->id, 'likeness' => Likeness::Evidence, 'state' => ExpenseState::Draft])->save();
            $this->history->tell(expense: $paper, what: 'kept_as_evidence', admin: $admin, facts: ['of' => $main->name()]);
            $this->history->tell(expense: $main, what: 'got_a_further_paper', admin: $admin, facts: ['paper' => $paper->name(), 'amount' => (string) $paper->total]);
        });
    }

    /** @return array{0: string|null, 1: ShopExpense|null} */
    private function find(ShopExpense $expense): array
    {
        // The one that was there first is not held up by its copy: only a later one asks, or one that was changed until it looks like another that people have already seen.
        $others = static fn (): Builder => ShopExpense::query()->where('country', $expense->country)->whereKeyNot($expense->id)
            ->whereNotIn('state', [ExpenseState::Refused->value, ExpenseState::Cancelled->value])
            ->where(static fn (Builder $paper): Builder => $paper->whereNull('evidence_of_id')->orWhere('evidence_of_id', '!=', $expense->id))
            ->where(static fn (Builder $seen): Builder => $seen->where('id', '<', $expense->id)->orWhereIn('state', [ExpenseState::Submitted->value, ExpenseState::Approved->value]))
            ->orderBy('id');

        if ($expense->document_key !== null && ($like = $others()->where('document_key', $expense->document_key)->first()) !== null) {
            return [self::SAME_NUMBER, $this->main($like, $expense)];
        }
        $files = ShopExpensePaper::query()->where('expense_id', $expense->id)->pluck('fingerprint');
        if ($files->isNotEmpty() && ($like = $others()->whereHas('papers', static fn (Builder $papers): Builder => $papers->whereIn('fingerprint', $files))->first()) !== null) {
            return [self::SAME_FILE, $this->main($like, $expense)];
        }
        if (filled($expense->settlement_reference) && ($like = $others()->where(['settlement_reference' => $expense->settlement_reference, 'category' => $expense->category->value])->first()) !== null) {
            return [self::SAME_SETTLEMENT, $this->main($like, $expense)];
        }
        if ($expense->contract_id === null && $expense->supplier_id !== null) {
            $like = $others()->whereNotNull('contract_id')->whereNull('document_number')->where(['supplier_id' => $expense->supplier_id, 'category' => $expense->category->value])
                ->whereDate('period_start', '<=', $expense->issued_on)->whereDate('period_end', '>=', $expense->issued_on)->first();
            if ($like !== null) {
                return [self::SAME_CONTRACT, $like];
            }
        }
        $like = $others()->where(['currency' => $expense->currency, 'total' => (string) $expense->total])
            ->whereBetween('issued_on', [$expense->issued_on->copy()->subDays(self::DAYS_APART)->startOfDay(), $expense->issued_on->copy()->addDays(self::DAYS_APART)->endOfDay()])
            ->where(static fn (Builder $who): Builder => $expense->supplier_id !== null ? $who->where('supplier_id', $expense->supplier_id)->orWhere('party_name', $expense->party_name) : $who->where('party_name', $expense->party_name))
            // Two papers with two numbers of their own are two papers.
            ->when($expense->document_number !== null, static fn (Builder $query): Builder => $query->where(static fn (Builder $number): Builder => $number->whereNull('document_number')->orWhere('document_type', '!=', $expense->document_type->value)))
            ->first();

        return $like === null ? [null, null] : [self::SAME_AMOUNT, $this->main($like, $expense)];
    }

    /** The expense that counts, where what was found is itself a paper of another. */
    private function main(ShopExpense $found, ShopExpense $asking): ShopExpense
    {
        return $found->evidence_of_id === null || $found->evidence_of_id === $asking->id ? $found : (ShopExpense::query()->find($found->evidence_of_id) ?? $found);
    }
}
