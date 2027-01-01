<?php

namespace App\Services\Odoo\Taxes\Sources;

use App\Models\OdooTaxGoodsClass;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/** Which class of goods a product is in for the tax of a country: what was said of the product, else what was said of its category, else nothing. */
class GoodsClasses
{
    public const PRODUCT = 'product';
    public const CATEGORY = 'category';

    /**
     * @param list<int> $productIds
     * @return array<int, string> by product; one nobody classed is left out
     */
    public function of(int $legalEntityId, string $country, array $productIds): array
    {
        $said = OdooTaxGoodsClass::query()
            ->where('legal_entity_id', $legalEntityId)
            ->where('country', $country)
            ->get()
            ->groupBy('subject')
            ->map(static fn ($rows) => $rows->pluck('goods_class', 'subject_id'));
        if ($said->isEmpty() || $productIds === []) {
            return [];
        }
        $categoryOf = DB::table((new Product())->getTable())->whereIn('id', $productIds)->pluck('category_id', 'id');
        $classes = [];
        foreach ($productIds as $productId) {
            $class = $said->get(self::PRODUCT)?->get($productId) ?? $said->get(self::CATEGORY)?->get((int) ($categoryOf[$productId] ?? 0));
            if ($class !== null) {
                $classes[$productId] = $class;
            }
        }

        return $classes;
    }
}
