<?php

namespace App\Services\Fulfillment\Providers\M5azn;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\StockSource;
use App\Models\Attribute;
use App\Models\Product;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderPriceChange;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\Data\ImportResult;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\InventorySyncService;
use App\Services\Fulfillment\ProductProviderAssignmentService;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\FieldMap;
use App\Services\Fulfillment\Support\HtmlSanitizer;
use App\Services\Fulfillment\Support\PricesOfAnAccount;
use App\Services\Fulfillment\Support\ProductsOfAnAccount;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Fulfillment\Support\RemoteImageFetcher;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Marketplace\PriceChangeRecorder;
use App\Services\Storefront\HomeCountry;
use App\Traits\FileManagerTrait;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Fulfillment\ProviderStorefrontCountry;
use App\Services\Storefront\StorefrontCatalog;

/**
 * Turns a staged M5AZN product into a store product — once, and then keeps it in step.
 *
 * Idempotent by construction: the link between a store product and M5AZN is a mapping row keyed on M5AZN's
 * own id. A product that is already mapped is UPDATED (stock and price only — never recreated); a staged
 * item never matches an existing store product by SKU, barcode or name, because a coincidence must not
 * decide ownership. A clash is reported for a human instead.
 *
 * One price source of truth, and no double markup:
 *   store_controlled  our `unit_price` is the selling price. It is set ONCE, from M5AZN's retail price if
 *                     the verified map has one; after that M5AZN's numbers only update the supplier cost.
 *   supplier_retail   our `unit_price` follows M5AZN's retail price, which already contains the margin
 *                     configured on the M5AZN platform. We add nothing on top.
 * Supplier cost is never written to `products.purchase_price` (the platform resets it to 0 on every edit);
 * it lives on the mapping, with a history row for every change.
 *
 * Imported products start UNPUBLISHED unless `publish_on_import` is on: price, category and images get a
 * human look before customers see them.
 *
 * An item is imported under the account whose list it was read from: that account's map says where its price is, that account's settings decide
 * whether it is imported at all, and the product it becomes is sold in a shop that account serves, priced in that shop's money.
 */
class M5aznProductImporter
{
    use FileManagerTrait;

    private const IMAGE_LIMIT = 6;

    public function __construct(
        private readonly ProviderConnectionManager $connections,
        private readonly FieldMapStore $fieldMaps,
        private readonly ProviderCurrency $currency,
        private readonly InventorySyncService $inventory,
        private readonly ProductProviderAssignmentService $assignments,
        private readonly RemoteImageFetcher $images,
        private readonly ProductCodeScope $codeScope,
        private readonly ProviderStorefrontCountry $providerCountry,
    ) {
    }

    public function import(int $catalogItemId, ?int $actorId = null, bool $force = false): ImportResult
    {
        $item = ProviderCatalogItem::where('provider', ProviderCode::M5azn->value)->findOrFail($catalogItemId);
        $account = RowsOfAnAccount::accountOf($item, ProviderAccount::ofCountry(provider: ProviderCode::M5azn, country: (string) ($item->getAttribute(RowsOfAnAccount::COLUMN) ?? RowsOfAnAccount::PLATFORM_WIDE)));
        $config = $this->connections->forAccount($account)->config(ProviderCode::M5azn);
        $stored = $this->fieldMaps->forAccount($account)->get(ProviderCode::M5azn, M5aznFieldMaps::CATALOG);

        if (!$stored->verified) {
            return ImportResult::blocked('field_map_unverified');
        }
        if (!$config->bool('import_enabled') || $config->get('default_category_id') === null) {
            return ImportResult::blocked('import_not_enabled');
        }

        $map = $stored->map();
        $payload = (array) $item->payload;
        $variants = $this->variants($payload, $map);

        $existing = RowsOfAnAccount::narrow(ProviderProductMapping::where('provider', ProviderCode::M5azn->value), $config->listKey())->where('external_id', $item->external_id)->get();
        $served = $this->soldInAShopOf($config, $existing);
        $result = match (true) {
            $existing->isEmpty() => $this->create($item, $payload, $variants, $map, $config, $actorId, $force),
            $served->isEmpty() => ImportResult::needsReview('provider_account_does_not_serve_this_product'),
            default => $this->update($item, $served, $variants, $map, $config),
        };

        $item->forceFill([
            'status' => $result->succeeded() ? ProviderCatalogItem::STATUS_IMPORTED : ProviderCatalogItem::STATUS_NEEDS_REVIEW,
            'product_id' => $result->productId ?? $item->product_id,
            'note' => $result->reason,
            'imported_at' => $result->succeeded() ? now() : $item->imported_at,
            'imported_hash' => $result->succeeded() ? $item->payload_hash : $item->imported_hash,
        ])->save();

        return $result;
    }

