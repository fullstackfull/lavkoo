<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Models\OperationalCostInvoice;
use App\Models\ProviderFulfillment;
use App\Models\SupplierBill;
use App\Models\SupplierBillShare;
use App\Models\SupplierClaim;
use App\Services\DirectSupply\Support\ShopNews;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\CostLedger;
use App\Services\OperationalCosts\Data\CostDraft;
use App\Services\OperationalCosts\Data\RecordOutcome;
use App\Services\OperationalCosts\Shipments\ShipmentCostService;
use App\Services\OperationalCosts\Shipments\ShipmentFactsFactory;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Turns the parts of an approved bill into costs. The goods become the one cost of their line (CostOfADirectLine); a shipping or another fee is a cost of its own, once. Nothing
 * here makes a cost layer: the goods never lay on a shelf of ours.
 */
class DirectBillPosting
{
    public function __construct(
        private readonly CostLedger $ledger,
        private readonly FxConverter $fx,
        private readonly DirectOrders $orders,
        private readonly SupplierClaims $claims,
        private readonly ClosedBooks $closedBooks,
        private readonly ShipmentCostService $shipmentCosts,
        private readonly ShipmentFactsFactory $shipmentFacts,
        private readonly ShopNews $news,
    ) {
    }

    /** What approving the bill does; InvoiceService calls it inside the transaction that marks the invoice approved. */
    public function approve(OperationalCostInvoice $invoice): int
    {
        if (!SupplySwitches::isOn(SupplySwitches::BILLS)) {
            throw new SupplyRefusal('bills_are_off');
        }
        $bill = SupplierBill::query()->where('invoice_id', $invoice->id)->lockForUpdate()->firstOrFail();
        $this->mustFitTheOrders($invoice);
        $count = $this->post($invoice);
        $this->news->tell(
            domain: OdooDomain::Purchasing, name: ShopNews::BILL_APPROVED, of: new LocalRef(type: 'supplier_bill', id: (string) $invoice->id, version: '1'), orderedBy: 'supplier:' . $bill->supplier_id,
            country: null, company: $bill->legal_entity_id,
        );

        return $count;
    }

    /** Books the parts of the bill that are not booked yet, at the rate of this day, and keeps that rate. */
    public function post(OperationalCostInvoice $invoice): int
    {
        $base = $this->fx->baseCurrency();
        $parts = SupplierBillShare::query()->where('invoice_id', $invoice->id)->where('counts', false)->lockForUpdate()->get();
        foreach ($parts as $part) {
            $converted = $this->fx->convert(Money::of($part->amount), $part->currency, $base);
            $part->forceFill([
                'counts' => true, 'rate' => $converted === null ? null : $converted['rate']->toScale(10), 'rate_on' => $converted === null ? null : now()->toDateString(),
                'base_amount' => $converted === null ? null : $converted['amount']->toStorage(), 'base_currency' => $converted === null ? null : $base,
            ])->save();
        }
        if ($parts->isNotEmpty()) {
            $this->refresh(invoiceId: $invoice->id);
        }

        return $parts->count();
    }

    /** Reads again what the booked parts of a bill come to. Done twice it changes nothing. */
    public function refresh(int $invoiceId): void
    {
        $parts = SupplierBillShare::query()->where('invoice_id', $invoiceId)->where('counts', true)->with(['line.directOrder', 'bill', 'item'])->orderBy('id')->get();
        foreach ($parts as $part) {
            if ($part->kind !== SupplierBills::GOODS) {
                $this->fee($part);
            }
        }
        $parts->map(static fn (SupplierBillShare $part): DirectOrder => $part->line->directOrder)->unique('id')->each(fn (DirectOrder $order) => $this->orders->refreshCosts($order));
        SupplierClaim::query()->whereIn('id', $parts->pluck('claim_id')->filter()->unique())->get()->each(fn (SupplierClaim $claim): SupplierClaim => $this->claims->weigh($claim));
    }

