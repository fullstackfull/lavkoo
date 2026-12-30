<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Models\ProductModerationEvent;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A product the platform took off sale stays off until the platform puts it back.
 *
 * Every door of a shop asks {@see refusal()} and tells the shop why; the product itself keeps the rule whichever way it is written
 * ({@see Product::boot()}). Only {@see ProductModerationService::lift()} and an approval end a suspension.
 */
#[Singleton]
class ProductSuspension
{
    private ?bool $isKept = null;

    /** Has the column been added yet? A shop whose code is ahead of its migrations works as it did before. */
    public function isKept(): bool
    {
        return $this->isKept ??= Schema::hasColumn('products', 'suspended_at');
    }

    /** Asked of the row and not of the model in hand, which may have been read before the suspension. */
    public function holds(int|string $productId): bool
    {
        return $this->isKept() && DB::table('products')->where('id', $productId)->whereNotNull('suspended_at')->exists();
    }

    /** Why this product may not go on sale, in words for its shop, or null when no suspension stands in the way. */
    public function refusal(int|string $productId): ?string
    {
        if (!$this->holds($productId)) {
            return null;
        }

        $decision = Schema::hasTable('product_moderation_events')
            ? ProductModerationEvent::forProduct($productId)->where('action', ProductModerationService::ACTION_SUSPENDED)->first()
            : null;
        $why = array_filter([...array_map(static fn (string $reason): string => translate($reason), $decision?->reason_codes ?? []), $decision?->note]);

        return implode(' ', [translate('the_administration_suspended_this_product_and_only_it_can_put_it_back_on_sale'), ...($why === [] ? [] : ['(' . implode(' - ', $why) . ')'])]);
    }
}
