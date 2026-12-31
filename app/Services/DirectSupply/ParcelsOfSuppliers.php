<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\DirectSupply\GoodsSource;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectOrder;
use App\Models\DirectOrderLine;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Models\SupplyAgreement;
use App\Services\DirectSupply\Support\SupplyRefusal;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\DirectSupply\Support\WhoseSale;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Sales\SaleLine;
use App\Services\OperationalCosts\Support\Money;

/**
 * A parcel that the service of a supplier took on is a request to that supplier: this writes it down, with the number, the tracking and the way of the goods as the parcel tells them.
 * It sends nothing. A parcel of a carrier that no agreement names is a parcel of ours and is left alone.
 */
class ParcelsOfSuppliers
{
    private const ON_THE_WAY = [FulfillmentStatus::InTransit, FulfillmentStatus::OutForDelivery, FulfillmentStatus::DeliveryPostponed, FulfillmentStatus::DeliveryFailed, FulfillmentStatus::Delivered, FulfillmentStatus::Returned];

    public function __construct(
        private readonly SupplyAgreements $agreements,
        private readonly SourcesOfLines $sources,
        private readonly DirectOrders $orders,
        private readonly DirectDeliveries $deliveries,
        private readonly WhoseSale $whose,
    ) {
    }

    /** Read as often as the parcel changes; the same parcel in the same state changes nothing. */
    public function read(ProviderFulfillment $parcel): ?DirectOrder
    {
        if (!SupplySwitches::isOn(SupplySwitches::PARCELS)) {
            return null;
        }
        $known = DirectOrder::query()->where('provider_fulfillment_id', $parcel->id)->first();
        if ($known === null) {
            $known = $parcel->submitted_at === null || $parcel->status === FulfillmentStatus::DryRun ? null : $this->begin($parcel);
        }
        if ($known === null) {
            return null;
        }
        if ($parcel->provider_reference !== null && DirectOrderState::from($known->state) !== DirectOrderState::CalledOff && $known->supplier_order_number !== $parcel->provider_reference) {
            $known = $this->orders->accepted($known, (string) $parcel->provider_reference, adminId: null);
        }
        $this->follow($known, $parcel);

        return $known->fresh();
    }

    /** Whether Odoo, and not we, asks the supplier for this parcel. Where two agreements answer alike nobody knows who asks, so nothing is sent from here either. */
    public function odooAsksFor(ProviderFulfillment $parcel): bool
    {
        if (!SupplySwitches::isOn(SupplySwitches::ODOO_SENDS)) {
            return false;
        }

        try {
            return $this->agreementFor($parcel)?->request_sent_by === 'odoo';
        } catch (SupplyRefusal) {
            return true;
        }
    }

    private function agreementFor(ProviderFulfillment $parcel): ?SupplyAgreement
    {
        if (!SupplyAgreement::query()->where('provider_code', $parcel->provider)->where('status', SupplyAgreements::APPROVED)->exists()) {
            return null;
        }
        $sale = $this->whose->saleOfOrder(orderId: $parcel->order_id);

        return $sale === null ? null : $this->agreements->answering(sale: $sale, providerCode: $parcel->provider);
    }

    private function begin(ProviderFulfillment $parcel): ?DirectOrder
    {
        $agreement = $this->agreementFor($parcel);
        // The supplier was asked by Odoo: that request is written there, and a parcel of ours beside it would be a second one.
        if ($agreement === null || $agreement->request_sent_by === 'odoo') {
            return null;
        }
        $sale = $this->whose->saleOfOrder(orderId: $parcel->order_id);
        $costs = [];
        $currency = null;
        foreach ($parcel->items()->get() as $item) {
            $line = $this->lineOf($sale, $item);
            if ($line === null) {
                continue;
            }
            $this->sources->say(sale: $sale, line: $line, source: GoodsSource::SupplierDirect, supplierId: $agreement->supplier_id, adminId: null, from: SourcesOfLines::BY_A_PARCEL, providerCode: $parcel->provider);
            $costs[$line->targetType . ':' . $line->targetId] = $item->unit_cost;
            $currency ??= $item->snapshot['mapping']['supplier_cost_currency'] ?? null;
        }
        if ($costs === []) {
            return null;
        }
        $order = $this->orders->prepare(sale: $sale, adminId: null, unitCosts: $costs, currency: $currency)->first(static fn (DirectOrder $order): bool => $order->supplier_id === $agreement->supplier_id && $order->once_key !== null);
        if ($order->provider_fulfillment_id !== null && $order->provider_fulfillment_id !== $parcel->id) {
            throw new SupplyRefusal('another_parcel_of_this_request');
        }
        $order->forceFill(['provider_fulfillment_id' => $parcel->id])->save();

        return $this->orders->sent(order: $order, supplierNumber: null, adminId: null);
    }

    private function follow(DirectOrder $order, ProviderFulfillment $parcel): void
    {
        if ($parcel->status === FulfillmentStatus::Cancelled) {
            // The service of the supplier confirmed that it does not send it, which is the agreement a person would otherwise ask them for.
            $this->orders->callOff(order: $order, quantities: [], why: 'parcel_cancelled', supplierAgreed: true, adminId: null);

            return;
        }
        if ($order->state === DirectOrderState::CalledOff->value) {
            return;
        }
        foreach ($order->lines()->get() as $line) {
            foreach ($this->happened($parcel) as $kind => $when) {
                $units = Money::of($line->quantity)->minus($line->quantity_called_off)->minus(DirectDeliveries::unitsOf($line, $kind));
                if ($units->isPositive()) {
                    $this->deliveries->tell(
                        line: $line, kind: $kind, quantity: $units->toStorage(), reference: 'parcel-' . $parcel->id, toldBy: SourcesOfLines::BY_A_PARCEL, adminId: null,
                        happenedAt: $when, trackingNumber: $parcel->tracking_number, carrier: $parcel->provider,
                    );
                }
            }
        }
    }

    /** @return array<string, \Carbon\CarbonInterface|null> */
    private function happened(ProviderFulfillment $parcel): array
    {
        return array_filter([
            DirectDeliveries::SHIPPED => in_array($parcel->status, self::ON_THE_WAY, true) ? $parcel->shipped_at ?? now() : null,
            DirectDeliveries::DELIVERED => $parcel->status === FulfillmentStatus::Delivered || ($parcel->status === FulfillmentStatus::Returned && $parcel->delivered_at !== null) ? $parcel->delivered_at ?? now() : null,
            DirectDeliveries::RETURNED => $parcel->status === FulfillmentStatus::Returned && $parcel->delivered_at !== null ? $parcel->returned_at ?? now() : null,
        ]);
    }

    private function lineOf(SaleDocument $sale, ProviderFulfillmentItem $item): ?SaleLine
    {
        $lines = collect($sale->lines);

        return $lines->first(static fn (SaleLine $line): bool => $line->targetType === 'order_line' && $line->targetId === $item->order_detail_id)
            ?? $lines->first(static fn (SaleLine $line): bool => $line->targetType !== 'order_line' && $line->productId === $item->product_id && $line->variantKey === (string) $item->variant_key)
            ?? $lines->first(static fn (SaleLine $line): bool => $line->targetType !== 'order_line' && $line->productId === $item->product_id);
    }
}
