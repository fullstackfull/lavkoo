<?php

namespace App\Repositories\DirectSupply;

use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Models\DirectSupplyClosedBook;
use App\Models\LegalEntity;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierBillShare;
use App\Models\SupplierClaim;
use App\Models\SupplierMoney;
use App\Models\SupplyAgreement;
use App\Services\DirectSupply\SupplierClaims;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What the pages of the goods that suppliers send are read from. It only reads: every write goes through `App\Services\DirectSupply`. */
class DirectSupplyRepository
{
    /** @return Collection<int, Supplier> the platform's own suppliers; a seller's are theirs */
    public function suppliers(): Collection
    {
        return Supplier::query()->ownedBy(null)->orderBy('name')->get(['id', 'name']);
    }

    public function supplier(int $supplierId): Supplier
    {
        return Supplier::query()->ownedBy(null)->findOrFail($supplierId);
    }

    /** @return Collection<int, string> by the number of the company */
    public function companies(): Collection
    {
        return LegalEntity::query()->orderBy('id')->get(['id', 'legal_name', 'trade_name', 'country'])->mapWithKeys(static fn (LegalEntity $company): array => [$company->id => $company->trade_name ?: $company->legal_name ?: $company->country]);
    }

    /** @return Collection<int, SupplyAgreement> */
    public function agreements(): Collection
    {
        return SupplyAgreement::query()->with('supplier')->orderByRaw("CASE status WHEN 'draft' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->orderByDesc('starts_on')->orderByDesc('id')->get();
    }

    public function orders(?string $state, ?int $supplierId, ?string $search, int $perPage): LengthAwarePaginator
    {
        return DirectOrder::query()->with(['supplier', 'lines'])
            ->when($state !== null, static fn (Builder $orders): Builder => $orders->where('state', $state))
            ->when($supplierId !== null, static fn (Builder $orders): Builder => $orders->where('supplier_id', $supplierId))
            ->when($search !== null, static fn (Builder $orders): Builder => $orders->where(static fn (Builder $named): Builder => $named
                ->where('reference', $search)->orWhere('supplier_order_number', $search)->orWhere('tracking_number', $search)))
            ->orderByDesc('id')->paginate($perPage)->withQueryString();
    }

    /** @return array<string, int> */
    public function ordersByState(): array
    {
        return DirectOrder::query()->selectRaw('state, COUNT(*) as orders')->groupBy('state')->pluck('orders', 'state')->map(static fn ($orders): int => (int) $orders)->all();
    }

    public function order(int $orderId): DirectOrder
    {
        return DirectOrder::query()->with(['supplier', 'lines.deliveries', 'lines.claims.shares', 'lines.shares', 'collections'])->findOrFail($orderId);
    }

    public function line(int $lineId): DirectOrderLine
    {
        return DirectOrderLine::query()->with('directOrder')->findOrFail($lineId);
    }

    public function bills(?string $status, ?int $supplierId, int $perPage): LengthAwarePaginator
    {
        return SupplierBill::query()->with(['supplier', 'invoice'])
            ->when($supplierId !== null, static fn (Builder $bills): Builder => $bills->where('supplier_id', $supplierId))
            ->when($status !== null, static fn (Builder $bills): Builder => $bills->whereHas('invoice', static fn (Builder $invoice): Builder => $invoice->where('status', $status)))
            ->orderByDesc('id')->paginate($perPage)->withQueryString();
    }

    public function bill(int $invoiceId): SupplierBill
    {
        return SupplierBill::query()->with(['supplier', 'invoice.items'])->where('invoice_id', $invoiceId)->firstOrFail();
    }

    /** @return Collection<int, Collection<int, SupplierBillShare>> by the line of the bill */
    public function sharesOf(SupplierBill $bill): Collection
    {
        return SupplierBillShare::query()->where('invoice_id', $bill->invoice_id)->with('line.directOrder')->orderBy('id')->get()->groupBy('invoice_item_id');
    }

    /**
     * The lines this bill may be for: what this supplier was asked for, for the same company, the newest first.
     *
     * @return Collection<int, DirectOrderLine>
     */
    public function linesABillMayBeFor(SupplierBill $bill, int $limit): Collection
    {
        return DirectOrderLine::query()->with('directOrder')->where('currency', $bill->invoice->currency)
            ->whereHas('directOrder', static fn (Builder $order): Builder => $order->where('supplier_id', $bill->supplier_id)->whereNotNull('sent_at')
                ->when($bill->legal_entity_id !== null, static fn (Builder $ofCompany): Builder => $ofCompany->where(static fn (Builder $whose): Builder => $whose->where('legal_entity_id', $bill->legal_entity_id)->orWhereNull('legal_entity_id'))))
            ->orderByDesc('id')->limit($limit)->get();
    }

    /** @return Collection<int, SupplierBill> bills a payment or a top-up of this money may be used for */
    public function approvedBillsOf(int $supplierId, int $limit): Collection
    {
        return SupplierBill::query()->with('invoice')->where('supplier_id', $supplierId)->where('kind', 'bill')
            ->whereHas('invoice', static fn (Builder $invoice): Builder => $invoice->where('status', 'approved'))->orderByDesc('id')->limit($limit)->get();
    }

    /** @return Collection<int, SupplierMoney> */
    public function moneyOf(int $supplierId, int $limit): Collection
    {
        return SupplierMoney::query()->where('supplier_id', $supplierId)->with('uses')->orderByDesc('happened_on')->orderByDesc('id')->limit($limit)->get();
    }

    /** @return Collection<int, SupplierClaim> */
    public function openClaimsOf(int $supplierId): Collection
    {
        return SupplierClaim::query()->where('supplier_id', $supplierId)->whereIn('state', SupplierClaims::STILL_OPEN)->with('line.directOrder')->orderBy('opened_on')->orderBy('id')->get();
    }

    /** @return Collection<int, int> the suppliers with a bill, money or a claim */
    public function suppliersWithAnAccount(): Collection
    {
        return DB::table('supplier_bills')->select('supplier_id')
            ->union(DB::table('supplier_money')->select('supplier_id'))
            ->union(DB::table('supplier_claims')->select('supplier_id'))
            ->pluck('supplier_id')->map(static fn ($supplierId): int => (int) $supplierId);
    }

    /** @return Collection<int, DirectSupplyClosedBook> */
    public function closedBooks(): Collection
    {
        return DirectSupplyClosedBook::query()->orderByDesc('id')->limit(20)->get();
    }

    /** An order of the shop by its number, or an order of a channel by the number the channel gave it. */
    public function numberOfSale(string $saleType, string $number): ?int
    {
        $found = $saleType === 'channel_order'
            ? DB::table('external_order_mappings')->where('external_order_id', $number)->orderByDesc('id')->value('id')
            : DB::table('orders')->where('id', ctype_digit($number) ? $number : 0)->value('id');

        return $found === null ? null : (int) $found;
    }
}
