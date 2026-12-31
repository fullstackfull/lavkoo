<?php

namespace App\Services\Odoo\Purchases;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\OperationalCostInvoice;
use App\Models\SupplierBill;
use App\Services\DirectSupply\SupplierBills;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\OperationalCosts\Support\Money;

/**
 * The bills of suppliers over there. One that is ours by its supplier, its number, its currency and its amount is tied to ours; another amount is a difference for a person. A bill
 * that only stands there is listed as such: none is made here from it, and none of ours is changed or called paid by it.
 */
class BillsInOdoo implements HearsOdoo
{
    private const KINDS = ['in_invoice' => SupplierBills::BILL, 'in_refund' => SupplierBills::CREDIT_NOTE];

    public function __construct(private readonly LinkBook $links)
    {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Purchasing;
    }

    public function model(): string
    {
        return 'account.move';
    }

    public function fields(OdooScope $scope): array
    {
        return ['move_type', 'state', 'partner_id', 'ref', 'currency_id', 'amount_total', 'amount_residual', 'payment_state', 'invoice_date', 'company_id'];
    }

    public function where(OdooScope $scope): array
    {
        return [['company_id', '=', $scope->companyId], ['move_type', 'in', array_keys(self::KINDS)]];
    }

    public function alsoChangesWith(): array
    {
        return [];
    }

    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        return $this->judge($scope, $record)[0];
    }

    public function take(OdooScope $scope, RemoteRecord $record): InboundResult
    {
        [$result, $bill] = $this->judge($scope, $record);
        if ($result === InboundResult::Updated) {
            $this->links->tie($scope, new LocalRef(type: 'supplier_bill', id: (string) $bill->invoice_id, version: '1'), $record->ref, ['amount_total' => Money::of($bill->invoice->total)->abs()->toStorage()]);
        }

        return $result;
    }

    /** @return array{0: InboundResult, 1: ?SupplierBill} */
    private function judge(OdooScope $scope, RemoteRecord $record): array
    {
        $values = $record->values;
        $kind = self::KINDS[RemoteValue::text($values['move_type'] ?? null)] ?? null;
        if ($kind === null || RemoteValue::id($values['company_id'] ?? null) !== $scope->companyId) {
            return [InboundResult::OutOfScope, null];
        }
        $isCancelled = RemoteValue::text($values['state'] ?? null) === 'cancel';
        $tied = $this->links->localOf($scope, $record->ref, 'supplier_bill');
        if ($tied !== null) {
            $bill = SupplierBill::query()->with('invoice')->where('invoice_id', (int) $tied->id)->first();

            return [$bill !== null && !$isCancelled && $this->isTheSame($bill, $values) ? InboundResult::Unchanged : InboundResult::Conflict, $bill];
        }
        $bill = $isCancelled ? null : $this->ours($scope, $values, $kind);

        return match (true) {
            $bill === null => [InboundResult::NeedsTying, null],
            !$this->isTheSame($bill, $values) || $this->links->remoteOf($scope, new LocalRef(type: 'supplier_bill', id: (string) $bill->invoice_id), $this->model()) !== null => [InboundResult::Conflict, $bill],
            default => [InboundResult::Updated, $bill],
        };
    }

    /** @param array<string, mixed> $values */
    private function ours(OdooScope $scope, array $values, string $kind): ?SupplierBill
    {
        $partner = RemoteValue::id($values['partner_id'] ?? null);
        $number = RemoteValue::text($values['ref'] ?? null);
        $supplier = $partner === null ? null : $this->links->localOf($scope, new RemoteRef(model: 'res.partner', id: $partner), 'supplier');
        if ($supplier === null || $number === '') {
            return null;
        }

        return SupplierBill::query()->with('invoice')->where('supplier_id', (int) $supplier->id)->where('kind', $kind)->where('legal_entity_id', $scope->legalEntityId)
            ->whereHas('invoice', static fn ($invoice) => $invoice->where('invoice_number', $number)->where('status', '!=', OperationalCostInvoice::STATUS_VOID))->first();
    }

    /** @param array<string, mixed> $values */
    private function isTheSame(SupplierBill $bill, array $values): bool
    {
        $currency = is_array($values['currency_id'] ?? null) ? RemoteValue::text($values['currency_id'][1] ?? null) : '';

        return $currency === $bill->invoice->currency && RemoteValue::same(Money::of($bill->invoice->total)->abs(), $values['amount_total'] ?? null);
    }
}
