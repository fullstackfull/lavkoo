<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderFulfillmentItem;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Decision\Contracts\TellsWhereItsGoodsLie;
use App\Services\Fulfillment\Exceptions\UnknownFulfillmentSourceException;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Fulfillment\Support\WhatAMarketsOwnGoodsAreFulfilledBy;
use App\Services\Fulfillment\Support\WhatAnUnknownSourceDoes;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Freezes who fulfils an order line, at the moment the order is placed.
 *
 * Called from inside the checkout transaction, once per line, right after the line is written. A
 * product with no provider (the default, and every existing product) costs nothing and writes nothing:
 * the absence of a snapshot IS the in-house default. A provider-owned product MUST get a snapshot — so
 * this method does not swallow errors: if it cannot record ownership the order transaction rolls back,
 * rather than letting an M5AZN or Torod Point item silently fall through to in-house handling.
 *
 * The snapshot is what routing reads. Reassigning the product afterwards cannot move an order that is
 * already placed.
 *
 * **Which codes count as a provider is {@see ProviderRegistry}'s answer, not the enum's.** This asked `ProviderCode::tryFrom()` until
 * H1-11's configuration gate reached it, so a product assigned to a carrier declared in `config/fulfillment.php` without an enum case --
 * which is every carrier added for a second country -- got NO snapshot and fell through to in-house packing, silently, inside the
 * checkout transaction. The registry answers for the two shipped carriers and the declared ones alike.
 *
 * A code the registry cannot resolve either is a different thing and has its own rule: {@see WhatAnUnknownSourceDoes}.
 *
 * The snapshot also records WHERE it was placed: the market of the product and the id of the carrier account that market's shipments run
 * against (C-04). Both are nullable and both are written only from the day the migration runs; a row that carries neither is an order
 * placed before markets existed, and the rule for reading one is {@see OwnershipHistory}. The codes frozen beside that account are read from
 * ITS list, because two accounts of one carrier number their items from the same beginning, and the total is stated in the money that market
 * sells in ({@see ProviderCurrency::forMarket()}): the order itself says which money that is only after its lines are written.
 */
class OrderItemOwnershipSnapshotter
{
    public function __construct(
        private readonly ProviderCurrency $currency,
        private readonly ProviderRegistry $registry,
        private readonly ProviderConnectionManager $connections,
    ) {
    }

    /** @param array<string, mixed> $product the product as stored in `order_details.product_details` */
    public function capture(
        int $orderId,
        int $orderDetailId,
        array $product,
        ?string $variant,
        int $quantity,
        float $unitPrice,
        float $netAmount,
        float $lineTax,
        string $taxModel,
    ): ?ProviderFulfillmentItem {
        $stored = trim((string) ($product['fulfillment_provider'] ?? ''));

        if ($stored === '') {
            $stored = (string) $this->sourceOfTheMarketsOwnGoods($product);
        }

        if ($stored === '') {
            // C-04: a line nobody else fulfils is the PLATFORM's own, and saying so explicitly is different from saying nothing. While
            // `fulfillment.record_in_house_source` is off -- which is how it ships -- the absence of a row stays the in-house default and this
            // writes nothing, exactly as before. With it on, the line is frozen with the source `in_house`, so a reader of the fulfillment
            // records can tell "we packed it" from "nothing was recorded", which an absence cannot.
            return $this->recordsItsOwnGoodsExplicitly()
                ? $this->captureInHouse(
                    orderId: $orderId,
                    orderDetailId: $orderDetailId,
                    product: $product,
                    variant: $variant,
                    quantity: $quantity,
                    unitPrice: $unitPrice,
                    netAmount: $netAmount,
                    lineTax: $lineTax,
                    taxModel: $taxModel,
                )
                : null;
        }

        $provider = $this->registry->identity($stored);

        if ($provider === null && !$this->refuseOrHold($stored, (int) $product['id'])) {
            return null;
        }

        $market = $this->marketOf($product);
        $account = $provider === null ? null : $this->accountOf($provider, $market, (int) $product['id']);
        $variantKey = (string) ($variant ?? '');
        $mapping = $provider === null ? null : $this->mappingFor($provider, $account, (int) $product['id'], $variantKey);
        $variation = $this->variationEntry($product, $variantKey);
        $lineTotalStored = $netAmount + ($taxModel === 'exclude' ? $lineTax : 0.0);
        $currency = $this->currency->forMarket($market);
        $lineTotal = $currency->fromStored($lineTotalStored);

        return ProviderFulfillmentItem::create($this->whereItWasPlaced($market, $account) + [
            'order_id' => $orderId,
            'order_detail_id' => $orderDetailId,
            'product_id' => (int) $product['id'],
            'variant_key' => $variantKey,
            'provider' => $provider?->code() ?? $stored,
            'mapping_id' => $mapping?->id,
            'external_product_id' => $mapping?->external_id,
            'external_sku' => $mapping?->external_sku,
            'external_barcode' => $mapping?->external_barcode,
            'sku' => $variation['sku'] ?? ($product['code'] ?? null),
            'name' => (string) ($product['name'] ?? ''),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_discount' => max(0.0, $unitPrice * $quantity - $netAmount),
            'line_tax' => $lineTax,
            'line_total' => $lineTotal ?? 0,
            'unit_cost' => $mapping?->supplier_cost,
            'weight_kg' => isset($product['weight']) && is_numeric($product['weight']) ? (float) $product['weight'] : null,
            'status' => ProviderFulfillmentItem::STATUS_UNROUTED,
            'snapshot' => [
                'captured_at' => now()->toIso8601String(),
                'product' => [
                    'id' => (int) $product['id'],
                    'code' => $product['code'] ?? null,
                    'barcode' => $product['barcode'] ?? null,
                    'purchase_price' => $product['purchase_price'] ?? null,
                    'unit_price' => $product['unit_price'] ?? null,
                ],
                'variation' => $variation,
                'mapping' => $mapping === null ? null : [
                    'id' => $mapping->id,
                    'status' => $mapping->status->value,
                    'external_id' => $mapping->external_id,
                    'external_variant_id' => $mapping->external_variant_id,
                    'supplier_cost' => $mapping->supplier_cost,
                    'supplier_cost_currency' => $mapping->supplier_cost_currency,
                ],
                'currency' => $currency->code(),
                'currency_converted' => $lineTotal !== null,
            ],
        ]);
    }

