<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductModerationEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** What the platform said about the products of a list that it did not let through: its reasons, and its own words where it wrote some. */
final class WhyItCameBack
{
    /**
     * @param Collection<int, Product> $products
     * @return array<int, array{reasons: list<string>, note: ?string, mayBeMended: bool}> by the number of the product, for those that were refused
     */
    public static function of(Collection $products): array
    {
        $refused = $products->where('request_status', 2);
        $events = $refused->isNotEmpty() && Schema::hasTable('product_moderation_events')
            ? ProductModerationEvent::query()->whereIn('product_id', $refused->pluck('id'))->orderBy('id')->get()->keyBy('product_id')
            : collect();

        return $refused->mapWithKeys(static function (Product $product) use ($events): array {
            $said = $events->get($product->id);

            return [$product->id => [
                'reasons' => array_values(array_filter((array) $said?->reason_codes, is_string(...))),
                'note' => $said?->note ?: ($product->denied_note ?: null),
                'mayBeMended' => $said?->action === 'needs_changes',
            ]];
        })->all();
    }
}
