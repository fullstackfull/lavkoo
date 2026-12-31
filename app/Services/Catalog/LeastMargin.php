<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\SellerPricingPolicy;
use App\Services\Marketplace\PricingPolicyService;
use App\Services\Storefront\ProductCountry;

/**
 * How far above its cost the house wants to sell its own goods, in percent of the cost. 0, which it is until somebody sets it, asks for nothing.
 *
 * It only tells who works with the costs. No price is changed by it and no sale is refused.
 */
final class LeastMargin
{
    public const SETTING = 'least_margin_over_the_cost';

    public const MOST_PERCENT = 1000;

    private const NAMES_SAID = 3;

    public function __construct(private readonly PricingPolicyService $pricing, private readonly CostOfTheGoods $costs)
    {
    }

    public static function percent(): float
    {
        $chosen = getWebConfig(name: self::SETTING);

        return is_numeric($chosen) ? max(0.0, min((float) self::MOST_PERCENT, (float) $chosen)) : 0.0;
    }

    /** The least a customer should pay for one, as prices are stored; null while no margin is asked for, the cost is not known or the goods are a vendor's. */
    public function leastPriceOf(Product $product): ?float
    {
        $percent = self::percent();

        return $percent > 0 && $product->added_by === 'admin' && $product->purchase_price > 0
            ? $this->pricing->floorFor(product: $product, policy: new SellerPricingPolicy(['min_margin_percent' => $percent, 'enforce' => true]))
            : null;
    }

    /**
     * What to tell the employee about these products, or null when there is nothing they should or may know.
     *
     * @param list<int> $productIds
     */
    public function warningAbout(array $productIds): ?string
    {
        if ($productIds === [] || self::percent() <= 0) {
            return null;
        }

        $below = Product::whereIn('id', $productIds)->get()
            ->filter(fn (Product $product): bool => $this->isBelow(product: $product) && $this->costs->mayBeSeen(country: ProductCountry::ofProduct(productId: $product->id)));

        return $below->isEmpty() ? null : strtr(translate('the_price_is_below_the_margin_you_set_:names'), [
            ':names' => sideBySide($below->take(self::NAMES_SAID)->map(static fn (Product $product): string => $product->nameForItsReader())->all()) . ($below->count() > self::NAMES_SAID ? ' …' : ''),
        ]);
    }

    /** Asked of the cheapest size or colour, at the discount the product has. */
    private function isBelow(Product $product): bool
    {
        $least = $this->leastPriceOf(product: $product);
        $prices = array_column(json_decode((string) $product->variation, true) ?: [], 'price') ?: [$product->unit_price];

        return $least !== null && $this->pricing->effectivePrice(
            unitPrice: (float) min($prices),
            discount: (float) $product->discount,
            discountType: $product->discount_type,
            decimals: productPriceDecimals($product),
        ) < $least;
    }
}
