<?php

namespace App\Services\Marketplace\ProductReview;

use App\Models\Product;
use App\Models\ProductChange;
use App\Models\Translation;

/** What a seller is told of a change they asked for: which parts wait, what they wrote, and the answer. */
class TheChangeAsItsSellerReadsIt
{
    /** @return array<string, string> part => what it is called */
    public static function words(): array
    {
        return [
            PartsOfAProduct::NAME => translate('name'),
            PartsOfAProduct::PICTURES => translate('pictures'),
            PartsOfAProduct::DESCRIPTION => translate('description'),
            PartsOfAProduct::CATEGORY => translate('category'),
            PartsOfAProduct::BRAND => translate('brand'),
        ];
    }

    /** The last change of a product a seller still has to know of: the one that waits, or one that was refused and that nothing followed. */
    public function lastOf(int $productId): ?ProductChange
    {
        return $this->lastOfEach([$productId])[$productId] ?? null;
    }

    /**
     * @param list<int> $productIds
     * @return array<int, ProductChange>
     */
    public function lastOfEach(array $productIds): array
    {
        if ($productIds === [] || !app(ProductChangeReview::class)->isKept()) {
            return [];
        }
        $last = ProductChange::query()->whereIn('product_id', $productIds)->selectRaw('max(id)')->groupBy('product_id');

        return ProductChange::query()->whereIn('id', $last)->whereIn('state', [ProductChange::WAITING, ProductChange::REFUSED])->with('product')->get()->keyBy('product_id')->all();
    }

    /** @return array<string, mixed> for the app */
    public function of(ProductChange $change): array
    {
        $asked = $this->product($change->product, $change);
        $columns = array_merge([], ...array_column($change->after, 'columns'));

        return [
            'id' => $change->id,
            'state' => $change->state,
            'parts' => $change->parts(),
            'said' => sideBySide(array_values(array_intersect_key(self::words(), $change->after))),
            'reason' => $change->reason,
            'sent_at' => $change->sent_at->toIso8601String(),
            'values' => [
                ...array_intersect_key($columns, array_flip(['category_id', 'sub_category_id', 'sub_sub_category_id', 'brand_id', 'thumbnail', 'video_url'])),
                ...(isset($change->after[PartsOfAProduct::NAME]) ? ['name' => $change->after[PartsOfAProduct::NAME]['columns']['name'], 'names' => (object) $change->after[PartsOfAProduct::NAME]['texts']] : []),
                ...(isset($change->after[PartsOfAProduct::DESCRIPTION]) ? ['details' => $change->after[PartsOfAProduct::DESCRIPTION]['columns']['details'], 'descriptions' => (object) $change->after[PartsOfAProduct::DESCRIPTION]['texts']] : []),
                ...(isset($change->after[PartsOfAProduct::PICTURES]) ? [
                    'thumbnail_full_url' => $asked->thumbnail_full_url,
                    'images' => json_decode((string) $columns['images'], true),
                    'color_image' => json_decode((string) $columns['color_image'], true),
                    'images_full_url' => $asked->images_full_url,
                    'color_images_full_url' => $asked->color_images_full_url,
                ] : []),
            ],
        ];
    }

    /** The product as it would be, to fill a form or a page with. Nothing of it is saved. */
    public function product(Product $product, ProductChange $change): Product
    {
        $asked = clone $product;
        $asked->setRawAttributes([...$asked->getAttributes(), ...array_merge([], ...array_column($change->after, 'columns'))], true);

        $kept = $product->relationLoaded('translations') ? $product->translations : collect();
        foreach ([PartsOfAProduct::NAME => 'name', PartsOfAProduct::DESCRIPTION => 'description'] as $part => $key) {
            if (isset($change->after[$part])) {
                $kept = $kept->where('key', '!=', $key);
                foreach ($change->after[$part]['texts'] as $locale => $value) {
                    $kept->push((new Translation())->forceFill(['locale' => $locale, 'key' => $key, 'value' => $value]));
                }
            }
        }

        return $asked->setRelation('translations', $kept->values());
    }
}
