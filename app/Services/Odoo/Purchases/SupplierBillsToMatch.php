<?php

namespace App\Services\Odoo\Purchases;

use App\Models\OperationalCostInvoice;
use App\Models\SupplierBill;
use App\Models\SupplierMoneyUse;
use App\Services\DirectSupply\SupplierAccounts;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\OperationalCosts\Support\Money;

/** The bills of suppliers as we approved them, beside the bills that stand in the books. It only reads. */
class SupplierBillsToMatch implements GivesRowsToMatch
{
    private const FIELDS = ['move_type', 'state', 'partner_id', 'ref', 'currency_id', 'amount_total', 'amount_untaxed', 'amount_tax', 'amount_residual', 'invoice_date', 'company_id'];

    public function __construct(
        private readonly LinkBook $links,
        private readonly ReadsOdoo $odoo,
        private readonly SupplierAccounts $accounts,
    ) {
    }

    public function kind(): string
    {
        return 'supplier_bills';
    }

    public function needsSides(): array
    {
        return ['shop', 'odoo'];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        $given = [];
        $bills = SupplierBill::query()->with('invoice')->where('legal_entity_id', $scope->legalEntityId)->whereHas('invoice', static fn ($invoice) => $invoice
            ->where('status', OperationalCostInvoice::STATUS_APPROVED)->whereDate('invoice_date', '>=', $period->from)->whereDate('invoice_date', '<=', $period->until))->orderBy('id')->get();
        foreach ($bills as $bill) {
            foreach ($this->both($scope, $bill) as $row) {
                $given[$row->remote?->id ?? 0] = true;
                yield $row;
            }
        }
        foreach ($this->odoo->all($scope, 'account.move', [
            ['company_id', '=', $scope->companyId], ['move_type', 'in', ['in_invoice', 'in_refund']], ['state', '!=', 'cancel'], ['invoice_date', '>=', $period->from], ['invoice_date', '<=', $period->until],
        ], self::FIELDS) as $record) {
            if (isset($given[$record->ref->id])) {
                continue;
            }
            $local = $this->links->localOf($scope, $record->ref, 'supplier_bill');
            $bill = $local === null ? null : SupplierBill::query()->with('invoice')->where('invoice_id', (int) $local->id)->where('legal_entity_id', $scope->legalEntityId)->first();
            // Its other side is dated outside the period: both are given, or one of them would look missing.
            if ($bill !== null && $bill->invoice->status === OperationalCostInvoice::STATUS_APPROVED) {
                yield $this->ours($scope, $bill);
            }
            yield $this->theirs($record, $local);
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        $ids = match ($local->type) {
            'supplier_bill' => [(int) $local->id],
            'direct_order' => SupplierBill::query()->whereIn('invoice_id', static fn ($shares) => $shares->from('supplier_bill_shares')->join('direct_order_lines', 'direct_order_lines.id', '=', 'supplier_bill_shares.direct_order_line_id')
                ->where('direct_order_lines.direct_order_id', (int) $local->id)->where('supplier_bill_shares.counts', true)->select('supplier_bill_shares.invoice_id'))->pluck('invoice_id')->all(),
            default => [],
        };
        foreach (SupplierBill::query()->with('invoice')->whereIn('invoice_id', $ids)->where('legal_entity_id', $scope->legalEntityId)->orderBy('id')->get() as $bill) {
            if ($bill->invoice->status === OperationalCostInvoice::STATUS_APPROVED) {
                yield from $this->both($scope, $bill);
            }
        }
    }

    /** @return iterable<MatchingRow> */
    private function both(OdooScope $scope, SupplierBill $bill): iterable
    {
        yield $this->ours($scope, $bill);
        $local = $this->ref($bill);
        $remote = $this->links->remoteOf($scope, $local, 'account.move');
        $record = $remote === null ? null : $this->odoo->one($scope, $remote, self::FIELDS);
        if ($record !== null && RemoteValue::text($record->values['state'] ?? null) !== 'cancel') {
            yield $this->theirs($record, $local);
        }
    }

    private function ours(OdooScope $scope, SupplierBill $bill): MatchingRow
    {
        $invoice = $bill->invoice;
        $partner = $this->links->remoteOf($scope, new LocalRef(type: 'supplier', id: (string) $bill->supplier_id), 'res.partner');

        return new MatchingRow(
            side: 'shop',
            event: 'supplier_bill:' . $bill->invoice_id,
            reference: $invoice->invoice_number,
            currency: $invoice->currency,
            amount: Money::of($invoice->total)->toStorage(),
            happenedOn: $invoice->invoice_date->toDateString(),
            figures: ['net' => Money::of($invoice->subtotal)->toStorage(), 'tax' => Money::of($invoice->tax_total)->toStorage(), 'document' => $bill->kind]
                + (SupplierMoneyUse::query()->where('invoice_id', $invoice->id)->exists() ? ['open' => $this->accounts->unpaid($invoice)->toStorage()] : [])
                + ($partner === null ? [] : ['party' => 'supplier:' . $bill->supplier_id]),
            local: $this->ref($bill),
        );
    }

    private function theirs(RemoteRecord $record, ?LocalRef $local): MatchingRow
    {
        $values = $record->values;
        $isCredit = RemoteValue::text($values['move_type'] ?? null) === 'in_refund';
        $signed = static fn (string $field): string => (RemoteValue::money($values[$field] ?? null) ?? Money::zero())->times($isCredit ? -1 : 1)->toStorage();

        return new MatchingRow(
            side: 'odoo',
            event: $local === null ? 'odoo:account.move:' . $record->ref->id : 'supplier_bill:' . $local->id,
            reference: RemoteValue::text($values['ref'] ?? null),
            currency: is_array($values['currency_id'] ?? null) ? RemoteValue::text($values['currency_id'][1] ?? null) : '',
            amount: $signed('amount_total'),
            happenedOn: RemoteValue::text($values['invoice_date'] ?? null),
            figures: ['net' => $signed('amount_untaxed'), 'tax' => $signed('amount_tax'), 'open' => $signed('amount_residual'), 'document' => $isCredit ? 'credit_note' : 'bill'],
            local: $local,
            remote: $record->ref,
            isFinal: RemoteValue::text($values['state'] ?? null) === 'posted',
        );
    }

    private function ref(SupplierBill $bill): LocalRef
    {
        return new LocalRef(type: 'supplier_bill', id: (string) $bill->invoice_id, version: '1');
    }
}
