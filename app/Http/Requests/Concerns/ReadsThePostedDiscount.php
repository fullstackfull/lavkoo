<?php

namespace App\Http\Requests\Concerns;

use App\Services\Catalog\TheDiscountAProductFormPosts;

/**
 * The discount a product form posts, read as a figure before it is used as one.
 *
 * Both panel forms compare a price against `CalculatorTrait::getDiscountAmount(float $price, float $discount, string $discountType)` at
 * six call sites between them -- the unit price, each variation price and each digital variation price -- and each of those passed
 * `$this['discount']` and `$this['discount_type']` on exactly as they arrived. The parameters are not nullable, so a post that leaves the
 * figure out, or sends a word in it, or omits the `discount_type` both selects always send, was a TypeError and the seller got a 500 from
 * the check that exists to tell them the discount is too big. `after()` callbacks run whether or not the rules already failed, so
 * `'discount' => 'required'` never saved it.
 *
 * Reading it here rather than guarding each call site keeps one owner for the question, and keeps `getDiscountAmount` strict: a caller that
 * has not read its own input is the mistake, and the types are what caught it.
 *
 * The reading itself now lives in `App\Services\Catalog\TheDiscountAProductFormPosts`, because the seller app's two paths needed exactly
 * the same answer and had been working it out by hand -- see that class for what their copy of it cost. This trait stays as the shape a
 * `FormRequest` wants: `$this['discount']` and `$this['discount_type']` are its own input, and six call sites in the two forms read them
 * through this one method.
 *
 * A figure that is not a number is read as nothing off, which is what the screens mean by an empty discount box, and the refusal itself
 * stays with the rules: `discount` is `required|gt:-1`, which Laravel fails for a word, and `discount_type` is `required|in:percent,flat`,
 * the bound the seller API twin of these two forms has always asked for.
 */
trait ReadsThePostedDiscount
{
    protected function theDiscountOff(mixed $price): float
    {
        return app(TheDiscountAProductFormPosts::class)->amountOff(
            price: $price,
            discount: $this['discount'],
            discountType: $this['discount_type'],
        );
    }
}