    /**
     * Bring the store up to date with what the seller has selected: products never imported before first, then
     * imported ones whose M5AZN data has CHANGED since they were last imported. Idempotent — running it twice
     * does the same work once — and fair: a long list of unchanged products can never crowd out a newly
     * selected one, because unchanged ones are not touched at all. `$refreshAll` re-applies the settings
     * (price policy, publishing, category…) to every imported product.
     *
     * @param ProviderAccount|null $account whose list is brought up to date; null for the platform-wide account's
     * @return array{imported: int, updated: int, needs_review: int, blocked: int}
     */
    public function importPending(int $limit = 500, ?int $actorId = null, bool $refreshAll = false, ?ProviderAccount $account = null): array
    {
        $stats = ['imported' => 0, 'updated' => 0, 'needs_review' => 0, 'blocked' => 0];
        $listed = static fn () => RowsOfAnAccount::narrow(ProviderCatalogItem::where('provider', ProviderCode::M5azn->value), $account?->listKey() ?? RowsOfAnAccount::PLATFORM_WIDE);

        $new = $listed()
            ->where('status', ProviderCatalogItem::STATUS_NEW)
            ->orderBy('id')->limit($limit)->pluck('id');

        $changed = $new->count() >= $limit ? collect() : $listed()
            ->where('status', ProviderCatalogItem::STATUS_IMPORTED)
            ->unless($refreshAll, static fn ($query) => $query->where(static fn ($inner) => $inner->whereNull('imported_hash')->orWhereColumn('imported_hash', '!=', 'payload_hash')))
            ->orderBy('id')->limit($limit - $new->count())->pluck('id');

        foreach ($new->merge($changed) as $id) {
            $stats[$this->import((int) $id, $actorId)->outcome]++;
        }

        return $stats;
    }

    /**
     * The mappings of an item whose product is sold in a shop this account serves. A product matched in the platform-wide list before its country
     * had an account of its own is in that list still, and what this account charges is neither its cost nor its price any more.
     *
     * @param Collection<int, ProviderProductMapping> $mappings
     * @return Collection<int, ProviderProductMapping>
     */
    private function soldInAShopOf(ProviderConfig $config, Collection $mappings): Collection
    {
        if ($config->servesEveryShop() || $mappings->isEmpty()) {
            return $mappings;
        }

        return $mappings->whereIn('product_id', ProductsOfAnAccount::narrow(DB::table('products')->whereIn('products.id', $mappings->pluck('product_id')), $config)->pluck('id'));
    }

