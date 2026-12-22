<?php

namespace App\Services\Pos;

use Closure;
use Modules\TaxModule\app\Traits\VatTaxManagement;

/**
 * What a till reads beside a product to price it: the clearance sale it is in, and the taxes it is charged.
 *
 * The seller app's sale, the quote it shows and the checkout read a product's taxes with one question asked of each: is this tax still switched
 * on. The two panel tills asked for the clearance sale alone and let the taxes load themselves, which asks nothing, so where tax is charged by
 * product or by category a tax the admin had switched off was still charged at a panel and nowhere else. That is part of how a till counts a
 * sale, so it follows the setting ({@see HowATillCountsASale}).
 */
final class TillPricingRelations
{
    use VatTaxManagement;

    /** @return array<string, Closure> what the two panel tills load with every product they price */
    public static function atAPanel(): array
    {
        $clearanceSale = ['clearanceSale' => static fn ($query) => $query->active()];

        return HowATillCountsASale::followsTheCheckout()
            ? $clearanceSale + self::taxesInForce(taxConfig: self::getTaxSystemType())
            : $clearanceSale;
    }

    /**
     * The taxes that are switched on, and only where the platform's tax type reads them off the product: `CartManager::applicableTaxPercent()`
     * reads `taxVats` under `product_wise`, `category.taxVats` under `category_wise`, and neither under `order_wise`.
     *
     * @param array<string, mixed> $taxConfig what `getTaxSystemType()` answers
     * @return array<string, Closure>
     */
    public static function taxesInForce(array $taxConfig): array
    {
        if (!in_array($taxConfig['SystemTaxVatType'] ?? 'order_wise', ['product_wise', 'category_wise'], true)) {
            return [];
        }

        $inForce = static fn ($query) => $query->with(['tax'])->whereHas('tax', static fn ($query) => $query->where('is_active', 1));

        return ['taxVats' => $inForce, 'category.taxVats' => $inForce];
    }
}
