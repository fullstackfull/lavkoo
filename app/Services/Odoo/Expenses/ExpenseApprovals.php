<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\Likeness;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpenseDecision;
use App\Models\ShopExpenseMoment;
use App\Models\ShopExpenseRule;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who has to agree to an expense, and what they decided. Whoever wrote it, changed it, handed it in or is repaid by it never decides on it.
 *
 * Every rule that fits asks for its people. Where no rule fits one other person is asked: nothing passes without a second pair of eyes.
 */
final readonly class ExpenseApprovals
{
    public const APPROVED = 'approved';
    public const RETURNED = 'returned';
    public const REFUSED = 'refused';
    private const MASTER_ADMIN_ROLE_ID = 1;

    public function __construct(
        private ExpenseAccess $access,
        private ExpenseHistory $history,
        private ExpenseLikeness $likeness,
    ) {
    }

    public function submit(ShopExpense $expense, Admin $admin): ShopExpense
    {
        return DB::transaction(function () use ($expense, $admin): ShopExpense {
            $locked = $this->lock(expense: $expense);
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Enter, country: $locked->country);
            if (!in_array($locked->state, [ExpenseState::Draft, ExpenseState::Returned], true) || $locked->evidence_of_id !== null) {
                throw new ExpenseRefusedException(reason: 'expense_is_not_a_draft');
            }
            // Asked again here, under the lock: the same paper may have been written down by somebody else since.
            $this->likeness->look(expense: $locked);
            if ($locked->likeness === Likeness::Possible) {
                throw new ExpenseRefusedException(reason: 'expense_may_be_a_second_one', facts: [':expense' => ShopExpense::query()->find($locked->like_expense_id)?->name() ?? '']);
            }
            $locked->forceFill(['state' => ExpenseState::Submitted, 'submitted_by' => $admin->id, 'submitted_at' => now()])->save();
            $this->history->tell(expense: $locked, what: 'submitted', admin: $admin, facts: ['amount' => (string) $locked->total, 'currency' => $locked->currency]);

            return $locked;
        });
    }

    /** @param string $seal what the approver had before their eyes: another one is refused, so nobody agrees to a figure that has changed since */
    public function approve(ShopExpense $expense, Admin $admin, string $seal): ShopExpense
    {
        return DB::transaction(function () use ($expense, $admin, $seal): ShopExpense {
            $locked = $this->toDecide(expense: $expense, admin: $admin);
            if (!hash_equals(ExpenseSeal::of(expense: $locked), $seal)) {
                throw new ExpenseRefusedException(reason: 'expense_changed_since_you_read_it');
            }
            if (!$this->isAskedOf(expense: $locked, admin: $admin)) {
                throw new ExpenseRefusedException(reason: 'expense_waits_for_another_role');
            }
            $this->write(expense: $locked, admin: $admin, seal: $seal, decision: self::APPROVED, reason: null);
            $isLast = $this->stillAsked(expense: $locked, seal: $seal)->isEmpty();
            if ($isLast) {
                $locked->forceFill(['state' => ExpenseState::Approved, 'approved_seal' => $seal, 'approved_at' => now()])->save();
            }
            $this->history->tell(expense: $locked, what: $isLast ? 'approved' : 'approved_in_part', admin: $admin, facts: ['amount' => (string) $locked->total, 'currency' => $locked->currency]);

            return $locked;
        });
    }

    public function sendBack(ShopExpense $expense, Admin $admin, string $reason): ShopExpense
    {
        return $this->turnDown(expense: $expense, admin: $admin, reason: $reason, decision: self::RETURNED, state: ExpenseState::Returned);
    }

    public function refuse(ShopExpense $expense, Admin $admin, string $reason): ShopExpense
    {
        return $this->turnDown(expense: $expense, admin: $admin, reason: $reason, decision: self::REFUSED, state: ExpenseState::Refused);
    }

    /**
     * What is still missing: a role and how many of its people.
     *
     * @return Collection<int, array{role_id: int|null, approvers: int}>
     */
    public function stillAsked(ShopExpense $expense, ?string $seal = null): Collection
    {
        // Of this version alone: what was agreed to before it was sent back is asked again.
        $given = ShopExpenseDecision::query()->where(['expense_id' => $expense->id, 'version' => $expense->version, 'decision' => self::APPROVED, 'seal' => $seal ?? ExpenseSeal::of(expense: $expense)])->get()->unique('admin_id');

        return $this->asked(expense: $expense)->map(static fn (array $ask): array => [
            'role_id' => $ask['role_id'],
            'approvers' => $ask['approvers'] - $given->filter(static fn (ShopExpenseDecision $one): bool => self::speaksFor(roleId: $one->role_id, asked: $ask['role_id']))->count(),
        ])->filter(static fn (array $ask): bool => $ask['approvers'] > 0)->values();
    }

    /** Whether this employee could decide on it now, for the page and for the list of what waits for them. */
    public function mayDecide(ShopExpense $expense, Admin $admin): bool
    {
        return $expense->state === ExpenseState::Submitted
            && $this->access->mayIn(admin: $admin, ability: ExpenseAbility::Approve, country: $expense->country)
            && !$this->hadAHandInIt(expense: $expense, admin: $admin)
            && $this->isAskedOf(expense: $expense, admin: $admin);
    }

    public function hadAHandInIt(ShopExpense $expense, Admin $admin): bool
    {
        return in_array($admin->id, [$expense->created_by, $expense->submitted_by, $expense->employee_id], true)
            || ShopExpenseMoment::query()->where(['expense_id' => $expense->id, 'what' => 'changed', 'admin_id' => $admin->id])->exists();
    }

    /** @return Collection<int, array{role_id: int|null, approvers: int}> */
    private function asked(ShopExpense $expense): Collection
    {
        $asked = ShopExpenseRule::query()->where('is_active', true)->orderBy('id')->get()
            ->filter(static fn (ShopExpenseRule $rule): bool => self::fits(rule: $rule, expense: $expense))
            ->map(static fn (ShopExpenseRule $rule): array => ['role_id' => $rule->role_id, 'approvers' => max(1, $rule->approvers)])
            ->values();

        return $asked->isEmpty() ? collect([['role_id' => null, 'approvers' => 1]]) : $asked;
    }

    /** A rule in a currency is about expenses in it. One without counts in the money of the company, and asks its people where that amount is not known. */
    private static function fits(ShopExpenseRule $rule, ShopExpense $expense): bool
    {
        if (($rule->country !== null && $rule->country !== $expense->country)
            || ($rule->category !== null && $rule->category !== $expense->category->value)
            || ($rule->currency !== null && $rule->currency !== $expense->currency)) {
            return false;
        }
        $amount = $rule->currency === null ? $expense->company_total : $expense->total;

        return $amount === null || Money::of((string) $amount)->compareTo((string) $rule->from_amount) >= 0;
    }

    private static function speaksFor(?int $roleId, ?int $asked): bool
    {
        return $asked === null || $roleId === $asked || $roleId === self::MASTER_ADMIN_ROLE_ID;
    }

    private function isAskedOf(ShopExpense $expense, Admin $admin): bool
    {
        return $this->stillAsked(expense: $expense)->contains(static fn (array $ask): bool => self::speaksFor(roleId: (int) $admin->admin_role_id, asked: $ask['role_id']));
    }

    private function toDecide(ShopExpense $expense, Admin $admin): ShopExpense
    {
        $locked = $this->lock(expense: $expense);
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Approve, country: $locked->country);
        if ($locked->state !== ExpenseState::Submitted) {
            throw new ExpenseRefusedException(reason: 'expense_does_not_wait_for_approval');
        }
        if ($this->hadAHandInIt(expense: $locked, admin: $admin)) {
            throw new ExpenseRefusedException(reason: 'expense_is_your_own');
        }

        return $locked;
    }

    private function turnDown(ShopExpense $expense, Admin $admin, string $reason, string $decision, ExpenseState $state): ShopExpense
    {
        return DB::transaction(function () use ($expense, $admin, $reason, $decision, $state): ShopExpense {
            $locked = $this->toDecide(expense: $expense, admin: $admin);
            if (trim($reason) === '') {
                throw new ExpenseRefusedException(reason: 'expense_a_reason_is_needed');
            }
            $this->write(expense: $locked, admin: $admin, seal: ExpenseSeal::of(expense: $locked), decision: $decision, reason: trim($reason));
            $locked->forceFill(['state' => $state, 'version' => $locked->version + 1])->save();
            $this->history->tell(expense: $locked, what: $decision, admin: $admin, facts: ['reason' => trim($reason)]);

            return $locked;
        });
    }

    private function write(ShopExpense $expense, Admin $admin, string $seal, string $decision, ?string $reason): void
    {
        try {
            ShopExpenseDecision::query()->create([
                'expense_id' => $expense->id, 'version' => $expense->version, 'seal' => $seal, 'admin_id' => $admin->id, 'role_id' => $admin->admin_role_id, 'decision' => $decision, 'reason' => $reason,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ExpenseRefusedException(reason: 'expense_you_have_decided_already');
        }
    }

    private function lock(ShopExpense $expense): ShopExpense
    {
        return ShopExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
    }
}