    /**
     * @param array<array-key, mixed> $payload
     * @param list<array<array-key, mixed>> $variants
     */
    private function create(ProviderCatalogItem $item, array $payload, array $variants, FieldMap $map, ProviderConfig $config, ?int $actorId, bool $force): ImportResult
    {
        $name = $item->name ?? $map->string($payload, 'name');
        if ($name === null) {
            return ImportResult::needsReview('name_missing');
        }

        $multi = count($variants) > 1;
        $single = $variants[0] ?? [];
        $sku = $multi ? null : ($this->variantValue($map, $single, 'sku') ?? $item->sku);
        $barcode = $this->cleanBarcode($item->barcode);
        $stock = $multi ? null : $this->intOrNull($this->variantValue($map, $single, 'stock', number: true) ?? $item->stock);
        $retail = $multi ? null : ($this->variantNumber($map, $single, 'retail_price') ?? (float) $item->retail_price ?: null);
        $cost = $multi ? null : ($this->variantNumber($map, $single, 'cost') ?? (float) $item->cost ?: null);

        if (count($config->shopsItSellsIn()) > 1) {
            return ImportResult::needsReview('this_account_sells_in_several_shops');
        }
        $country = $this->countryThisConnectionImportsInto($config);
        if ($country === null) {
            return ImportResult::needsReview('connection_serves_no_storefront_of_ours');
        }
        if (!$force && $this->clashesWithExistingProduct($sku, $barcode, $country)) {
            return ImportResult::needsReview('sku_or_barcode_already_used_by_another_product');
        }
        if ($multi && $this->variantSkuMissing($variants, $map)) {
            return ImportResult::needsReview('variant_sku_missing');
        }

        $prices = PricesOfAnAccount::of(currency: $this->currency, account: $config, market: $country);
        $storedPrice = $this->price($retail, $prices);
        $productId = DB::transaction(function () use ($item, $payload, $variants, $map, $config, $actorId, $name, $multi, $sku, $barcode, $stock, $storedPrice, $retail, $cost, $country, $prices): int {
            $product = Product::create($this->attributes($item, $payload, $variants, $map, $config, $actorId, $name, $multi, $sku, $barcode, $stock, $storedPrice, $prices) + $this->countryAttributes($country, $config));

            foreach ($multi ? $variants : [[]] as $variant) {
                $this->mapping($product->id, $item, $map, $variant, $multi, $multi ? null : $sku, $multi ? null : $barcode, $name, $multi ? null : $cost, $multi ? null : $retail, $multi ? null : $stock, $prices, $config);
            }
            $this->recordHistory($product->id, null, $multi ? null : $cost, $multi ? null : $retail, null, $storedPrice, 'import');

            return (int) $product->id;
        });

        // Ownership is set last, by the one service allowed to, once the approved mapping exists.
        $assigned = $this->assignments->assign($productId, ProviderCode::M5azn->value, 'system', $actorId, 'm5azn_import');
        if (!$assigned->ok) {
            return ImportResult::needsReview('assignment_refused:' . $assigned->reasonKey);
        }

        return ImportResult::imported($productId);
    }

    /**
     * An already-mapped product: stock and supplier cost always, selling price only under the
     * `supplier_retail` policy, content only if explicitly enabled. Never a second product.
     *
     * @param Collection<int, ProviderProductMapping> $mappings
     * @param list<array<array-key, mixed>> $variants
     */
    private function update(ProviderCatalogItem $item, $mappings, array $variants, FieldMap $map, ProviderConfig $config): ImportResult
    {
        $productId = (int) $mappings->first()->product_id;
        $stock = [];
        $policy = $config->string('price_policy', 'store_controlled');

        foreach ($mappings as $mapping) {
            $variant = $this->variantFor($mapping, $variants, $map);
            $key = $mapping->external_variant_id !== '' ? $mapping->external_id . '|' . $mapping->external_variant_id : $mapping->external_id;
            $quantity = $this->variantValue($map, $variant, 'stock', number: true) ?? ($variants === [] ? $item->stock : null);
            if ($quantity !== null) {
                $stock[$key] = (int) $quantity;
            }

            $newCost = $this->variantNumber($map, $variant, 'cost') ?? ($variants === [] ? (float) $item->cost ?: null : null);
            $newRetail = $this->variantNumber($map, $variant, 'retail_price') ?? ($variants === [] ? (float) $item->retail_price ?: null : null);
            $this->syncMappingPrices($mapping, $newCost, $newRetail);

            if ($policy === 'supplier_retail' && $newRetail !== null) {
                $this->followRetailPrice($productId, $mapping, $newRetail, $config);
            }
        }

        if ($stock !== []) {
            $this->inventory->apply(ProviderCode::M5azn, $stock, $config);
        }

        return ImportResult::updated($productId);
    }

