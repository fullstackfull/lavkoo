<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\PostingState;
use App\Models\ShopExpense;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Expenses\Writes\CreateEmployeeExpense;
use App\Services\Odoo\Expenses\Writes\ExpenseWrite;
use App\Services\OperationalCosts\Support\Money;

/** What employees paid, from Odoo's own expenses; whether it is in the books and repaid is read from its receipt. */
final readonly class HearsEmployeeExpenses extends TakesFromOdoo
{
    private const NEWER_FIELDS = ['vendor_id'];

    private const RECEIPT = 'receipt';

    public function model(): string
    {
        return CreateEmployeeExpense::MODEL;
    }

    public function fields(OdooScope $scope): array
    {
        return [
            'name', 'state', 'payment_mode', 'company_id', 'employee_id', 'currency_id', 'date', 'description', 'total_amount_currency', 'tax_amount_currency',
            ...array_filter(self::NEWER_FIELDS, fn (string $field): bool => $this->odoo->has(scope: $scope, model: $this->model(), fields: [$field])),
        ];
    }

    public function where(OdooScope $scope): array
    {
        return [['company_id', '=', $scope->companyId]];
    }

    /** A payment touches the receipt and not the expense: {@see HearsBills} hears of it and asks here. */
    public function alsoChangesWith(): array
    {
        return [];
    }

    public function complete(OdooScope $scope, RemoteRecord $record): RemoteRecord
    {
        $isOwedToAnEmployee = ($record->values['payment_mode'] ?? null) === 'own_account';

        return new RemoteRecord(ref: $record->ref, values: [self::RECEIPT => $isOwedToAnEmployee ? $this->receipts->of(scope: $scope, expense: $record) : null] + $record->values, writtenAt: $record->writtenAt);
    }

    protected function markOn(RemoteRecord $record): mixed
    {
        return $record->values['description'] ?? null;
    }

    public function postingOf(RemoteRecord $record): PostingState
    {
        return match (true) {
            ($record->values['state'] ?? null) === 'refused' => PostingState::Cancelled,
            isset($record->values[self::RECEIPT]) => $record->values[self::RECEIPT]['posting'],
            $this->isPaidByTheCompany(record: $record) => PostingState::Posted,
            default => PostingState::NotPosted,
        };
    }

    protected function dayOf(RemoteRecord $record): string
    {
        return (string) ($record->values['date'] ?? '');
    }

    public function openOf(RemoteRecord $record): ?string
    {
        return $this->isPaidByTheCompany(record: $record) ? '0' : ($record->values[self::RECEIPT]['open'] ?? null);
    }

    /** What went out of an account of the company at once leaves nothing open. */
    private function isPaidByTheCompany(RemoteRecord $record): bool
    {
        return ($record->values['payment_mode'] ?? null) === 'company_account' && in_array($record->values['state'] ?? null, ['paid', 'done'], true);
    }

    protected function totalOf(RemoteRecord $record): string
    {
        return (string) $record->values['total_amount_currency'];
    }

    protected function asTyped(OdooScope $scope, RemoteRecord $record, string $country): ?array
    {
        $values = $record->values;
        $isTheirOwnMoney = ($values['payment_mode'] ?? null) === 'own_account';
        $employee = $this->links->localOf(scope: $scope, remote: new RemoteRef(model: 'hr.employee', id: (int) ExpenseWrite::idOf($values['employee_id'] ?? null)), type: ExpenseInOdoo::EMPLOYEE);
        if (($isTheirOwnMoney && $employee === null) || self::nameOf($values['currency_id'] ?? null) === '' || $this->dayOf(record: $record) === '') {
            return null;
        }
        $tax = (string) ($values['tax_amount_currency'] ?? '0');

        return [
            'country' => $country,
            'category' => $this->categoryOf(scope: $scope, journal: null),
            'paid_by' => $isTheirOwnMoney ? ShopExpense::PAID_BY_AN_EMPLOYEE : ShopExpense::PAID_BY_THE_COMPANY,
            'employee_id' => $isTheirOwnMoney ? (int) $employee->id : null,
            'supplier_id' => $this->supplierOf(scope: $scope, partner: ExpenseWrite::idOf($values['vendor_id'] ?? null)),
            'party_name' => self::nameOf($values['vendor_id'] ?? null) ?: self::nameOf($values['employee_id'] ?? null),
            'document_type' => ExpenseDocument::Claim->value,
            'description' => self::text($values['name'] ?? null),
            'issued_on' => $this->dayOf(record: $record),
            'currency' => self::nameOf($values['currency_id']),
            'net' => Money::of($this->totalOf(record: $record))->minus($tax)->toStorage(),
            'tax_recoverable' => $tax,
        ];
    }
}
