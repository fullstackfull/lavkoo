<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\PostingState;
use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Supplier;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Expenses\Writes\CreateSupplierBill;
use App\Services\Odoo\Expenses\Writes\ExpenseWrite;

/** The supplier bills and credit notes of the journals that were named as journals of expenses. The bills of the goods belong to the purchases and are not asked for. */
final readonly class HearsBills extends TakesFromOdoo
{
    public function __construct(
        ExpenseSettings $settings,
        PolicyBook $policies,
        LinkBook $links,
        ReadsOdoo $odoo,
        ExpenseBook $book,
        ExpenseHistory $history,
        ExpenseInOdoo $inOdoo,
        EmployeeReceipts $receipts,
        private HearsEmployeeExpenses $claims,
    ) {
        parent::__construct(settings: $settings, policies: $policies, links: $links, odoo: $odoo, book: $book, history: $history, inOdoo: $inOdoo, receipts: $receipts);
    }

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
            // What employees are owed is a document too, and its payment is heard nowhere else.
            ...($this->receipts->areKnown(scope: $scope) ? ['|', ['line_ids.expense_id', '!=', false]] : []),
            ...($journals === [] ? [] : ['|', ['journal_id', 'in', $journals]]),
            ['invoice_origin', '=like', $this->inOdoo->beginningOfMarks(scope: $scope) . '%'],
        ];
    }

    public function alsoChangesWith(): array
    {
        return ['account.move.line:move_id'];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->asExpenses(scope: $scope, record: $record, isReal: false) ?? parent::preview(scope: $scope, record: $record);
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->asExpenses(scope: $scope, record: $record, isReal: true) ?? parent::take(scope: $scope, record: $record);
    }

    /** The receipt of employees is no bill of its own: each expense on it is looked at again. Null for a bill. */
    private function asExpenses(OdooScope $scope, RemoteRecord $record, bool $isReal): ?InboundResult
    {
        $ids = $this->receipts->expensesOn(scope: $scope, document: $record->ref->id);
        if ($ids === []) {
            return null;
        }
        $results = [];
        foreach ($this->odoo->all(scope: $scope, model: $this->claims->model(), where: [...$this->claims->where(scope: $scope), ['id', 'in', $ids]], fields: $this->claims->fields(scope: $scope)) as $expense) {
            $results[] = $isReal ? $this->claims->take(scope: $scope, record: $expense) : $this->claims->preview(scope: $scope, record: $expense);
        }
        foreach ([InboundResult::Conflict, InboundResult::NeedsTying, InboundResult::Refused, InboundResult::Created, InboundResult::Updated, InboundResult::Unchanged] as $result) {
            if (in_array($result, $results, true)) {
                return $result;
            }
        }

        return InboundResult::OutOfScope;
    }

    protected function markOn(RemoteRecord $record): mixed
    {
        return $record->values['invoice_origin'] ?? null;
    }

    public function postingOf(RemoteRecord $record): PostingState
    {
        return EmployeeReceipts::postingOf(document: $record);
    }

    protected function dayOf(RemoteRecord $record): string
    {
        return (string) ($record->values['invoice_date'] ?? '');
    }

    public function openOf(RemoteRecord $record): ?string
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