    /** @return array<string, mixed> the product row, mirroring what the admin product form stores */
    private function attributes(ProviderCatalogItem $item, array $payload, array $variants, FieldMap $map, ProviderConfig $config, ?int $actorId, string $name, bool $multi, ?string $sku, ?string $barcode, ?int $stock, ?float $storedPrice, PricesOfAnAccount $prices): array
    {
        $storage = config('filesystems.disks.default') ?? 'public';
        $images = $this->importImages($payload, $map);
        $categoryId = (int) $config->get('default_category_id');
        [$choiceOptions, $attributeIds, $variation, $totalStock, $minPrice] = $multi
            ? $this->variationData($variants, $map, $config, $prices)
            : [[], [], [], $stock ?? 0, $storedPrice];

        return [
            'added_by' => 'admin',
            'user_id' => $actorId ?? (int) DB::table('admins')->min('id'),
            'shop_id' => getInHouseShopConfig('id'),
            'name' => $name,
            'code' => $sku ?? 'M5-' . $item->external_id,
            'barcode' => $barcode,
            'slug' => (Str::slug($name, '-') ?: 'product') . '-' . Str::random(6),
            'category_ids' => json_encode([['id' => (string) $categoryId, 'position' => 1]]),
            'category_id' => $categoryId,
            'sub_category_id' => null,
            'sub_sub_category_id' => null,
            'brand_id' => null,
            'unit' => 'pc',
            'product_type' => 'physical',
            'details' => HtmlSanitizer::clean($map->string($payload, 'description')),
            'colors' => json_encode([]),
            'choice_options' => json_encode($choiceOptions),
            'variation' => json_encode($variation),
            'digital_product_file_types' => [],
            'digital_product_extensions' => [],
            'unit_price' => $minPrice ?? 0,
            'purchase_price' => 0,
            'tax' => 0,
            'tax_type' => 'percent',
            'tax_model' => 'include',
            'discount' => 0,
            'discount_type' => 'flat',
            'attributes' => json_encode($attributeIds),
            'current_stock' => $totalStock,
            'minimum_order_qty' => 1,
            'video_provider' => 'youtube',
            // Unpublished unless the operator opted in, and always unpublished when there is no price.
            'status' => $config->bool('publish_on_import') && ($minPrice ?? 0) > 0 ? 1 : 0,
            'request_status' => 1,
            'shipping_cost' => 0,
            'multiply_qty' => 0,
            'color_image' => json_encode([]),
            'images' => json_encode($images['gallery']),
            'thumbnail' => $images['thumbnail'],
            'thumbnail_storage_type' => $images['thumbnail'] !== null ? $storage : null,
            'meta_title' => $name,
        ];
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return array{thumbnail: ?string, gallery: list<string>}
     */
    private function importImages(array $payload, FieldMap $map): array
    {
        $urls = [];
        $thumbnail = $map->string($payload, 'thumbnail');
        if ($thumbnail !== null) {
            $urls[] = $thumbnail;
        }
        $gallery = $map->path('images') === null ? [] : (array) Arr::get($payload, (string) $map->path('images'), []);
        foreach ($gallery as $entry) {
            $url = is_array($entry) ? ($entry['url'] ?? $entry['src'] ?? $entry['image'] ?? null) : $entry;
            if (is_string($url) && $url !== '') {
                $urls[] = $url;
            }
        }

        $saved = [];
        foreach (array_slice(array_values(array_unique($urls)), 0, self::IMAGE_LIMIT) as $url) {
            $file = $this->images->fetch($url);
            if ($file !== null) {
                $saved[] = $this->upload('product/', 'webp', $file);
            }
        }

        return ['thumbnail' => $saved[0] ?? null, 'gallery' => array_slice($saved, 1)];
    }

    /**
     * @param list<array<array-key, mixed>> $variants
     * @return array{0: list<array<string, mixed>>, 1: list<int>, 2: list<array<string, mixed>>, 3: int, 4: ?float}
     */
    private function variationData(array $variants, FieldMap $map, ProviderConfig $config, PricesOfAnAccount $prices): array
    {
        // A lookup that may write must see the whole table: narrowed to one storefront's attributes (B-12), firstOrCreate would
        // miss the central row and add a second one under the same name.
        $attribute = Attribute::withoutGlobalScope('translate')
            ->withoutGlobalScope('storefront_visibility')
            ->firstOrCreate(['name' => $config->string('variant_attribute_name', 'Option')]);
        $options = [];
        $variation = [];
        $total = 0;
        $sellingPrices = [];

        foreach ($variants as $variant) {
            $label = $this->variantValue($map, $variant, 'name') ?? $this->variantValue($map, $variant, 'sku');
            $price = $this->price($this->variantNumber($map, $variant, 'retail_price'), $prices);
            // A variant with no price would be sold for nothing. It is imported as out of stock, and stock sync keeps it so.
            $quantity = $price === null ? 0 : (int) ($this->variantValue($map, $variant, 'stock', number: true) ?? 0);
            $options[] = (string) $label;
            $variation[] = ['type' => str_replace(' ', '', (string) $label), 'price' => $price ?? 0, 'sku' => (string) $this->variantValue($map, $variant, 'sku'), 'qty' => $quantity];
            $total += $quantity;
            if ($price !== null) {
                $sellingPrices[] = $price;
            }
        }

        return [
            [['name' => 'choice_' . $attribute->id, 'title' => $attribute->name, 'options' => $options]],
            [(int) $attribute->id],
            $variation,
            $total,
            $sellingPrices === [] ? null : min($sellingPrices),
        ];
    }

    /** @param array<array-key, mixed> $variant */
    private function mapping(int $productId, ProviderCatalogItem $item, FieldMap $map, array $variant, bool $multi, ?string $sku, ?string $barcode, string $name, ?float $cost, ?float $retail, ?int $stock, PricesOfAnAccount $prices, ProviderConfig $config): void
    {
        $variantSku = $multi ? $this->variantValue($map, $variant, 'sku') : null;
        $label = $multi ? ($this->variantValue($map, $variant, 'name') ?? $variantSku) : null;

        ProviderProductMapping::create(RowsOfAnAccount::stamp($config->listKey(), 'provider_product_mappings') + [
            'provider' => ProviderCode::M5azn->value,
            'product_id' => $productId,
            'variant_key' => $multi ? str_replace(' ', '', (string) $label) : '',
            'external_id' => $item->external_id,
            'external_variant_id' => $multi ? (string) $variantSku : '',
            'external_sku' => $multi ? $variantSku : $sku,
            'external_barcode' => $barcode,
            'external_name' => $name,
            'status' => MappingStatus::Approved,
            'stock_source' => StockSource::ProviderSync,
            'provider_stock' => $multi ? (int) ($this->variantValue($map, $variant, 'stock', number: true) ?? 0) : $stock,
            'provider_stock_synced_at' => now(),
            'supplier_cost' => $multi ? $this->variantNumber($map, $variant, 'cost') : $cost,
            'supplier_cost_currency' => $prices->code(),
            'supplier_retail_price' => $multi ? $this->variantNumber($map, $variant, 'retail_price') : $retail,
            'approved_at' => now(),
            'meta' => ['source' => 'm5azn_import'],
        ]);
    }

    private function syncMappingPrices(ProviderProductMapping $mapping, ?float $cost, ?float $retail): void
    {
        $changes = [];
        if ($cost !== null && (float) $mapping->supplier_cost !== $cost) {
            $changes['supplier_cost'] = [$mapping->supplier_cost, $cost];
        }
        if ($retail !== null && (float) $mapping->supplier_retail_price !== $retail) {
            $changes['supplier_retail_price'] = [$mapping->supplier_retail_price, $retail];
        }

        foreach ($changes as $field => [$old, $new]) {
            ProviderPriceChange::create([
                'provider' => ProviderCode::M5azn->value, 'product_id' => $mapping->product_id, 'mapping_id' => $mapping->id,
                'field' => $field, 'old_value' => $old, 'new_value' => $new, 'source' => 'sync',
            ]);
            $mapping->{$field} = $new;
        }
        if ($changes !== []) {
            $mapping->save();
        }
    }

    /** `supplier_retail` policy only: the store price follows M5AZN's retail price, with nothing added. */
    private function followRetailPrice(int $productId, ProviderProductMapping $mapping, float $retail, ProviderConfig $config): void
    {
        $product = Product::withoutGlobalScope('translate')->find($productId);
        $stored = $product === null ? null : $this->price($retail, PricesOfAnAccount::of(currency: $this->currency, account: $config, market: ProductsOfAnAccount::marketOf($product)));
        if ($stored === null) {
            return;
        }

        if ($mapping->variant_key === '') {
            if (abs((float) $product->unit_price - $stored) > 0.000001) {
                $old = (float) $product->unit_price;
                PriceChangeRecorder::attributeTo('import', 'm5azn_retail_sync', fn () => $product->forceFill(['unit_price' => $stored])->save());
                $this->recordHistory($productId, $mapping->id, null, null, $old, $stored, 'sync');
            }

            return;
        }

        $variations = json_decode((string) $product->variation, true) ?: [];
        foreach ($variations as &$variation) {
            if (($variation['type'] ?? null) === $mapping->variant_key) {
                $variation['price'] = $stored;
            }
        }
        unset($variation);
        DB::table('products')->where('id', $productId)->update(['variation' => json_encode($variations), 'updated_at' => now()]);
    }

    private function recordHistory(int $productId, ?int $mappingId, ?float $cost, ?float $retail, ?float $oldPrice, ?float $newPrice, string $source): void
    {
        foreach ([['supplier_cost', null, $cost], ['supplier_retail_price', null, $retail], ['selling_price', $oldPrice, $newPrice]] as [$field, $old, $new]) {
            if ($new !== null) {
                ProviderPriceChange::create([
                    'provider' => ProviderCode::M5azn->value, 'product_id' => $productId, 'mapping_id' => $mappingId,
                    'field' => $field, 'old_value' => $old, 'new_value' => $new, 'source' => $source,
                ]);
            }
        }
    }

    /** M5AZN's retail price in the platform's stored units, or null when there is none or it cannot be converted. */
    private function price(?float $retail, PricesOfAnAccount $prices): ?float
    {
        return $retail === null || $retail <= 0 ? null : $prices->toStored($retail);
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return list<array<array-key, mixed>>
     */
    private function variants(array $payload, FieldMap $map): array
    {
        $path = $map->path('variants');
        $found = $path === null ? null : Arr::get($payload, $path);

        return is_array($found) && $found !== [] && array_is_list($found) && is_array($found[0]) ? $found : [];
    }

    /**
     * @param list<array<array-key, mixed>> $variants
     * @return array<array-key, mixed>
     */
    private function variantFor(ProviderProductMapping $mapping, array $variants, FieldMap $map): array
    {
        if ($variants === []) {
            return [];
        }
        foreach ($variants as $variant) {
            if ($mapping->external_variant_id === '' || $this->variantValue($map, $variant, 'sku') === $mapping->external_variant_id) {
                return $variant;
            }
        }

        return [];
    }

    /** @param array<array-key, mixed> $variant */
    private function variantValue(FieldMap $map, array $variant, string $logical, bool $number = false): string|float|null
    {
        if ($variant === []) {
            return null;
        }
        $path = $map->path('variant_' . $logical);
        $value = $path === null ? null : Arr::get($variant, $path);

        return is_scalar($value) && (string) $value !== '' ? ($number && is_numeric($value) ? (float) $value : (string) $value) : null;
    }

    /** @param array<array-key, mixed> $variant */
    private function variantNumber(FieldMap $map, array $variant, string $logical): ?float
    {
        $value = $this->variantValue($map, $variant, $logical, number: true);

        return is_float($value) ? $value : null;
    }

    /** @param list<array<array-key, mixed>> $variants */
    private function variantSkuMissing(array $variants, FieldMap $map): bool
    {
        foreach ($variants as $variant) {
            if ($this->variantValue($map, $variant, 'sku') === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * The country a new product is created in: the one this connection works against.
     *
     * A warehouse holds the boxes of one country, and `ProviderStorefrontCountry` is already what decides which country that is -- it is what
     * narrows the SUGGESTIONS a staged item is offered, and it reads the connection's own `storefront_country`, then M5AZN's own `country_code`,
     * then the default storefront's. Until this line the two halves disagreed: the matching half asked the connection's country and the create
     * half wrote the default storefront's, so a Kuwaiti warehouse's item was created as a SAUDI product -- and then never matched its own
     * connection again, because the suggestions for it look in Kuwait. The same item would be imported once per country, and the clash check
     * that is supposed to stop that asked the wrong catalogue.
     *
     * `of()` answers null while the scope does not apply, which is every installation with the switch off: the row then takes the default of the
     * column, exactly as it always did.
     *
     * A further account imports into the one shop it sells in; where it sells in several a person says which.
     *
     * The account of ONE country imports into that country, however product codes are scoped, and into nothing before a product can say which
     * country it is sold in. The platform-wide account imports into none of the shops that have an account of their own.
     *
     * @return string|null null when no shop of ours is served by it
     */
    private function countryThisConnectionImportsInto(ProviderConfig $config): ?string
    {
        if ($config->isFurther) {
            return StorefrontCatalog::columnReady() ? ($config->shopsItSellsIn()[0] ?? null) : null;
        }
        if ($config->country !== '') {
            return StorefrontCatalog::columnReady() ? $config->country : null;
        }
        if ($this->providerCountry->servesNoCatalogueOfOurs(ProviderCode::M5azn->value)) {
            return null;
        }

        $country = $this->providerCountry->of(ProviderCode::M5azn->value) ?? HomeCountry::code();

        return $config->servesTheShopOf($country) ? $country : null;
    }

    /** Whether a product of the country the item would be imported into already uses its SKU or barcode: with the country-scoped codes off that is a product of any country. */
    private function clashesWithExistingProduct(?string $sku, ?string $barcode, string $country): bool
    {
        return ($sku !== null && $sku !== '' && $this->codeScope->isCodeTaken(code: $sku, country: $country))
            || ($barcode !== null && $barcode !== '' && $this->codeScope->isBarcodeTakenInTheShop(barcode: $barcode, country: $country, sellerId: null));
    }

    /**
     * The country the check was made in is the one the row is written with, so what was checked is what is stored. Nothing is added while the
     * scope does not apply: the product then takes the default of the table, as it always did. A country's own account names its country always.
     *
     * @return array<string, string>
     */
    private function countryAttributes(string $country, ProviderConfig $config): array
    {
        return $config->country !== '' || $this->codeScope->enabled() ? [StorefrontCatalog::COLUMN => $country] : [];
    }

    private function cleanBarcode(?string $barcode): ?string
    {
        $clean = preg_replace('/[^0-9A-Za-z\-]/', '', (string) $barcode);

        return $clean === '' ? null : mb_substr($clean, 0, 64);
    }

    private function intOrNull(string|float|int|null $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