    /** Whether a line the platform packs itself is written down as `in_house` rather than left as an absence (C-04). Off as it ships. */
    private function recordsItsOwnGoodsExplicitly(): bool
    {
        return (bool) config('fulfillment.record_in_house_source', false);
    }

    /**
     * Freezes a line the platform fulfils itself, with the source named.
     *
     * It carries the same figures, the same variation and the same market as a provider line, and deliberately no mapping, no external
     * id and no supplier cost: there is no supplier. `status` is the same `unrouted` a provider line starts in, because routing is what
     * decides where it is packed, and the source says who packs it rather than where.
     *
     * @param array<string, mixed> $product
     */
    private function captureInHouse(
        int $orderId,
        int $orderDetailId,
        array $product,
        ?string $variant,
        int $quantity,
        float $unitPrice,
        float $netAmount,
        float $lineTax,
        string $taxModel,
    ): ?ProviderFulfillmentItem {
        $variantKey = (string) ($variant ?? '');
        $variation = $this->variationEntry($product, $variantKey);
        $lineTotalStored = $netAmount + ($taxModel === 'exclude' ? $lineTax : 0.0);
        $market = $this->marketOf($product);
        $currency = $this->currency->forMarket($market);
        $lineTotal = $currency->fromStored($lineTotalStored);

        return ProviderFulfillmentItem::create($this->whereItWasPlaced($market, null) + [
            'order_id' => $orderId,
            'order_detail_id' => $orderDetailId,
            'product_id' => (int) $product['id'],
            'variant_key' => $variantKey,
            'provider' => ProviderFulfillmentItem::SOURCE_IN_HOUSE,
            'mapping_id' => null,
            'external_product_id' => null,
            'external_sku' => null,
            'external_barcode' => null,
            'sku' => $variation['sku'] ?? ($product['code'] ?? null),
            'name' => (string) ($product['name'] ?? ''),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'line_discount' => max(0.0, $unitPrice * $quantity - $netAmount),
            'line_tax' => $lineTax,
            'line_total' => $lineTotal ?? 0,
            'unit_cost' => null,
            'weight_kg' => isset($product['weight']) && is_numeric($product['weight']) ? (float) $product['weight'] : null,
            'status' => ProviderFulfillmentItem::STATUS_UNROUTED,
            'snapshot' => [
                'captured_at' => now()->toIso8601String(),
                'source' => ProviderFulfillmentItem::SOURCE_IN_HOUSE,
                'product' => [
                    'id' => (int) $product['id'],
                    'code' => $product['code'] ?? null,
                    'barcode' => $product['barcode'] ?? null,
                    'purchase_price' => $product['purchase_price'] ?? null,
                    'unit_price' => $product['unit_price'] ?? null,
                ],
                'variation' => $variation,
                'mapping' => null,
                'currency' => $currency->code(),
                'currency_converted' => $lineTotal !== null,
            ],
        ]);
    }

