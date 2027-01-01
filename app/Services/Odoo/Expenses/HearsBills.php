<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\PostingState;
use App\Enums\Odoo\OdooDomain;
use App\Models\Supplier;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;
use App\Services\Odoo\Expenses\Writes\ExpenseWrite;

/** The supplier bills and credit notes of the journals that were named as journals of expenses. The bills of the goods belong to the purchases and are not asked for. */
final readonly class HearsBills extends TakesFromOdoo
{
    public function model(): string
    {
        return CreateSupplierBill::MODEL;
    }

    public function fields(OdooScope $scope): array
    {
        return ['name', 'move_type', 'state', 'payment_state', 'company_id', 'partner_id', 'journal_id', 'currency_id', 'invoice_date', 'invoice_date_due', 'ref', 'invoice_origin', 'amount_untaxed', 'amount_tax', 'amount_total', 'amount_residual'];
    }

    public function where(OdooScope $scope): array
    {
        $journals = array_values(array_filter(array_map(intval(...), (array) $this->policies->setting(scope: $scope, domain: OdooDomain::Expenses, name: 'read_journals'))));

        // Without a journal by name only what this shop wrote itself is beyond doubt.
        return [
            ['company_id', '=', $scope->companyId],
            ['move_type', 'in', ['in_invoice', 'in_refund', 'in_receipt']],
            ...($journals === [] ? [] : ['|', ['journal_id', 'in', $journals]]),
            ['invoice_origin', '=like', $this->inOdoo->beginningOfMarks(scope: $scope) . '%'],
        ];
    }

    public function alsoChangesWith(): array
    {
        return ['account.move.line:move_id'];
    }

    protected function markOn(RemoteRecord $record): mixed
    {
        return $record->values['invoice_origin'] ?? null;
    }

    protected function postingOf(RemoteRecord $record): PostingState
    {
        return match ($record->values['state'] ?? null) {
            'posted' => PostingState::Posted,
            'cancel' => PostingState::Cancelled,
            default => PostingState::NotPosted,
        };
    }

    protected function dayOf(RemoteRecord $record): string
    {
        return (string) ($record->values['invoice_date'] ?? '');
    }

    protected function openOf(RemoteRecord $record): ?string
    {
        return isset($record->values['amount_residual']) ? (string) $record->values['amount_residual'] : null;
    }

    protected function totalOf(RemoteRecord $record): string
    {
        return (string) $record->values['amount_total'];
    }

    protected function asTyped(OdooScope $scope, RemoteRecord $record, string $country): ?array
    {
        $values = $record->values;
        $partner = self::nameOf($values['partner_id'] ?? null);
        $supplier = $this->supplierOf(scope: $scope, partner: ExpenseWrite::idOf($values['partner_id'] ?? null));
        if (($supplier === null && $partner === '') || self::nameOf($values['currency_id'] ?? null) === '' || $this->dayOf(record: $record) === '') {
            return null;
        }

        return [
            'country' => $country,
            'category' => $this->categoryOf(scope: $scope, journal: ExpenseWrite::idOf($values['journal_id'] ?? null)),
            'supplier_id' => $supplier !== null && Supplier::query()->ownedBy(null)->whereKey($supplier)->exists() ? $supplier : null,
            'party_name' => $partner,
            'document_type' => ($values['move_type'] ?? null) === 'in_refund' ? ExpenseDocument::CreditNote->value : ExpenseDocument::Bill->value,
            'document_number' => self::text($values['ref'] ?? null) ?? self::text($values['name'] ?? null),
            'issued_on' => $this->dayOf(record: $record),
            'due_on' => self::text($values['invoice_date_due'] ?? null),
            'currency' => self::nameOf($values['currency_id']),
            'net' => (string) $values['amount_untaxed'],
            // Whether the tax is given back is for the person who looks at the draft; the sum stays the one of the bill either way.
            'tax_recoverable' => (string) $values['amount_tax'],
        ];
    }
}
