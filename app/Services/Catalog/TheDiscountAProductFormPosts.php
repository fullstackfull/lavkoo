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
}
