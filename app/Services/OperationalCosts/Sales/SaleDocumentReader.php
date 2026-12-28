<?php

namespace App\Services\OperationalCosts\Sales;

use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Enums\SalesChannels\FulfillmentMode;
use App\Models\ExternalOrderLine;
use App\Models\ExternalOrderMapping;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\OperationalCosts\Support\Money;
use App\Services\OperationalCosts\Support\StockLocationResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reads a sale in the one shape the cost and profit modules use (SaleDocument), from either place a sale lives:
 *
 *  - the application's own orders (`orders` / `order_details`): the platform's own sales (`seller_is = admin`) that did NOT come from a
 *    sales channel. A marketplace seller's sale is the seller's revenue, not ours. An internal order created to fulfil a channel order is
 *    not read here at all: the channel order is the sale and the internal order is only its fulfilment vehicle, so it is counted once;
 *  - the channel orders (`external_order_mappings` / `external_order_lines`), in the currency the channel charged.
 *
 * Amounts of storefront orders are stored in the platform's own unit and are converted to the reporting currency here; when that cannot
 * be done the document says so and its revenue is not trusted.
 */
class SaleDocumentReader
{
    /** How many orders have what stands under them read together. */
    private const TOGETHER = 200;

    private int $readTogether = 1;

    public function __construct(
        private ProviderCurrency $storeCurrency,
        private readonly StockLocationResolver $stockLocations,
    ) {
    }

    /**
     * A reader for one report over many sales: it reads what stands under the shop's orders and under those of the channels two hundred at a time and each
     * exchange rate once. This one goes on reading every order at the moment it is asked for, which whoever writes costs from it relies on.
     */
    public function forAReport(): static
    {
        $reader = clone $this;
        $reader->readTogether = self::TOGETHER;
        $reader->storeCurrency = $this->storeCurrency->forOneReading();

        return $reader;
    }

    public function forOrder(int $orderId): ?SaleDocument
    {
        if (!Schema::hasTable('orders') || !Schema::hasTable('order_details')) {
            return null;
        }
        $row = $this->storeOrderQuery()->where('orders.id', $orderId)->select('orders.*')->first();

        return $row === null ? null : $this->fromStoreOrderRow(order: $row, under: $this->whatStandsUnder(collect([$row])));
    }

    public function forChannelOrder(int $mappingId): ?SaleDocument
    {
        $mapping = ExternalOrderMapping::with('lines')->find($mappingId);

        return $mapping === null ? null : $this->fromChannelOrder(mapping: $mapping, vendorProducts: $this->vendorProductsOnTheInternalOrders(collect([$mapping])));
    }

    /**
     * @return \Generator<int, SaleDocument>
     */
    public function storeOrders(CarbonImmutable $from, CarbonImmutable $to, ?string $status = null): \Generator
    {
        if (!Schema::hasTable('orders') || !Schema::hasTable('order_details')) {
            return;
        }

        $query = $this->storeOrderQuery()->whereBetween('orders.created_at', [$from->startOfDay(), $to->endOfDay()])->select('orders.*')->orderBy('orders.id');
        foreach ($this->documentsOf($query) as $document) {
            if ($status === null || $document->state === $status) {
                yield $document;
            }
        }
    }

