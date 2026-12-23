<?php

namespace App\Services\Catalog;

use App\Traits\CalculatorTrait;

/**
 * How much a posted discount takes off a posted price, worked out once for the four forms that sell a product.
 *
 * All four ask the same question before they write anything -- is the discount as large as the price, or larger? -- and all four
 * refuse the post when it is. They asked it in two ways:
 *
 *   the panel's two `FormRequest`s called `CalculatorTrait::getDiscountAmount()` at six call sites, through
 *   `ReadsThePostedDiscount`, which reads a figure that is not a number as nothing off;
 *
 *   the seller app's two paths wrote the branch out by hand -- `$request['discount_type'] == 'percent' ? (($request['unit_price']
 *   / 100) * $request['discount']) : $request['discount']` -- at four call sites, two in `RestAPI/v2/seller/ProductController`
 *   and two in v3.
 *
 * The hand-written branch is the same arithmetic, and it is also a 500. It runs where the validator is being assembled, BEFORE
 * any refusal is returned, so a post whose `unit_price` is a word reached `'abc' / 100` and PHP 8 raised a TypeError: the seller
 * got a 500 from the check that exists to tell them the discount is too big. Bounding the price with `numeric` does not close
 * that on its own, because the arithmetic still precedes the refusal -- the figure has to be read as a figure before it is used
 * as one, which is what this does.
 *
 * `round($value, 4)` comes with `getDiscountAmount` and is kept, so the four paths now compare the same number: four decimals is
 * wider than the three a Kuwaiti or Bahraini fils needs and wider than the two most markets use.
 *
 * The type is read as a string and anything else as `''`, which `getDiscountAmount` treats as `flat`. That is the existing
 * reading of an unknown type in every one of the ten call sites, and all four paths already bound the field to
 * `in:percent,flat`, so nothing reaches here with a third value unless a path stops asking.
 */
final class TheDiscountAProductFormPosts
{
    use CalculatorTrait;

    public function amountOff(mixed $price, mixed $discount, mixed $discountType): float
    {
        return $this->getDiscountAmount(
            price: is_numeric($price) ? (float) $price : 0.0,
            discount: is_numeric($discount) ? (float) $discount : 0.0,
            discountType: is_string($discountType) ? $discountType : '',
        );
    }

    /**
     * Why the seller app's form may not save these prices of a product's sizes and colours, or null when it may: the question the panels' two
     * forms ask of each one ({@see \App\Http\Requests\Concerns\RefusesWhatBothProductFormsRefuse}), in the same words. A customer buys one of them
     * and the discount is taken off its price, not off the price of the product.
     *
     * @param array<array-key, mixed> $prices in the unit the discount is in
     */
    public function refusalOfVariantPrices(array $prices, mixed $discount, mixed $discountType): ?string
    {
        return match (true) {
            $this->anyIsMissing(prices: $prices) => translate('Variation_price_are_required') . '!',
            $this->anyIsSwallowed(prices: $prices, discount: $discount, discountType: $discountType)
                => translate('discount_can_not_be_more_or_equal_to_the_variation_price') . '!',
            default => null,
        };
    }

    /**
     * The same question of the files of a digital product.
     *
     * @param array<array-key, mixed> $prices in the unit the discount is in
     */
    public function refusalOfFilePrices(array $prices, mixed $discount, mixed $discountType): ?string
    {
        return match (true) {
            $this->anyIsMissing(prices: $prices) => translate('Digital_variation_price_are_required') . '!',
            $this->anyIsSwallowed(prices: $prices, discount: $discount, discountType: $discountType)
                => translate('discount_can_not_be_more_or_equal_to_the_digital_variation_price') . '!',
            default => null,
        };
    }

    /** @param array<array-key, mixed> $prices */
    private function anyIsMissing(array $prices): bool
    {
        return collect($prices)->contains(static fn (mixed $price): bool => empty($price) || $price < 0);
    }

    /** @param array<array-key, mixed> $prices */
    private function anyIsSwallowed(array $prices, mixed $discount, mixed $discountType): bool
    {
        return collect($prices)->filter(static fn (mixed $price): bool => is_numeric($price))->contains(
            // The four decimals `amountOff()` keeps, so that a price equal to the discount is equal whichever rate it was converted at.
            fn (mixed $price): bool => round((float) $price, 4) <= $this->amountOff(price: $price, discount: $discount, discountType: $discountType),
        );
    }
}