    /**
     * Whether a source the registry cannot resolve is snapshotted all the same, by the owner's rule (C-03).
     *
     * `false` is today's platform: no snapshot, the line is packed in-house. `true` freezes the line with the code it actually names,
     * which nothing can route, so a person sees it before anything ships. REFUSE never returns: it throws, and the checkout
     * transaction around this call rolls the order back.
     */
    private function refuseOrHold(string $stored, int $productId): bool
    {
        if (WhatAnUnknownSourceDoes::refuses()) {
            throw new UnknownFulfillmentSourceException(storedSource: $stored, productId: $productId);
        }

        return WhatAnUnknownSourceDoes::holds();
    }

    /**
     * The source a market's OWN goods are fulfilled by, for a line whose product names none (C-03).
     *
     * `anyMarketNamesOne()` is asked FIRST, and that order is the point: while no market names a source -- which is every platform as
     * it ships -- an in-house line makes not one query it did not make before, which is the promise {@see marketOf()} documents.
     *
     * @param array<string, mixed> $product
     */
    private function sourceOfTheMarketsOwnGoods(array $product): ?string
    {
        if (!WhatAMarketsOwnGoodsAreFulfilledBy::anyMarketNamesOne()) {
            return null;
        }

        return WhatAMarketsOwnGoodsAreFulfilledBy::forMarket($this->marketOf($product));
    }

    /**
     * The market this line was sold in: what the order line's own copy of the product says, and only where that says nothing, the
     * product row.
     *
     * The copy is preferred because it is the product as it was that day, which is what every other value in this snapshot is; the row
     * is read only for a copy written before the column existed, and only for a provider line, so an in-house checkout makes no query
     * it did not make before.
     *
     * @param array<string, mixed> $product
     */
    private function marketOf(array $product): ?string
    {
        $named = trim((string) ($product[StorefrontCatalog::COLUMN] ?? ''));

        if ($named !== '') {
            return $named;
        }

        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            return null;
        }

        $stored = DB::table('products')->where('id', (int) $product['id'])->value(StorefrontCatalog::COLUMN);

        return is_string($stored) && trim($stored) !== '' ? trim($stored) : null;
    }

    /**
     * The market and the carrier account the line was placed under, as far as the table can hold them.
     *
     * Dormant until `2027_01_02_100000` runs: without the columns this adds nothing and the snapshot is exactly the row it was before.
     *
     * @return array<string, mixed>
     */
    private function whereItWasPlaced(?string $market, ?ProviderConfig $account): array
    {
        $row = [];

        if (Schema::hasColumn('provider_fulfillment_items', OwnershipHistory::MARKET)) {
            $row[OwnershipHistory::MARKET] = $market;
        }

        if ($account !== null) {
            $row[OwnershipHistory::ACCOUNT] = $account->accountId;
        }

        return $row;
    }

    /**
     * The account this market's shipments run against, or null where the table has no column to name one: such a line will be read as the
     * platform-wide account's, so that account's list is also the one its codes come from. A company that keeps goods in several accounts says itself in which
     * of them this product lies.
     */
    private function accountOf(ProviderIdentity $provider, ?string $market, int $productId): ?ProviderConfig
    {
        if (!Schema::hasColumn('provider_fulfillment_items', OwnershipHistory::ACCOUNT)) {
            return null;
        }
        $connector = $this->registry->connector($provider->code());
        $number = $connector instanceof TellsWhereItsGoodsLie ? ($connector->accountsOfProducts([$productId])[$productId] ?? null) : null;

        return $number === null
            ? $this->connections->config($provider, $market)
            : $this->connections->forAccount(ProviderAccount::recorded(provider: $provider, id: $number, country: ProviderConnectionManager::PLATFORM_WIDE))->config($provider);
    }

    /** The variant's own mapping first, then the whole-product mapping, never another provider's and never from another account's list. */
    private function mappingFor(ProviderIdentity $provider, ?ProviderConfig $account, int $productId, string $variantKey): ?ProviderProductMapping
    {
        $candidates = RowsOfAnAccount::narrow(ProviderProductMapping::query(), $account?->country ?? RowsOfAnAccount::PLATFORM_WIDE)
            ->where('provider', $provider->code())
            ->where('product_id', $productId)
            ->whereIn('variant_key', array_unique([$variantKey, '']))
            ->get();

        return $candidates->firstWhere('variant_key', $variantKey) ?? $candidates->firstWhere('variant_key', '');
    }

    /**
     * @param array<string, mixed> $product
     * @return array<string, mixed>|null
     */
    private function variationEntry(array $product, string $variantKey): ?array
    {
        if ($variantKey === '') {
            return null;
        }

        $variations = $product['variation'] ?? [];
        if (is_string($variations)) {
            $variations = json_decode($variations, true) ?: [];
        }

        foreach ($variations as $entry) {
            if (is_array($entry) && ($entry['type'] ?? null) === $variantKey) {
                return $entry;
            }
        }

        return null;
    }
}
