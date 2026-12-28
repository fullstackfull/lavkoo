<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Models\ProductModerationEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The products of the shops that nobody has decided about yet, who waits longest first, and the one of them that lies before the person who decides. It asks
 * through the product's own model, so an employee of some countries finds the products of those countries and no other. Nothing here writes.
 */
final class ProductsToLookAt
{
    private const SHOWN = 12;
    private const NOT_DECIDED = 0;
    private const DECISIONS_SHOWN = 10;

    /** @return array{shown: ?Product, waiting: Collection<int, Product>, howMany: int, decisions: Collection<int, ProductModerationEvent>} */
    public function for(?int $askedFor): array
    {
        $waiting = $this->waiting()->oldest('id')->limit(self::SHOWN)->get();
        $shown = $askedFor === null ? $waiting->first() : Product::query()->find($askedFor);
        $shown?->loadMissing(['brand', 'category', 'seller.shop']);

        return [
            'shown' => $shown,
            'waiting' => $waiting,
            'howMany' => $waiting->count() < self::SHOWN ? $waiting->count() : $this->waiting()->count(),
            'decisions' => $shown === null || !Schema::hasTable('product_moderation_events')
                ? collect()
                : ProductModerationEvent::forProduct($shown->id)->limit(self::DECISIONS_SHOWN)->get(),
        ];
    }

    /** @return Builder<Product> */
    private function waiting(): Builder
    {
        return Product::query()->where(['added_by' => 'seller', 'request_status' => self::NOT_DECIDED]);
    }
}
