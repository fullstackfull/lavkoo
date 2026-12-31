<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Services\Marketplace\ShopsByName;
use Illuminate\Support\Facades\Schema;

/** Two shops that sell one article rightly carry its one barcode. Whoever decides about a product sees who else has it. */
final class TheSameBarcodeElsewhere
{
    private const MOST = 10;

    public function __construct(private readonly ProductCodeScope $scope)
    {
    }

    /** @return list<array{id: int, name: string, shop: ?string}> the shop is null where the product is the platform's own */
    public function of(Product $product): array
    {
        if (blank($product->barcode) || !Schema::hasColumn('products', 'barcode')) {
            return [];
        }

        $others = $this->scope->othersWithTheBarcodeOf(product: $product, most: self::MOST);
        $shops = ShopsByName::of(sellerIds: $others->where('added_by', 'seller')->pluck('user_id'));

        return $others->map(static fn (Product $other): array => [
            'id' => (int) $other->id, 'name' => (string) $other->name, 'shop' => $other->added_by === 'seller' ? ($shops[$other->user_id]['name'] ?? null) : null,
        ])->values()->all();
    }
}
