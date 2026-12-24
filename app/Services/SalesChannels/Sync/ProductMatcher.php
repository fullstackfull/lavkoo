<?php

namespace App\Services\SalesChannels\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\Catalog\ProductCodeScope;

/**
 * Proposes which of OUR products a channel listing might be, from identifiers that are supposed to be unique (a seller SKU against a product code or a variant SKU, a barcode against
 * a barcode). It only proposes. A name is never a match, and a proposal is never a link: a person (or an account setting that accepts an exact, unambiguous identifier) makes the link.
 */
class ProductMatcher
{
    public function __construct(private readonly ProductCodeScope $codeScope)
    {
    }

    /**
     * With the country-scoped codes on, a country (the one the channel account sells in) keeps the proposal to that country's products; without one every country's products are proposed, and
     * a code two countries share is then ambiguous.
     *
     * @return list<array{product_id: int, variant_key: string, reason: string}>
     */
    public function candidates(?string $sku, ?string $barcode, ?string $country = null): array
    {
        if (!Schema::hasTable('products')) {
            return [];
        }
        $sku = $sku === null ? null : trim($sku);
        $barcode = $barcode === null ? null : trim($barcode);
        $found = [];

        $query = $this->codeScope->restrictToCountry(query: DB::table('products'), country: $country)->where('added_by', 'admin')->where('product_type', 'physical')->select('id', 'code', 'barcode', 'variation');
        $query->where(static function ($q) use ($sku, $barcode): void {
            if ($sku !== null && $sku !== '') {
                $q->orWhere('code', $sku)->orWhere('barcode', $sku)->orWhere('variation', 'like', '%"sku":' . json_encode($sku) . '%');
            }
            if ($barcode !== null && $barcode !== '') {
                $q->orWhere('barcode', $barcode)->orWhere('variation', 'like', '%"sku":' . json_encode($barcode) . '%');
            }
        });
        if (($sku === null || $sku === '') && ($barcode === null || $barcode === '')) {
            return [];
        }

        foreach ($query->limit(50)->get() as $product) {
            if ($sku !== null && $sku !== '' && (string) $product->code === $sku) {
                $found["{$product->id}|"] = ['product_id' => (int) $product->id, 'variant_key' => '', 'reason' => 'product_code'];
            }
            foreach (array_filter([$sku, $barcode], static fn ($value): bool => $value !== null && $value !== '') as $identifier) {
                if ((string) $product->barcode === $identifier) {
                    $found["{$product->id}|"] ??= ['product_id' => (int) $product->id, 'variant_key' => '', 'reason' => 'barcode'];
                }
            }
            foreach ($this->variations($product->variation) as $variation) {
                $variationSku = (string) ($variation['sku'] ?? '');
                if ($variationSku !== '' && in_array($variationSku, array_filter([$sku, $barcode]), true)) {
                    $key = (string) ($variation['type'] ?? '');
                    $found["{$product->id}|{$key}"] = ['product_id' => (int) $product->id, 'variant_key' => $key, 'reason' => 'variant_sku'];
                }
            }
        }

        return array_values($found);
    }

    /**
     * Every code a listing of ours may carry at a channel: a product's own code and the SKU of each of its variants, for the products
     * {@see candidates()} would propose. With the country-scoped codes on, a country keeps them to that country's products.
     *
     * @return list<string>
     */
    public function codes(?string $country = null): array
    {
        if (!Schema::hasTable('products')) {
            return [];
        }

        $codes = [];
        $products = $this->codeScope->restrictToCountry(query: DB::table('products'), country: $country)
            ->where('added_by', 'admin')->where('product_type', 'physical')->select('id', 'code', 'variation')->lazyById();
        foreach ($products as $product) {
            foreach ([$product->code, ...array_column($this->variations($product->variation), 'sku')] as $code) {
                $code = trim((string) $code);
                if ($code !== '') {
                    $codes[$code] = $code;
                }
            }
        }

        // The keys turn a code of digits into a number; the values stay the codes.
        return array_values($codes);
    }

    /** @return list<array<string, mixed>> */
    private function variations(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        return is_array($raw) ? array_values(array_filter($raw, 'is_array')) : [];
    }
}