    /**
     * @return \Generator<int, SaleDocument>
     */
    public function channelOrders(CarbonImmutable $from, CarbonImmutable $to, ?string $channel = null, ?int $accountId = null, ?string $status = null): \Generator
    {
        $query = ExternalOrderMapping::query()->with('lines')
            ->whereBetween('purchased_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($channel !== null, static fn ($q) => $q->where('sales_channel', $channel))
            ->when($accountId !== null, static fn ($q) => $q->where('account_id', $accountId))
            ->orderBy('id');

        foreach ($this->channelDocumentsOf($query) as $document) {
            if ($status === null || $document->state === $status) {
                yield $document;
            }
        }
    }

    /**
     * Storefront orders placed OR changed since then: a sale is delivered or cancelled days after it was placed, and that is when its cost of goods is recognised or given back.
     *
     * @return \Generator<int, SaleDocument>
     */
    public function storeOrdersChangedSince(CarbonImmutable $since): \Generator
    {
        if (!Schema::hasTable('orders') || !Schema::hasTable('order_details')) {
            return;
        }

        $query = $this->storeOrderQuery()
            ->where(static fn ($changed) => $changed->where('orders.created_at', '>=', $since)->orWhere('orders.updated_at', '>=', $since))
            ->select('orders.*')->orderBy('orders.id');

        yield from $this->documentsOf($query);
    }

    /**
     * Channel orders bought OR changed since then (a status change, a shipment, a cancellation, a return all touch the row).
     *
     * @return \Generator<int, SaleDocument>
     */
    public function channelOrdersChangedSince(CarbonImmutable $since): \Generator
    {
        $query = ExternalOrderMapping::query()->with('lines')
            ->where(static fn ($changed) => $changed->where('purchased_at', '>=', $since)->orWhere('updated_at', '>=', $since))
            ->orderBy('id');

        yield from $this->channelDocumentsOf($query);
    }

    private function storeOrderQuery(): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('orders')->where('orders.seller_is', 'admin');
        if (Schema::hasTable('external_order_mappings')) {
            $query->whereNotIn('orders.id', DB::table('external_order_mappings')->whereNotNull('order_id')->select('order_id'));
        }

        return $query;
    }

    /** @return \Generator<int, SaleDocument> */
    private function documentsOf(\Illuminate\Database\Query\Builder $orders): \Generator
    {
        foreach ($orders->lazyById(self::TOGETHER, 'orders.id', 'id')->chunk($this->readTogether) as $rows) {
            $under = $this->whatStandsUnder($rows->collect());
            foreach ($rows as $row) {
                yield $this->fromStoreOrderRow(order: $row, under: $under);
            }
        }
    }

    /** @return \Generator<int, SaleDocument> */
    private function channelDocumentsOf(\Illuminate\Database\Eloquent\Builder $mappings): \Generator
    {
        foreach ($mappings->lazyById(self::TOGETHER)->chunk($this->readTogether) as $together) {
            $vendorProducts = $this->vendorProductsOnTheInternalOrders($together->collect());
            $this->stockLocations->readTheMarketsOf(productIds: $together->flatMap(static fn (ExternalOrderMapping $mapping): Collection => $mapping->lines)
                ->filter(static fn (ExternalOrderLine $line): bool => $line->inventory_location_id === null && $line->provider === null && $line->product_id !== null)
                ->map(static fn (ExternalOrderLine $line): int => (int) $line->product_id)->unique()->values()->all());
            foreach ($together as $mapping) {
                yield $this->fromChannelOrder(mapping: $mapping, vendorProducts: $vendorProducts);
            }
        }
    }

    /**
     * The lines and the shipments of some orders of the shop, by order, and the refunds of their lines, by line.
     *
     * @param Collection<int, object> $orders
     * @return array{details: Collection<int, Collection<int, object>>, providerItems: Collection<int, Collection<int, object>>, refunds: array<int, float>}
     */
    private function whatStandsUnder(Collection $orders): array
    {
        $orderIds = $orders->pluck('id');
        $details = DB::table('order_details')->whereIn('order_id', $orderIds)->orderBy('id')->get();
        $providerItems = Schema::hasTable('provider_fulfillment_items')
            ? DB::table('provider_fulfillment_items')->whereIn('order_id', $orderIds)->orderBy('id')->get()
            : collect();
        $shippedByAProvider = $providerItems->pluck('provider', 'order_detail_id')->filter();
        $this->stockLocations->readTheMarketsOf(productIds: $details->reject(static fn (object $detail): bool => $shippedByAProvider->has($detail->id))
            ->pluck('product_id')->filter()->map(static fn (mixed $productId): int => (int) $productId)->unique()->values()->all());

        return [
            'details' => $details->groupBy('order_id'),
            'providerItems' => $providerItems->groupBy('order_id'),
            'refunds' => $this->refundsByDetail($details),
        ];
    }

