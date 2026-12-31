<?php

namespace App\Services\Analytics;

use App\Models\Product;
use App\Models\Shop;

/** What of the catalogue somebody opened, told the same way by the website and by the answers an app asks for. */
class CatalogueViews
{
    public function __construct(private readonly Analytics $analytics)
    {
    }

    public function productOpened(Product $product): void
    {
        $this->analytics->productViewed(
            productId: (int) $product['id'],
            vendorId: $product['added_by'] === 'seller' ? (int) $product['user_id'] : null,
            price: (float) $product['unit_price'],
            properties: array_filter([
                'category_id' => $product['category_id'] ?? null,
                'brand_id' => $product['brand_id'] ?? null,
                'product_type' => $product['product_type'] ?? null,
                'in_stock' => (int) ($product['current_stock'] ?? 0) > 0,
            ], static fn (mixed $value): bool => $value !== null),
        );
    }

    public function shopOpened(Shop $shop): void
    {
        $this->analytics->shopViewed(shopId: (int) $shop['id'], vendorId: $shop['author_type'] === 'admin' ? null : (int) $shop['seller_id']);
    }

    /** A list is opened with its first page: the pages an app fetches while its customer scrolls are the same visit to the same list. */
    public function listOpened(int $page, int $results, ?string $term = null, ?int $categoryId = null, ?int $brandId = null): void
    {
        if ($page > 1) {
            return;
        }

        match (true) {
            trim((string) $term) !== '' => $this->analytics->searchPerformed(term: trim((string) $term), results: $results),
            (int) $categoryId > 0 => $this->analytics->categoryViewed(categoryId: (int) $categoryId, properties: ['results' => $results]),
            (int) $brandId > 0 => $this->analytics->brandViewed(brandId: (int) $brandId),
            default => null,
        };
    }
}
