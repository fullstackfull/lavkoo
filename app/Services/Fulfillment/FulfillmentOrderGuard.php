<?php

namespace App\Services\Fulfillment;

use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Refund\WhatACancellationGaveBack;
use Illuminate\Support\Facades\DB;

/**
 * Stops the parent order being marked delivered while a provider shipment is still outstanding — or while a
 * line owned by a provider has not even been handed over to it yet — and stops a closed order that was paid back, or whose
 * provider shipments were closed with it, being made live again.
 *
 * Asked by the six places that write an order's status, and by the order-edit funnel. An open order with no provider
 * fulfillments (every existing order, and any all-in-house order) is never blocked, so the existing
 * flow is unchanged for it. A provider that cannot report delivery (M5AZN documents no status webhook)
 * is handled by an operator marking that one fulfillment delivered, with a reason, which is audited.
 */
class FulfillmentOrderGuard
{
    /** Statuses of an order that is live again: moving a closed order into one of them would revive it, and so would delivering it. */
    private const REOPENING_STATUSES = ['pending', 'confirmed', 'processing', 'out_for_delivery'];

    public function __construct(
        private readonly FulfillmentAggregator $aggregator,
        private readonly BnplMode $payLater,
        private readonly WhatACancellationGaveBack $cancellationRefunds,
    ) {
    }

    /**
     * Why this order may not move to `$newStatus`, or null when it may. The one question every place that writes an
     * order's status asks before writing: the admin and vendor panels, both seller APIs (the newer one on two screens)
     * and the delivery-man app. A courier's webhook asks nothing here, because it never moves a closed order.
     */
    public function statusChangeBlockedReason(int $orderId, string $newStatus): ?string
    {
        return match (true) {
            $newStatus === 'delivered' => $this->paymentBlockedReason($orderId)
                ?? $this->deliveryBlockedReason($orderId)
                ?? $this->paidBackBlockedReason($orderId),
            in_array($newStatus, self::REOPENING_STATUSES, true) => $this->paymentBlockedReason($orderId)
                ?? $this->reopenBlockedReason($orderId)
                ?? $this->paidBackBlockedReason($orderId),
            default => null,
        };
    }

    /**
     * An order whose buy-now-pay-later promise is over is not paid for, whatever its own columns say: nobody owes the shop anything for it. While
     * `gcc.payments.bnpl.mode` is off, which is how it ships, no order is read to ask.
     */
    private function paymentBlockedReason(int $orderId): ?string
    {
        if (!$this->payLater->isOn()) {
            return null;
        }

        $order = Order::withoutGlobalScopes()->find($orderId);

        return $order === null ? null : app(BnplOrderDesk::class)->whyItMayNotGoOut($order);
    }

    /** A translated reason the order cannot be marked delivered yet, or null when it may be. */
    public function deliveryBlockedReason(int $orderId): ?string
    {
        if (!FulfillmentSchema::ready() || !$this->hasProviderWork($orderId)) {
            return null;
        }

        $summary = $this->aggregator->summarize($orderId);

        return $summary->deliveryBlockedReason === null ? null : translate($summary->deliveryBlockedReason);
    }

    /**
     * Why this order's lines may not be edited, or null when they may.
     *
     * The platform lets an admin or vendor edit a pending / confirmed order's lines: quantities change, lines are
     * deleted and new ones added. A provider-owned line is frozen at checkout and is sent to its provider as
     * frozen, so an edit would leave the provider shipping something other than what the order now says - and
     * a provider-owned product ADDED by an edit would never get an ownership snapshot at all, silently becoming an
     * in-house line nobody ships. Until an edit can re-snapshot and amend the provider's order, such orders are
     * cancelled and re-placed instead of edited.
     *
     * @param iterable<array<string, mixed>> $editedLines the lines the edit would save (to catch an added provider product)
     */
    public function editBlockedReason(int $orderId, iterable $editedLines = []): ?string
    {
        if (!FulfillmentSchema::ready()) {
            return null;
        }

        if ($this->hasProviderWork($orderId)) {
            return translate('order_with_provider_items_cannot_be_edited');
        }

        $productIds = collect($editedLines)->pluck('product_id')->filter()->unique()->values();
        if ($productIds->isNotEmpty() && FulfillmentSchema::productColumnReady()
            && DB::table('products')->whereIn('id', $productIds)->whereNotNull('fulfillment_provider')->exists()) {
            return translate('provider_product_cannot_be_added_to_existing_order');
        }

        return null;
    }

    /**
     * A closed order's provider shipments were cancelled and its unrouted provider lines were closed with it. Reopening
     * the order would leave goods nobody ships, so a closed order with provider lines is placed again instead.
     */
    private function reopenBlockedReason(int $orderId): ?string
    {
        if (!FulfillmentSchema::ready() || !$this->hasProviderWork($orderId)) {
            return null;
        }

        $closed = DB::table('orders')->where('id', $orderId)->whereIn('order_status', OrderEligibility::CLOSED_STATUSES)->exists();

        return $closed ? translate('closed_order_with_provider_items_cannot_be_reopened') : null;
    }

    /**
     * A closed order whose payment a cancellation has already given back stays closed, whatever closed word it carries now: made
     * live again it would hand over the goods and the money (e:331). An order cancelled while nothing was owed is not held here.
     *
     * The ledger has no index on the reference, so it is asked about a closed order only and never on an ordinary move.
     */
    private function paidBackBlockedReason(int $orderId): ?string
    {
        $closed = DB::table('orders')->where('id', $orderId)->whereIn('order_status', OrderEligibility::CLOSED_STATUSES)
            ->first(['id', 'customer_id', 'is_guest']);

        return $closed !== null && $this->cancellationRefunds->forOrder((array) $closed) !== null
            ? translate('the_payment_of_this_order_went_back_to_the_customer_when_it_was_cancelled_so_it_cannot_be_reopened')
            : null;
    }

    /** True once any line of the order belongs to a provider, whether or not it has been handed over yet. */
    private function hasProviderWork(int $orderId): bool
    {
        return ProviderFulfillmentItem::where('order_id', $orderId)->exists() || ProviderFulfillment::where('order_id', $orderId)->exists();
    }
}