    /** @param array{details: Collection<int, Collection<int, object>>, providerItems: Collection<int, Collection<int, object>>, refunds: array<int, float>} $under */
    private function fromStoreOrderRow(object $order, array $under): SaleDocument
    {
        $notes = [];
        $details = $under['details']->get($order->id, collect());
        $providerItems = $under['providerItems']->get($order->id, collect())->keyBy('order_detail_id');
        $refunds = $under['refunds'];

        $convert = function (mixed $stored) use (&$notes): Money {
            $converted = $this->storeCurrency->fromStored($stored ?? 0);
            if ($converted === null) {
                $notes['amount_not_convertible'] = 'amount_not_convertible';

                return Money::zero();
            }

            return Money::of($converted);
        };

        $lines = [];
        $lineTotals = Money::zero();
        $tax = Money::zero();
        $providers = [];
        foreach ($details as $detail) {
            $included = ($detail->tax_model ?? $order->tax_model ?? 'exclude') === 'include';
            $gross = $convert((float) $detail->price * (int) $detail->qty);
            $discount = $convert($detail->discount ?? 0);
            $lineTax = $convert($detail->tax ?? 0);
            $revenue = $gross->minus($discount)->minus($included ? $lineTax : Money::zero());
            $lineTotals = $lineTotals->plus($gross)->minus($discount);
            $tax = $tax->plus($lineTax);

            $providerItem = $providerItems->get($detail->id);
            $provider = $providerItem->provider ?? null;
            $providers[$provider ?? 'in_house'] = true;
            $basis = match ($provider) {
                'm5azn' => SaleLine::BASIS_SUPPLIER,
                default => SaleLine::BASIS_OWNED_STOCK,
            };
            $lines[] = new SaleLine(
                targetType: 'order_line',
                targetId: (int) $detail->id,
                productId: $detail->product_id === null ? null : (int) $detail->product_id,
                variantKey: (string) ($detail->variant ?? ''),
                sku: null,
                quantity: (int) $detail->qty,
                revenue: $revenue,
                refunded: isset($refunds[$detail->id]) ? $this->withoutTax($convert($refunds[$detail->id]), $revenue, $lineTax) : Money::zero(),
                inventoryLocationId: $this->stockLocations->forProvider(provider: $provider, productId: $detail->product_id === null ? null : (int) $detail->product_id),
                costBasis: $basis,
                provider: $provider,
                weightKg: isset($providerItem->weight_kg) ? Money::of($providerItem->weight_kg) : null,
            );
        }

        $shipping = $convert($order->shipping_cost ?? 0);
        $orderDiscounts = $convert($order->discount_amount ?? 0)->plus($convert($order->extra_discount ?? 0))->plus($convert($order->refer_and_earn_discount ?? 0));
        $expectedTotal = $lineTotals->plus(($order->tax_model ?? 'exclude') === 'include' ? Money::zero() : $tax)->plus($shipping)->minus($orderDiscounts);
        $reportedTotal = $convert($order->order_amount ?? 0);
        // The platform's own total should equal what its lines, tax, shipping and discounts add up to. When it does not (an edited order, a
        // fee added by hand) the revenue built from the parts is still shown, but marked unverified.
        if ($lines !== [] && $expectedTotal->minus($reportedTotal)->abs()->compareTo('0.05') > 0) {
            $notes['total_does_not_add_up'] = 'total_does_not_add_up';
        }

        return new SaleDocument(
            subjectType: SaleDocument::SUBJECT_ORDER,
            subjectId: (int) $order->id,
            salesChannel: 'storefront',
            accountId: null,
            sellerId: 0,
            currency: $this->storeCurrency->code(),
            occurredAt: CarbonImmutable::parse($order->created_at ?? now()),
            state: $this->storeState((string) $order->order_status),
            fulfillmentMode: $this->storeFulfillmentMode(array_keys($providers)),
            provider: count($providers) === 1 && !isset($providers['in_house']) ? array_key_first($providers) : null,
            orderId: (int) $order->id,
            mappingId: null,
            shippingCharged: $shipping,
            orderDiscounts: $orderDiscounts,
            lines: $lines,
            revenueNotes: array_values($notes),
            reference: (string) $order->id,
            paymentMethod: $order->payment_method ?? null,
            orderTotal: $reportedTotal,
        );
    }