    /** No more units are billed than were ordered, and no more is credited than was billed. */
    public function mustFitTheOrders(OperationalCostInvoice $invoice): void
    {
        $lineIds = SupplierBillShare::query()->where('invoice_id', $invoice->id)->pluck('direct_order_line_id')->unique();
        foreach (DirectOrderLine::query()->whereIn('id', $lineIds)->orderBy('id')->lockForUpdate()->with('directOrder')->get() as $line) {
            $shares = SupplierBillShare::query()->where('direct_order_line_id', $line->id)->where(static fn ($open) => $open->where('counts', true)->orWhere('invoice_id', $invoice->id))->get();
            $goods = $shares->where('kind', SupplierBills::GOODS);
            $billed = Money::sum($goods->pluck('quantity')->filter(static fn (string $quantity): bool => Money::of($quantity)->isPositive()));
            // Units the supplier agreed to call off may be on a bill of theirs from before, so what was ordered is the bound; the claim for them says the rest.
            if ($billed->compareTo($line->quantity) > 0) {
                throw new SupplyRefusal('more_billed_than_ordered');
            }
            if (Money::sum($goods->pluck('quantity'))->isNegative() || $shares->groupBy('kind')->contains(static fn ($ofAKind): bool => Money::sum($ofAKind->pluck('amount'))->isNegative())) {
                throw new SupplyRefusal('more_credited_than_billed');
            }
            if ($line->directOrder->state !== DirectOrderState::CalledOff->value && DirectOrderState::from($line->directOrder->state)->isBeforeTheRequest()) {
                throw new SupplyRefusal('not_at_this_stage');
            }
        }
    }

    private function fee(SupplierBillShare $part): void
    {
        $order = $part->line->directOrder;
        $parcel = $order->provider_fulfillment_id === null ? null : ProviderFulfillment::query()->find($order->provider_fulfillment_id);
        $amount = $part->cost();
        $base = $part->costInBase();
        $billedOn = CarbonImmutable::parse($part->bill->invoice->invoice_date);
        $closedUntil = $this->closedBooks->until(companyId: $order->legal_entity_id);
        $outcome = $this->ledger->record(new CostDraft(
            subjectType: $parcel === null ? $part->line->line_type : 'shipment',
            subjectId: $parcel === null ? $part->line->line_id : (int) $parcel->id,
            component: CostComponent::from($part->item->cost_component),
            state: $part->bill->tax_state === SupplierBills::TAX_UNDECIDED && $part->tax_amount !== null && !Money::of($part->tax_amount)->isZero() ? CostState::Estimated : CostState::Actual,
            amount: $amount,
            currency: $part->currency,
            periodDate: $closedUntil !== null && $billedOn->lte($closedUntil) ? CarbonImmutable::now()->max($closedUntil->addDay()) : $billedOn,
            source: CostOfADirectLine::SOURCE,
            identity: 'direct-bill-part:' . $part->id . ':' . $amount->toStorage(),
            serviceRef: 'direct-bill:' . $part->id,
            salesChannel: $order->sales_channel === '' ? null : $order->sales_channel,
            accountId: $order->account_id,
            orderId: $order->order_id,
            externalOrderMappingId: $order->external_order_mapping_id,
            providerFulfillmentId: $parcel?->id,
            productId: $part->line->product_id,
            sku: $part->line->sku,
            invoiceItemId: $part->invoice_item_id,
            externalReference: $part->bill->invoice->invoice_number,
            calcInputs: ['invoice_id' => $part->invoice_id, 'part' => $part->id],
            occurredAt: $billedOn,
            fxRate: Money::ofNullable($part->rate),
            baseAmount: $base,
            baseCurrency: $base === null ? null : $part->base_currency,
            allocationStatus: $parcel === null ? 'not_applicable' : 'pending',
            retiresEstimates: $parcel !== null && $amount->isPositive(),
        ));
        if ($parcel !== null && $outcome->result === RecordOutcome::CREATED) {
            $this->shipmentCosts->allocateActual($outcome->entry, $this->shipmentFacts->forFulfillment($parcel));
        }
        if ($part->entry_id !== $outcome->entry->id) {
            $part->forceFill(['entry_id' => $outcome->entry->id])->save();
        }
    }
}
