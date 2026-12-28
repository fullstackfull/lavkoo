<?php

namespace App\Services\Catalogue;

use App\Models\Product;

/** How many products are chosen by each attribute: what the list of the attributes says beside a name, and what the window warns of before one is deleted. */
final class AttributeUse
{
    /** @return array<int, int> the products of every country, by the id of the attribute */
    public static function products(): array
    {
        $used = [];
        $kept = Product::query()->toBase()->whereNotNull('attributes')->whereNotIn('attributes', ['', '[]', 'null'])
            ->selectRaw('attributes, COUNT(*) AS how_many')->groupBy('attributes')->pluck('how_many', 'attributes');

        foreach ($kept as $attributes => $howMany) {
            foreach (array_unique((array) json_decode((string) $attributes, true)) as $attributeId) {
                $used[(int) $attributeId] = ($used[(int) $attributeId] ?? 0) + (int) $howMany;
            }
        }

        return $used;
    }
}
