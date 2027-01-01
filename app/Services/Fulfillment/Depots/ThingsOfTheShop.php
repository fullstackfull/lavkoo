<?php

namespace App\Services\Fulfillment\Depots;

use App\Services\Fulfillment\Support\ProductsOfAnAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Facades\DB;

/**
 * What the shop sells, one line for each thing that can stand on a shelf: a product, or each variant of a product that has any, with the sku that tells
 * it from the others. Only the platform's own goods, and only those of the shops the account serves.
 */
class ThingsOfTheShop
{
    private const COLUMNS = ['products.id', 'products.name', 'products.code', 'products.barcode', 'products.variation'];

    /** @return array<string, array{product_id: int, variant_key: string, name: string, sku: string, barcode: ?string}> by `product|variant` */
    public function all(ProviderConfig $account): array
    {
        $things = [];
        $products = DB::table('products')->where('added_by', 'admin')->where('product_type', 'physical');
        ProductsOfAnAccount::narrow($products, $account)->orderBy('products.id')->select(self::COLUMNS)->chunkById(500, static function ($rows) use (&$things): void {
            foreach ($rows as $product) {
                $things += self::of($product);
            }
        }, 'products.id', 'id');

        return $things;
    }

    /** @return array{product_id: int, variant_key: string, name: string, sku: string, barcode: ?string}|null */
    public function one(int $productId, string $variantKey): ?array
    {
        $product = DB::table('products')->where('id', $productId)->where('added_by', 'admin')->where('product_type', 'physical')->first(self::COLUMNS);

        return $product === null ? null : self::of($product)[self::key($productId, $variantKey)] ?? null;
    }

    public static function key(int $productId, string $variantKey): string
    {
        return $productId . '|' . $variantKey;
    }

    /**
     * The one thing a person named, by the key a list of the panel gave it or by its sku in the shop.
     *
     * @return array{product_id: int, variant_key: string, name: string, sku: string, barcode: ?string}|null null where nothing, or more than one thing, is called so
     */
    public function named(ProviderConfig $account, string $name): ?array
    {
        $name = trim($name);
        $products = ProductsOfAnAccount::narrow(DB::table('products')->where('added_by', 'admin')->where('product_type', 'physical'), $account);
        if (preg_match('/^(\d+)\|/', $name, $key) === 1) {
            $product = $products->where('products.id', (int) $key[1])->first(self::COLUMNS);

            return $product === null ? null : self::of($product)[$name] ?? null;
        }
        $found = [];
        foreach ($products->where(static fn ($either) => $either->where('code', $name)->orWhere('variation', 'like', '%' . addcslashes($name, '%_\\') . '%'))->limit(50)->get(self::COLUMNS) as $product) {
            $found += array_filter(self::of($product), static fn (array $thing): bool => mb_strtolower($thing['sku']) === mb_strtolower($name));
        }

        return $name !== '' && count($found) === 1 ? reset($found) : null;
    }

    /** @return array<string, array{product_id: int, variant_key: string, name: string, sku: string, barcode: ?string}> */
    private static function of(object $product): array
    {
        $variants = array_values(array_filter((array) json_decode((string) $product->variation, true), 'is_array'));
        if ($variants === []) {
            $sku = trim((string) $product->code);

            return [self::key((int) $product->id, '') => [
                'product_id' => (int) $product->id, 'variant_key' => '', 'name' => (string) $product->name, 'sku' => $sku,
                'barcode' => trim((string) $product->barcode) ?: null,
            ]];
        }

        $things = [];
        foreach ($variants as $variant) {
            $kind = (string) ($variant['type'] ?? '');
            // The barcode of the product is not the barcode of a variant of it, so a variant says none.
            $things[self::key((int) $product->id, $kind)] = [
                'product_id' => (int) $product->id, 'variant_key' => $kind, 'name' => $product->name . ' ' . $kind, 'sku' => trim((string) ($variant['sku'] ?? '')),
                'barcode' => null,
            ];
        }

        return $things;
    }
}
