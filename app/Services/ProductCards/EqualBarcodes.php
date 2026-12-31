<?php

namespace App\Services\ProductCards;

use App\Models\Product;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

/** Finds products of different sellers with one valid barcode and one brand in one country, and puts each pair before a person. It joins nothing. */
final class EqualBarcodes
{
    private const LENGTHS = [8, 12, 13, 14];
    private const AT_ONCE = 500;

    /** Whether the last figure is the one the others ask for, as on every barcode that was given out and on few that were made up. */
    public static function isValid(?string $barcode): bool
    {
        $barcode = (string) $barcode;
        if (!ctype_digit($barcode) || !in_array(strlen($barcode), self::LENGTHS, true) || trim($barcode, '0') === '') {
            return false;
        }

        $sum = 0;
        foreach (str_split(strrev($barcode)) as $place => $figure) {
            $sum += (int) $figure * ($place % 2 === 1 ? 3 : 1);
        }

        return $sum % 10 === 0;
    }

    /** @return int how many new pairs wait for a person now */
    public function lookFor(): int
    {
        $found = 0;
        $shared = $this->sold()->whereNotNull('products.barcode')->where('products.barcode', '!=', '')->whereNotNull('products.brand_id')->where('products.brand_id', '>', 0)
            ->groupBy('products.storefront_country', 'products.brand_id', 'products.barcode')->havingRaw('count(*) > 1')
            ->orderBy('products.barcode')->orderBy('products.brand_id')->orderBy('products.storefront_country')
            ->select(['products.storefront_country', 'products.brand_id', 'products.barcode'])->toBase();

        foreach ($shared->lazy(self::AT_ONCE) as $article) {
            if (self::isValid(barcode: $article->barcode)) {
                $found += $this->putBeforeAPerson(products: $this->sold()
                    ->where(['products.storefront_country' => $article->storefront_country, 'products.brand_id' => $article->brand_id, 'products.barcode' => $article->barcode])
                    ->orderBy('products.id')->get(['products.id', 'products.added_by', 'products.user_id']));
            }
        }

        return $found;
    }

    /** @param Collection<int, Product> $products */
    private function putBeforeAPerson(Collection $products): int
    {
        $products = $products->unique(static fn (Product $product): int => self::sellerOf(product: $product))->keyBy('id');
        $cards = ProductCardOffer::query()->withoutGlobalScopes()->whereIn('product_id', $products->modelKeys())->pluck('product_card_id', 'product_id');
        $first = $cards->keys()->first() ?? $products->keys()->first();
        $beside = $cards->has($first) ? ProductCardOffer::query()->withoutGlobalScopes()->where('product_card_id', $cards[$first])->pluck('seller_id', 'product_id') : collect([$first => self::sellerOf(product: $products[$first])]);
        $found = 0;

        foreach ($products as $product) {
            if ($cards->has($product->id) || $beside->contains(self::sellerOf(product: $product)) || $this->wasAsked(productId: $product->id, others: $beside->keys()->all())) {
                continue;
            }
            try {
                ProductCardRequest::query()->create(['product_id' => $product->id, 'with_product_id' => $first, 'waits_as' => ProductCardRequest::pair($product->id, (int) $first)]);
                $found++;
            } catch (UniqueConstraintViolationException) {
                // Somebody asked for the same two a moment ago.
            }
        }

        return $found;
    }

    /** A pair somebody decided about is not put before anybody again; a seller may still ask. */
    private function wasAsked(int $productId, array $others): bool
    {
        return ProductCardRequest::query()->withoutGlobalScopes()->where(static fn (Builder $either): Builder => $either
            ->where(static fn (Builder $one): Builder => $one->where('product_id', $productId)->whereIn('with_product_id', $others))
            ->orWhere(static fn (Builder $other): Builder => $other->where('with_product_id', $productId)->whereIn('product_id', $others)))->exists();
    }

    /** @return Builder<Product> */
    private function sold(): Builder
    {
        return Product::query()->withoutGlobalScopes()->where(['products.status' => 1, 'products.request_status' => 1])->sellerApproved();
    }

    private static function sellerOf(Product $product): int
    {
        return $product->added_by === 'seller' ? (int) $product->user_id : ProductCardOffer::THE_SHOP_ITSELF;
    }
}
