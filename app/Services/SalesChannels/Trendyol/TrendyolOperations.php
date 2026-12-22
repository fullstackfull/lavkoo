<?php

namespace App\Services\SalesChannels\Trendyol;

use App\Enums\SalesChannels\ChannelWriteSide as Side;
use App\Enums\SalesChannels\IntegrationCapability as Capability;
use App\Services\SalesChannels\Support\ChannelOperations as Ops;

/**
 * Every call the Trendyol connector makes (Marketplace Integration API: Product V2, Order V2, claims, finance, webhooks).
 * Sources: developers.trendyol.com, v3.0 International (Gulf storefronts) and v1.0/v2.0 (Turkey); see docs/sales-channels/api-reference.md.
 */
final class TrendyolOperations
{
    /** @return array<string, array<string, mixed>> */
    public static function operations(): array
    {
        $lookup = [Capability::ConnectionTest, Capability::ReadOnlySync, Capability::ProductSync];
        $catalog = [Capability::ReadOnlySync, Capability::ProductSync, Capability::InventoryPublishing, Capability::PricePublishing];
        $orders = [Capability::ReadOnlySync, Capability::OrderImport, Capability::FulfillmentDispatch];
        $finance = [Capability::ReadOnlySync, Capability::FinancialReconciliation];

        return [
            // ---- lookups ----
            'trendyol.brands' => Ops::read(capabilities: $lookup),
            'trendyol.categories' => Ops::read(capabilities: $lookup),
            'trendyol.category_attributes' => Ops::read(capabilities: $lookup),
            'trendyol.category_attribute_values' => Ops::read(capabilities: $lookup),
            'trendyol.cargo_providers' => Ops::read(capabilities: $lookup),
            'trendyol.addresses' => Ops::read(capabilities: $lookup, people: true),

            // ---- products (V2) ----
            'trendyol.products_approved' => Ops::read(capabilities: $lookup),
            'trendyol.products_unapproved' => Ops::read(capabilities: $lookup),
            'trendyol.products_inventory_price' => Ops::read(capabilities: $lookup),
            'trendyol.product_by_barcode' => Ops::read(capabilities: $lookup),
            'trendyol.batch_result' => Ops::read(capabilities: $catalog),
            'trendyol.products_create' => Ops::write(['POST'], [Capability::ProductSync], [Ops::SCOPE_PRODUCT_WRITES], side: Side::ChangesWhatIsOffered),
            'trendyol.products_update' => Ops::write(['POST'], [Capability::ProductSync], [Ops::SCOPE_PRODUCT_WRITES], side: Side::ChangesWhatIsOffered),
            'trendyol.products_archive' => Ops::write(['PUT'], [Capability::ProductSync], [Ops::SCOPE_PRODUCT_WRITES], side: Side::ChangesWhatIsOffered, retrySafe: true),
            'trendyol.products_unlock' => Ops::write(['PUT'], [Capability::ProductSync], [Ops::SCOPE_PRODUCT_WRITES], side: Side::ChangesWhatIsOffered, retrySafe: true),
            // Sets absolute quantities and prices, so repeating it after a timeout is harmless (Trendyol itself refuses an identical body within 15 minutes).
            'trendyol.price_inventory_update' => Ops::write(['POST'], [Capability::InventoryPublishing, Capability::PricePublishing], ['inventory_publishing', 'price_publishing'], side: Side::ChangesWhatIsOffered, retrySafe: true),

            // ---- orders (V2) ----
            'trendyol.orders_list' => Ops::read(capabilities: $orders, people: true),
            'trendyol.orders_stream' => Ops::read(capabilities: $orders, people: true),
            // The package's shipping address, only for an order we are about to ship through a provider (see the buyer-data gate in ChannelOperations).
            'trendyol.order_recipient' => Ops::read(capabilities: [Capability::FulfillmentDispatch], buyerData: true),
            'trendyol.probe_orders' => Ops::read(capabilities: [Capability::ConnectionTest], people: true),
            'trendyol.orders_picking' => Ops::write(['PUT'], [Capability::FulfillmentDispatch], ['fulfillment_dispatch'], side: Side::FinishesAPlacedOrder),
            'trendyol.orders_tracking' => Ops::write(['PUT'], [Capability::FulfillmentDispatch], ['fulfillment_dispatch'], side: Side::FinishesAPlacedOrder),
            'trendyol.orders_invoice_link' => Ops::write(['POST'], [Capability::FulfillmentDispatch], ['fulfillment_dispatch'], side: Side::FinishesAPlacedOrder),
            'trendyol.orders_unsupplied' => Ops::write(['PUT'], [Capability::FulfillmentDispatch], ['fulfillment_dispatch'], side: Side::FinishesAPlacedOrder),

            // ---- splitting a package ----
            // Four endpoints, four bodies, one meaning: this package becomes several. Trendyol documents **no response body**
            // for any of them in the international set (200 "Package split successfully", no content schema), and **no
            // idempotency and nothing about what a repeated identical request does**. So not one of them is retry-safe: the
            // honest reading of silence is that a second call could cut the package again, and the new package ids are learned
            // by reading the order back, never from the answer. `ChannelPackageSplits` is what decides whether one may be sent.
            'trendyol.package_split' => Ops::write(['POST'], [Capability::FulfillmentDispatch], ['fulfillment_dispatch'], side: Side::FinishesAPlacedOrder),
            'trendyol.package_multi_split' => Ops::write(['POST'], [Capability::FulfillmentDispatch], ['fulfillment_dispatch'], side: Side::FinishesAPlacedOrder),
            'trendyol.package_quantity_split' => Ops::write(['POST'], [Capability::FulfillmentDispatch], ['fulfillment_dispatch'], side: Side::FinishesAPlacedOrder),
            'trendyol.package_split_packages' => Ops::write(['POST'], [Capability::FulfillmentDispatch], ['fulfillment_dispatch'], side: Side::FinishesAPlacedOrder),

            // ---- returns ----
            'trendyol.claims_list' => Ops::read(capabilities: $orders, people: true),
            // The reason codes a rejection must carry. `GET /order/claim-issue-reasons` -- note it has NO seller in its path,
            // which is why it is its own operation rather than a variant of the others.
            'trendyol.claim_issue_reasons' => Ops::read(capabilities: $orders),
            // Deciding a customer's return. Both are writes that move somebody's money, so both need the return-decisions
            // approval on top of the capability -- and NEITHER is retry-safe: Trendyol documents no idempotency for them, so
            // whether a request may be sent again is for `ChannelReturnDecisions` to answer from what it recorded, never for
            // the transport to assume.
            // They finish an order: the buyer has sent the goods back and is owed the money, or an answer, whatever became of the market since.
            'trendyol.claims_approve' => Ops::write(['PUT'], [Capability::OrderImport], [Ops::SCOPE_RETURN_DECISIONS], side: Side::FinishesAPlacedOrder, people: true),
            'trendyol.claims_reject' => Ops::write(['POST'], [Capability::OrderImport], [Ops::SCOPE_RETURN_DECISIONS], side: Side::FinishesAPlacedOrder, people: true),

            // ---- finance (current account statement) ----
            'trendyol.probe_finance' => Ops::read(capabilities: [Capability::ConnectionTest]),
            'trendyol.finance_settlements' => Ops::read(capabilities: $finance),
            'trendyol.finance_other' => Ops::read(capabilities: $finance),
            // NO `trendyol.finance_payment_orders`, and that is a correction rather than an omission. It was registered as
            // though Trendyol published a payment-orders endpoint. **It does not.** The Current Account Statement page is the
            // whole of Trendyol's accounting integration for the international marketplace, and it publishes exactly two
            // endpoints: `settlements` and `otherfinancials`. `PaymentOrder` is a `transactionType` OF `otherfinancials` --
            // "the progress payment made to the supplier by calculating from the due transactions" -- and it is already in
            // `sales_channels.trendyol.finance_other_types`, already fetched by `trendyol.finance_other`, and already mapped
            // to a payout by `TrendyolFinanceMapper`. `paymentOrderId` and `paymentDate` likewise come back on the
            // settlements rows and are already recorded.
            //
            // So the payout data is read. What was wrong was a registered name with no endpoint behind it, which is the
            // mirror image of the mistake this module guards against: an operation is not built because its name is on a
            // list, and an operation is not MISSING because its name is on a list either.

            // ---- webhooks ----
            'trendyol.webhooks_list' => Ops::read(capabilities: [Capability::ReadOnlySync, Capability::OrderImport]),
            // Where Trendyol sends an order and each change to it. A stopped market goes on receiving both, so it may go on arranging for them.
            'trendyol.webhooks_write' => Ops::write(['POST', 'PUT', 'DELETE'], [Capability::OrderImport], [Ops::SCOPE_WEBHOOK_MANAGEMENT], side: Side::FinishesAPlacedOrder),
        ];
    }
}
