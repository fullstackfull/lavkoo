<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseState;
use App\Enums\Expenses\PostingState;
use App\Models\ShopExpense;
use App\Models\ShopExpensePayment;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;
use App\Services\Odoo\Expenses\Writes\ExpenseWrite;
use App\Services\OperationalCosts\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** The expenses as the shop has them, as their other papers have them and as Odoo has them. What only Odoo has comes as a row with nothing of the shop beside it. */
final readonly class ExpenseRows implements GivesRowsToMatch
{
    public function __construct(
        private ExpenseSettings $settings,
        private ReadsOdoo $odoo,
        private LinkBook $links,
        private HearsBills $bills,
        private HearsEmployeeExpenses $claims,
        private EmployeeReceipts $receipts,
    ) {
    }

    public function kind(): string
    {
        return 'expenses';
    }

    public function needsSides(): array
    {
        return ['shop', 'odoo'];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        if (!$this->settings->isOn(switch: ExpenseSettings::ENTRY)) {
            return;
        }
        $given = [];
        $isWithin = static fn (string $column): Closure => static fn (Builder $query): Builder => $query->whereDate($column, '>=', $period->from)->whereDate($column, '<=', $period->until);
        $expenses = $this->ofTheShop(scope: $scope)->where(static fn (Builder $query): Builder => $query->where($isWithin('issued_on'))
            ->orWhereHas('payments', $isWithin('paid_on'))->orWhereHas('evidence', $isWithin('issued_on')));
        foreach ($expenses->with(['payments', 'evidence'])->lazyById() as $expense) {
            $given[$expense->id] = false;
            yield from $this->ofTheExpense(expense: $expense);
        }
        foreach ([[$this->bills, 'invoice_date'], [$this->claims, 'date']] as [$reader, $day]) {
            if (!$this->odoo->has(scope: $scope, model: $reader->model())) {
                continue;
            }
            $where = [...$reader->where(scope: $scope), [$day, '>=', $period->from], [$day, '<=', $period->until]];
            foreach ($this->odoo->all(scope: $scope, model: $reader->model(), where: $where, fields: $reader->fields(scope: $scope)) as $record) {
                if ($reader === $this->bills && $this->receipts->expensesOn(scope: $scope, document: $record->ref->id) !== []) {
                    // The expenses on it give their own rows.
                    continue;
                }
                $row = $this->ofOdoo(scope: $scope, record: $record);
                yield $row;
                $id = (int) $row->local?->id;
                if ($id !== 0 && !isset($given[$id])) {
                    $expense = $this->ofTheShop(scope: $scope)->with(['payments', 'evidence'])->find($id);
                    yield from $expense === null ? [] : $this->ofTheExpense(expense: $expense);
                }
                $given[$id] = true;
            }
        }
        // An event is given whole: the document in Odoo may carry a day outside the period.
        foreach (array_keys($given, false, true) as $id) {
            yield from $this->ofOdooFor(scope: $scope, local: new LocalRef(type: ExpenseInOdoo::LOCAL, id: (string) $id));
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        $expense = $local->type === ExpenseInOdoo::LOCAL ? $this->ofTheShop(scope: $scope)->with(['payments', 'evidence'])->find((int) $local->id) : null;
        if ($expense === null) {
            return;
        }
        yield from $this->ofTheExpense(expense: $expense);
        yield from $this->ofOdooFor(scope: $scope, local: ExpenseInOdoo::refOf(expense: $expense));
    }

    /** @return iterable<MatchingRow> the documents in Odoo that are tied to it */
    private function ofOdooFor(OdooScope $scope, LocalRef $local): iterable
    {
        foreach ([$this->bills, $this->claims] as $reader) {
            $remote = $this->links->remoteOf(scope: $scope, local: $local, model: $reader->model());
            $record = $remote === null ? null : $this->odoo->one(scope: $scope, ref: $remote, fields: $reader->fields(scope: $scope));
            if ($record !== null) {
                yield $this->ofOdoo(scope: $scope, record: $record);
            }
        }
    }

    /** @return Builder<ShopExpense> */
    private function ofTheShop(OdooScope $scope): Builder
    {
        return ShopExpense::query()->counted()->where('state', ExpenseState::Approved->value)
            ->whereIn('country', $scope->storefrontCountry === '' ? (count(ExpenseAccess::companies()) === 1 ? ExpenseAccess::companies() : []) : [$scope->storefrontCountry]);
    }

    /** @return iterable<MatchingRow> */
    private function ofTheExpense(ShopExpense $expense): iterable
    {
        $sign = $expense->document_type->sign();
        $signed = static fn (string $amount): string => Money::of($amount)->times($sign)->toStorage();
        yield new MatchingRow(
            side: 'shop',
            event: 'expense:' . $expense->id,
            reference: $expense->document_number ?? $expense->name(),
            currency: $expense->currency,
            amount: $signed((string) $expense->total),
            happenedOn: $expense->issued_on->toDateString(),
            figures: ['net' => $signed(Money::of((string) $expense->net)->minus((string) $expense->discount)->toStorage()), 'tax' => $signed(Money::of((string) $expense->tax_recoverable)->plus((string) $expense->tax_not_recoverable)->toStorage()), 'open' => $signed((string) $expense->open_amount)],
            local: ExpenseInOdoo::refOf(expense: $expense),
        );
        foreach ($expense->evidence as $paper) {
            yield new MatchingRow(
                side: match ($paper->document_type) {
                    ExpenseDocument::BankDeduction, ExpenseDocument::CardSlip => 'bank',
                    ExpenseDocument::PlatformStatement => 'channel',
                    default => 'supplier',
                },
                event: 'expense:' . $expense->id,
                reference: $paper->document_number ?? $paper->name(),
                currency: $paper->currency,
                amount: Money::of((string) $paper->total)->times($paper->document_type->sign())->toStorage(),
                happenedOn: $paper->issued_on->toDateString(),
                local: ExpenseInOdoo::refOf(expense: $paper),
            );
        }
        foreach ($expense->payments as $payment) {
            /** @var ShopExpensePayment $payment */
            yield new MatchingRow(
                side: 'shop',
                event: 'expense_payment:' . $payment->id,
                reference: $payment->reference,
                currency: $payment->currency,
                amount: Money::of((string) $payment->amount)->times(-$sign)->toStorage(),
                happenedOn: $payment->paid_on->toDateString(),
                local: new LocalRef(type: 'expense_payment', id: (string) $payment->id),
            );
        }
    }

    private function ofOdoo(OdooScope $scope, RemoteRecord $record): MatchingRow
    {
        $reader = $record->ref->model === CreateSupplierBill::MODEL ? $this->bills : $this->claims;
        $record = $reader->complete(scope: $scope, record: $record);
        $values = $record->values;
        $local = $this->links->localOf(scope: $scope, remote: $record->ref, type: ExpenseInOdoo::LOCAL);
        $isABill = $record->ref->model === CreateSupplierBill::MODEL;
        $sign = ($values['move_type'] ?? null) === 'in_refund' ? -1 : 1;
        $signed = static fn (mixed $amount): string => Money::of((string) $amount)->times($sign)->toStorage();

        return new MatchingRow(
            side: 'odoo',
            event: $local === null ? 'odoo:' . $record->ref->model . ':' . $record->ref->id : 'expense:' . $local->id,
            reference: (string) (($values['ref'] ?? null) ?: ($values['name'] ?? $record->ref->id)),
            currency: is_array($values['currency_id'] ?? null) ? (string) ($values['currency_id'][1] ?? '') : '',
            amount: $signed($values[$isABill ? 'amount_total' : 'total_amount_currency']),
            happenedOn: (string) $values[$isABill ? 'invoice_date' : 'date'],
            figures: array_map($signed, array_filter([
                'net' => $values['amount_untaxed'] ?? null,
                'tax' => $values['amount_tax'] ?? $values['tax_amount_currency'] ?? null,
                'open' => $reader->openOf(record: $record),
            ], static fn (mixed $amount): bool => is_numeric($amount))),
            local: $local,
            remote: $record->ref,
            isFinal: $reader->postingOf(record: $record) === PostingState::Posted && ExpenseWrite::idOf($values['company_id'] ?? null) === $scope->companyId,
        );
    }
}