    /**
     * The platform records a refund with the tax of the line in it, while the revenue it is taken from is shown without tax. A refund takes back the same share of the
     * revenue as it takes of the tax-inclusive line, and never more than the line's revenue: a fully refunded 100.00 line (tax 15.00) loses 100.00 of revenue, not 115.00.
     */
    private function withoutTax(Money $refund, Money $revenue, Money $lineTax): Money
    {
        if ($refund->isZero() || !$revenue->isPositive()) {
            return Money::zero();
        }

        return $refund->times($revenue)->dividedBy($revenue->plus($lineTax))->min($revenue);
    }

    /** @param array<int, array<int, true>> $vendorProducts by internal order */
    private function fromChannelOrder(ExternalOrderMapping $mapping, array $vendorProducts): SaleDocument
    {
        $status = $mapping->orderStatus();
        $includesTax = (bool) $mapping->prices_include_tax;
        $notes = [];
        $mode = $mapping->fulfillmentMode();
        if ($mapping->currency === null || $mapping->items_total === null) {
            $notes[] = 'channel_amounts_missing';
        }
        // Prices that include VAT but come with no VAT figure leave the VAT in the revenue; there is no rate here to take it out, so the revenue is said to be unverified.
        if ($includesTax && $mapping->lines->isNotEmpty() && Money::of($mapping->items_total ?? 0)->isPositive() && Money::sum($mapping->lines->map(static fn (ExternalOrderLine $line): Money => Money::of($line->tax_total ?? 0)))->isZero()) {
            $notes[] = 'tax_not_separated';
        }

        $vendorProducts = $vendorProducts[$mapping->order_id ?? 0] ?? [];
        $lines = $mapping->lines->map(function (ExternalOrderLine $line) use ($includesTax, $mode, $mapping, $vendorProducts): SaleLine {
            $active = $line->activeQuantity();
            $ordered = max(1, $line->quantity);
            // The channel gives line amounts for the quantity ordered; cancelled units are not revenue.
            $gross = Money::of($line->line_total ?? 0)->times($active)->dividedBy($ordered);
            $discount = Money::of($line->discount_total ?? 0)->times($active)->dividedBy($ordered);
            $tax = Money::of($line->tax_total ?? 0)->times($active)->dividedBy($ordered);
            $revenue = $gross->minus($discount)->minus($includesTax ? $tax : Money::zero());
            $returned = min($line->quantity_returned, $active);
            $unitRevenue = $active > 0 ? $revenue->dividedBy($active) : Money::zero();
            // What the channel refunded in money (an Amazon refund, set per refund by ChannelRefundApplier) is the figure when there is one, and never more than the line earned (the goods
            // and the shipping it was charged); a line that only has returned units (a Trendyol claim) is valued at its units' share of the revenue.
            $refunded = $line->refunded_total === null
                ? $unitRevenue->times($returned)
                : Money::of($line->refunded_total)->min($revenue->plus(Money::of($line->shipping_total ?? 0)->times($active)->dividedBy($ordered)))->max(Money::zero());

            $location = $line->inventory_location_id
                ?? ($mode === FulfillmentMode::Fba ? $this->stockLocations->forAmazonFba($mapping->account_id) : $this->stockLocations->forProvider(provider: $line->provider, productId: $line->product_id));

            return new SaleLine(
                targetType: 'channel_order_line',
                targetId: (int) $line->id,
                productId: $line->product_id,
                variantKey: (string) $line->variant_key,
                sku: $line->sku,
                quantity: $active,
                revenue: $revenue,
                refunded: $refunded,
                inventoryLocationId: $location === null ? null : (int) $location,
                costBasis: match (true) {
                    $line->provider === 'm5azn' => SaleLine::BASIS_SUPPLIER,
                    isset($vendorProducts[$line->product_id]) => SaleLine::BASIS_VENDOR_STOCK,
                    default => SaleLine::BASIS_OWNED_STOCK,
                },
                provider: $line->provider,
                weightKg: $line->weight_kg === null ? null : Money::of($line->weight_kg),
                quantityReturned: $returned,
            );
        })->all();

        return new SaleDocument(
            subjectType: SaleDocument::SUBJECT_CHANNEL_ORDER,
            subjectId: (int) $mapping->id,
            salesChannel: (string) $mapping->sales_channel,
            accountId: (int) $mapping->account_id,
            sellerId: (int) $mapping->seller_id,
            currency: (string) ($mapping->currency ?? ''),
            occurredAt: CarbonImmutable::parse($mapping->purchased_at ?? $mapping->created_at ?? now()),
            state: $this->channelState($status),
            fulfillmentMode: $mapping->fulfillment_mode,
            provider: $mapping->provider,
            orderId: $mapping->order_id,
            mappingId: (int) $mapping->id,
            shippingCharged: Money::of($mapping->shipping_total ?? 0),
            orderDiscounts: Money::zero(),
            lines: $lines,
            revenueNotes: $notes,
            reference: $mapping->external_order_id . ($mapping->external_package_id !== '' ? '/' . $mapping->external_package_id : ''),
            orderTotal: $mapping->order_total === null ? null : Money::of($mapping->order_total),
        );
    }

