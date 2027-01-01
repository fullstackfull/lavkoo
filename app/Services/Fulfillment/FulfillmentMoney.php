<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Contracts\CarriesOwnGoods;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\PaymentMode;
use App\Models\Order;
use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use Illuminate\Support\Collection;

/**
 * The one place that decides what a provider shipment is worth and how much cash its provider collects.
 *
 * Asked when the shipment is created, when a money hold is re-evaluated, and again just before it is sent: the order
 * can be paid, part-paid or have its cash-collection rules changed in the gap between routing and dispatch, and a
 * provider told to collect cash that the customer has already paid would collect it a second time.
 *
 * Three things have to name ONE currency before a shipment leaves, because a carrier is told a figure and never what it is counted in: the
 * figures, the label the shipment is stamped with, and the account it goes out on. Where they do not, it waits (c:350, c:353).
 */
class FulfillmentMoney
{
    public function __construct(
        private readonly CodPolicy $codPolicy,
        private readonly ProviderOrderShare $shares,
        private readonly ProviderCurrency $currency,
        private readonly ProviderConnectionManager $connections,
        private readonly CashOfTheParcels $parcels,
    ) {
    }

    /**
     * @param Collection<int, ProviderFulfillmentItem> $shipmentItems this shipment's lines
     * @param Collection<int, ProviderFulfillmentItem> $allItems every non-cancelled provider line of the order
     * @param ProviderConfig|null $account the account the shipment goes out on; the carrier's platform-wide one where the caller names none
     */
    public function assess(Order $order, ProviderIdentity $provider, Collection $shipmentItems, Collection $allItems, ?ProviderConfig $account = null): MoneyAssessment
    {
        $account ??= $this->connections->config($provider);
        $figures = $this->currency->forOrder($order);
        $stamp = WhatACourierIsPaidIn::forOrder(order: $order, account: $account);
        $plan = $this->codPolicy->plan($order, $allItems);
        $decimals = $figures->decimals();
        $cod = $this->parcels->ofOne(plan: $plan, provider: $provider, shipmentItems: $shipmentItems, allItems: $allItems, decimals: $decimals);
        $blockedReason = $plan->blockedReason
            ?? ($cod === null ? HoldReason::MIXED_COD_BLOCKED : null)
            ?? ($this->hasUnconvertedLine($shipmentItems)
                || $this->hasALineInOtherMoney(lines: $shipmentItems->concat($allItems), code: $figures->code())
                || $this->wouldBeMisread(stamp: $stamp, figures: $figures->code(), account: $account) ? HoldReason::CURRENCY_UNCONVERTIBLE : null);
        $cod ??= 0.0;
        $itemsTotal = round((float) $shipmentItems->sum('line_total'), $decimals);
        $total = $this->shares->totalFor($plan->orderTotal, $order, $shipmentItems, $allItems);

        return new MoneyAssessment(
            blockedReason: $blockedReason,
            paymentMode: $plan->isCod && $cod > 0 ? PaymentMode::CashOnDelivery : PaymentMode::Prepaid,
            codAmount: $plan->isCod ? $cod : 0.0,
            itemsTotal: $itemsTotal,
            shippingAllocation: $total === null ? 0.0 : round($total - $itemsTotal, $decimals),
            totalAmount: $total ?? $itemsTotal,
            currency: $stamp,
            decimals: $decimals,
        );
    }

    /** What is true now for a shipment that stands: by its lines, or by its carrier's own record of the units in it ({@see CarriesOwnGoods}). */
    public function ofShipment(Order $order, ProviderIdentity $provider, ProviderFulfillment $shipment, ProviderConfig $account): MoneyAssessment
    {
        $ownGoods = config('fulfillment.providers.' . $provider->code() . '.money_of_own_goods');

        return is_string($ownGoods)
            ? app($ownGoods)->moneyOf(order: $order, shipment: $shipment, account: $account)
            : $this->assess($order, $provider, $shipment->loadMissing('items')->items, $this->allItems($order->id), $account);
    }

    /**
     * Would somebody read these figures in another currency than the one they are in? The label is what this platform reconciles against, and
     * the account's own currency is what its courier collects and settles in: the figure is cash a person hands over at a door, so a shipment
     * that either of them would misread stays here until the account can settle it.
     *
     * An account that lists no currency settles in the configured one, so with the default rule in force this never fires for it.
     */
    private function wouldBeMisread(string $stamp, string $figures, ProviderConfig $account): bool
    {
        return $stamp !== $figures || !in_array($stamp, WhatACourierIsPaidIn::settledBy($account), true);
    }

    /**
     * A line is frozen in the money its market sold in at that moment ({@see OrderItemOwnershipSnapshotter}). Where the rule was changed after
     * the order was placed, its lines and its total are counted in two currencies, and no share of either can be worked out.
     *
     * @param Collection<int, ProviderFulfillmentItem> $lines
     */
    private function hasALineInOtherMoney(Collection $lines, string $code): bool
    {
        return $lines->contains(static fn (ProviderFulfillmentItem $line): bool => ($line->snapshot['currency'] ?? CurrencyCode::provider()) !== $code);
    }

    /**
     * A line captured while its amount could not be converted was frozen with a total of 0 (its snapshot says so). Fixing the rate later
     * does not give it its value back, so a shipment holding such a line stays held rather than go out priced at nothing.
     *
     * @param Collection<int, ProviderFulfillmentItem> $items
     */
    private function hasUnconvertedLine(Collection $items): bool
    {
        return $items->contains(static fn (ProviderFulfillmentItem $item): bool => ($item->snapshot['currency_converted'] ?? true) === false);
    }

    /** @return Collection<int, ProviderFulfillmentItem> every non-cancelled provider line of the order */
    public function allItems(int $orderId): Collection
    {
        return ProviderFulfillmentItem::where('order_id', $orderId)
            ->where('status', '!=', ProviderFulfillmentItem::STATUS_CANCELLED)
            ->get();
    }
}
