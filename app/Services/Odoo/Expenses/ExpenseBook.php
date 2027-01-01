<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Expenses\ExpenseQuestion;
use App\Enums\Expenses\ExpenseSource;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\Likeness;
use App\Exceptions\ExpenseRefusedException;
use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpenseCompanyPaper;
use App\Models\ShopExpenseGoodsPart;
use App\Models\Supplier;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;

/** Writes expenses down and changes them. A paper that Odoo holds is corrected by another paper, never by changing what was sent. */
final readonly class ExpenseBook
{
    /** What may be typed as it is; every other column is worked out here. */
    private const TYPED = [
        'branch', 'channel', 'department', 'document_number', 'served_on', 'due_on', 'period_start', 'period_end', 'description', 'payment_source', 'journal', 'account', 'cost_centre', 'project',
        'campaign', 'order_id', 'shipment_reference', 'settlement_reference', 'cost_invoice_id', 'note',
    ];

    public function __construct(
        private ExpenseAccess $access,
        private ExpenseMoney $money,
        private ExpenseDivision $division,
        private ExpenseLikeness $likeness,
        private ExpenseHistory $history,
        private ExpenseChoices $choices,
    ) {
    }

    /**
     * @param array<string, mixed> $typed the fields of the form; `shares` and `lines` are lists
     * @param string|null $sourceKey what makes a second call with the same source find the first expense instead of writing another
     */
    public function write(array $typed, ?Admin $admin, ExpenseSource $source = ExpenseSource::Hand, ?string $sourceKey = null, array $also = []): ShopExpense
    {
        $country = (string) ($typed['country'] ?? '');
        if ($admin !== null) {
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Enter, country: $country);
        }
        $columns = $this->columns(typed: $typed, country: $country);
        $this->mayBeRepaidTo(employeeId: $columns['employee_id'], admin: $admin);
        $this->mayBePayroll(columns: $columns, admin: $admin);

        return DB::transaction(function () use ($typed, $columns, $admin, $source, $sourceKey, $also): ShopExpense {
            $expense = ShopExpense::query()->create($columns + $also + [
                'open_amount' => $columns['total'],
                'source' => $source,
                'source_key' => $sourceKey,
                'created_by' => $admin?->id,
            ]);
            $this->writeParts(expense: $expense, typed: $typed);
            $this->likeness->look(expense: $expense->refresh());
            $this->history->tell(expense: $expense, what: 'written', admin: $admin, facts: ['source' => $source->value, 'amount' => (string) $expense->total, 'currency' => $expense->currency]);

            return $expense->refresh();
        });
    }

    /** @param int $version the one the form was opened with: what somebody else changed since is not written over */
    public function change(ShopExpense $expense, array $typed, Admin $admin, int $version): ShopExpense
    {
        return DB::transaction(function () use ($expense, $typed, $admin, $version): ShopExpense {
            $locked = ShopExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            $this->mustBeOpen(expense: $locked, admin: $admin, version: $version);
            $country = (string) ($typed['country'] ?? $locked->country);
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Enter, country: $country);

            $columns = $this->columns(typed: $typed, country: $country);
            $this->mayBeRepaidTo(employeeId: $columns['employee_id'], admin: $admin);
            $this->mayBePayroll(columns: $columns, admin: $admin);
            $paid = $locked->paid();
            if ($paid->compareTo($columns['total']) > 0 || ($paid->isPositive() && $columns['currency'] !== $locked->currency)) {
                throw new ExpenseRefusedException(reason: 'expense_more_was_paid_than_that');
            }
            $before = ['seal' => ExpenseSeal::of(expense: $locked), 'total' => (string) $locked->total, 'party' => $locked->party_name];
            $locked->fill($columns + ['open_amount' => Money::of($columns['total'])->minus($paid)->toStorage()]);
            $locked->version++;
            $locked->save();
            $locked->shares()->delete();
            // What was prepared rested on the amount and the division that stood before.
            ShopExpenseCompanyPaper::query()->where('expense_id', $locked->id)->delete();
            ShopExpenseGoodsPart::query()->where('expense_id', $locked->id)->delete();
            $locked->lines()->delete();
            $this->writeParts(expense: $locked, typed: $typed);
            $this->likeness->look(expense: $locked->refresh());
            $this->history->tell(expense: $locked, what: 'changed', admin: $admin, facts: ['from' => $before['total'], 'to' => (string) $locked->total, 'party' => $before['party'] === $locked->party_name ? null : $locked->party_name]);
            $this->letTheApprovalFall(expense: $locked, seal: $before['seal']);

            return $locked->refresh();
        });
    }

    public function cancel(ShopExpense $expense, Admin $admin, string $reason): ShopExpense
    {
        return DB::transaction(function () use ($expense, $admin, $reason): ShopExpense {
            $locked = ShopExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            $this->mustBeOpen(expense: $locked, admin: $admin, version: $locked->version);
            if ($locked->paid()->isPositive() || $locked->evidence()->exists()) {
                throw new ExpenseRefusedException(reason: 'expense_already_counts_by_itself');
            }
            if (trim($reason) === '') {
                throw new ExpenseRefusedException(reason: 'expense_a_reason_is_needed');
            }
            // A cancelled draft of a contract keeps its period, so the next run does not write it again.
            $locked->forceFill(['state' => ExpenseState::Cancelled])->save();
            $this->history->tell(expense: $locked, what: 'cancelled', admin: $admin, facts: ['reason' => trim($reason)]);

            return $locked;
        });
    }

    /** Somebody who sees only their own expenses writes down what they paid themselves, and nothing in the name of another. */
    private function mayBeRepaidTo(?int $employeeId, ?Admin $admin): void
    {
        if ($employeeId !== null && $admin !== null && $employeeId !== $admin->id && !$this->access->seesAll(admin: $admin)) {
            throw new ExpenseRefusedException(reason: 'expense_name_who_paid');
        }
    }

    /** @param array<string, mixed> $columns */
    private function mayBePayroll(array $columns, ?Admin $admin): void
    {
        if ($columns['category'] !== ExpenseCategory::Payroll->value) {
            return;
        }
        if ($admin !== null) {
            $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Payroll, country: $columns['country']);
        }
        if ($this->choices->open(country: $columns['country'], question: ExpenseQuestion::Payroll, day: $columns['issued_on']) === null) {
            throw new ExpenseRefusedException(reason: 'expense_nobody_has_chosen_this');
        }
        // One sum of a company: no supplier, and nobody who is to be repaid.
        if ($columns['supplier_id'] !== null || $columns['employee_id'] !== null) {
            throw new ExpenseRefusedException(reason: 'expense_payroll_is_one_sum');
        }
    }

    private function mustBeOpen(ShopExpense $expense, Admin $admin, int $version): void
    {
        $this->access->mustBeAllowed(admin: $admin, ability: ExpenseAbility::Enter, country: $expense->country);
        if (!$this->access->seesAll(admin: $admin) && $expense->created_by !== $admin->id) {
            throw new ExpenseRefusedException(reason: 'expense_you_may_not_do_this');
        }
        if ($expense->sending_state->mayStandInOdoo()) {
            throw new ExpenseRefusedException(reason: 'expense_stands_in_odoo');
        }
        if (!$expense->state->isOpenToChange() || $expense->likeness === Likeness::Evidence) {
            throw new ExpenseRefusedException(reason: 'expense_is_closed');
        }
        if ($expense->version !== $version) {
            throw new ExpenseRefusedException(reason: 'expense_changed_since_you_read_it');
        }
    }

    private function letTheApprovalFall(ShopExpense $expense, string $seal): void
    {
        if (!in_array($expense->state, [ExpenseState::Submitted, ExpenseState::Approved], true) || ExpenseSeal::of(expense: $expense) === $seal) {
            return;
        }
        $expense->forceFill(['state' => ExpenseState::Draft, 'approved_seal' => null, 'approved_at' => null, 'submitted_by' => null, 'submitted_at' => null])->save();
        $this->history->tell(expense: $expense, what: 'approval_fell');
    }

    /** @return array<string, mixed> */
    private function columns(array $typed, string $country): array
    {
        $supplier = filled($typed['supplier_id'] ?? null) ? Supplier::query()->ownedBy(null)->find((int) $typed['supplier_id']) : null;
        if (filled($typed['supplier_id'] ?? null) && $supplier === null) {
            throw new ExpenseRefusedException(reason: 'expense_no_such_supplier');
        }
        $isTheirOwnMoney = ($typed['paid_by'] ?? null) === ShopExpense::PAID_BY_AN_EMPLOYEE;
        $employee = $isTheirOwnMoney ? Admin::query()->find((int) ($typed['employee_id'] ?? 0)) : null;
        if ($isTheirOwnMoney && $employee === null) {
            throw new ExpenseRefusedException(reason: 'expense_name_who_paid');
        }
        $name = trim((string) ($supplier?->name ?? $typed['party_name'] ?? ''));
        if ($name === '') {
            throw new ExpenseRefusedException(reason: 'expense_name_the_payee');
        }
        $columns = array_map(static fn (mixed $value): mixed => $value === '' ? null : $value, array_intersect_key($typed, array_flip(self::TYPED)) + array_fill_keys(self::TYPED, null)) + [
            'country' => $country,
            'nature' => ExpenseNature::from((string) ($typed['nature'] ?? ExpenseNature::Running->value))->value,
            'category' => ExpenseCategory::from((string) $typed['category'])->value,
            'paid_by' => $isTheirOwnMoney ? ShopExpense::PAID_BY_AN_EMPLOYEE : ShopExpense::PAID_BY_THE_COMPANY,
            'supplier_id' => $supplier?->id,
            'employee_id' => $employee?->id,
            'party_name' => $name,
            'document_type' => ExpenseDocument::from((string) ($typed['document_type'] ?? ExpenseDocument::Bill->value))->value,
            'issued_on' => (string) $typed['issued_on'],
        ] + $this->money->columns(typed: $typed, country: $country);

        return $columns + ['document_key' => ExpenseLikeness::keyOf(columns: $columns)];
    }

    private function writeParts(ShopExpense $expense, array $typed): void
    {
        $parts = $this->division->parts(
            asked: array_values((array) ($typed['shares'] ?? [])),
            country: $expense->country,
            currency: $expense->currency,
            total: Money::of((string) $expense->total),
            cost: $expense->cost(),
        );
        foreach ($parts as $part) {
            $expense->shares()->create($part);
        }

        $lines = array_filter((array) ($typed['lines'] ?? []), static fn (mixed $line): bool => is_array($line) && filled($line['description'] ?? null));
        $sum = Money::zero();
        foreach ($lines as $line) {
            $quantity = Money::of((string) (filled($line['quantity'] ?? null) ? $line['quantity'] : 1));
            $price = $this->money->read(typed: $line['unit_price'] ?? null, currency: $expense->currency);
            $net = $price->times($quantity)->round($this->money->decimalsOf(currency: $expense->currency));
            $sum = $sum->plus($net);
            $expense->lines()->create(['description' => (string) $line['description'], 'quantity' => $quantity->toStorage(), 'unit_price' => $price->toStorage(), 'net' => $net->toStorage()]);
        }
        if ($lines !== [] && !$sum->equals((string) $expense->net)) {
            throw new ExpenseRefusedException(reason: 'expense_the_lines_do_not_add_up', facts: [':lines' => $sum->toScale($this->money->decimalsOf(currency: $expense->currency))]);
        }
    }
}