    /**
     * The products of some channel orders whose goods are a vendor's, not the platform's. Only an order that was made into an internal order is asked: the internal order says whose
     * each line is (the line's own `seller_is`, else the product's owner), and only the platform's own lines are costed from the platform's stock. Where the platform credits a vendor
     * for a line, the cost of its goods is not ours to know.
     *
     * @param Collection<int, ExternalOrderMapping> $mappings
     * @return array<int, array<int, true>> by internal order
     */
    private function vendorProductsOnTheInternalOrders(Collection $mappings): array
    {
        $orderIds = $mappings->pluck('order_id')->filter()->unique()->values();
        if ($orderIds->isEmpty() || !Schema::hasTable('order_details')) {
            return [];
        }
        $details = DB::table('order_details')->whereIn('order_id', $orderIds)
            ->get(['order_id', 'product_id', ...(Schema::hasColumn('order_details', 'seller_is') ? ['seller_is'] : [])]);
        $productsOfAVendor = Schema::hasTable('products')
            ? DB::table('products')->whereIn('id', $details->pluck('product_id')->filter()->unique()->values())->where('added_by', '!=', 'admin')->pluck('id')->flip()
            : collect();

        $products = [];
        foreach ($details as $detail) {
            $isOfAVendor = (isset($detail->seller_is) && $detail->seller_is !== 'admin') || $productsOfAVendor->has((int) $detail->product_id);
            if ($detail->product_id && $isOfAVendor) {
                $products[(int) $detail->order_id][(int) $detail->product_id] = true;
            }
        }

        return $products;
    }

    private function storeState(string $status): string
    {
        return match ($status) {
            'delivered' => SaleDocument::STATE_DELIVERED,
            'canceled', 'failed' => SaleDocument::STATE_CANCELLED,
            'returned', 'refunded' => SaleDocument::STATE_RETURNED,
            default => SaleDocument::STATE_OPEN,
        };
    }

    private function channelState(ChannelOrderStatus $status): string
    {
        return match ($status) {
            ChannelOrderStatus::Shipped => SaleDocument::STATE_SHIPPED,
            ChannelOrderStatus::Delivered => SaleDocument::STATE_DELIVERED,
            ChannelOrderStatus::Cancelled, ChannelOrderStatus::Failed => SaleDocument::STATE_CANCELLED,
            ChannelOrderStatus::Returned => SaleDocument::STATE_RETURNED,
            default => SaleDocument::STATE_OPEN,
        };
    }

    /** @param list<string> $providers */
    private function storeFulfillmentMode(array $providers): string
    {
        return match (true) {
            in_array('m5azn', $providers, true) => FulfillmentMode::Dropshipping->value,
            in_array('torod_point', $providers, true) => FulfillmentMode::ThirdParty->value,
            default => FulfillmentMode::MerchantManaged->value,
        };
    }

    /**
     * Refunded amounts per order line, in the platform's stored unit.
     *
     * @param Collection<int, object> $details
     * @return array<int, float>
     */
    private function refundsByDetail(Collection $details): array
    {
        if ($details->isEmpty() || !Schema::hasTable('refund_requests')) {
            return [];
        }

        return DB::table('refund_requests')
            ->whereIn('order_details_id', $details->pluck('id'))
            ->where('status', 'refunded')
            ->selectRaw('order_details_id, SUM(amount) as refunded')
            ->groupBy('order_details_id')
            ->pluck('refunded', 'order_details_id')
            ->map(static fn ($amount): float => (float) $amount)
            ->all();
    }
}
