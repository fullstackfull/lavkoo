<?php

namespace App\Rules;

use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontMarketRows;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The storefront a new coupon is typed for must be one the signed-in employee works with (GCC-14c; G-11).
 *
 * This is the other half of what `StaffCouponRoutes` named as missing, under the rule `new_not_checked`: the coupon form offers every
 * storefront whose currency is active (`CouponCountry::options()`), so a restricted employee could type a coupon into a market they do not
 * work with -- in that market's money, against that market's budget -- and the id-checking middleware had nothing to check, because the
 * coupon did not exist yet.
 *
 * It asks the code that BUILDS the row what would be stored, rather than reading the field, so what is checked is what is saved: the
 * employee's choice when coupons are tracked and the choice is a configured storefront other than the default, and the DEFAULT storefront's
 * null in every other case -- a choice that is missing, blank, the default market itself, or a country this platform does not serve. A
 * coupon stored with no country is the default market's, so an employee who does not hold the default market may not create one either, and
 * the rule runs when the field is absent for exactly that reason.
 *
 * The message is a language key, as the add request translates every message it gives back.
 */
final class NewCouponCountryInStaffScope implements ValidationRule
{
    public const MESSAGE = 'the_storefront_of_this_coupon_is_not_one_of_your_storefronts';

    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $stored = CouponCountry::attributesOfNewCoupon(requestedCountry: is_string($value) ? $value : null)[StorefrontMarketRows::COLUMN] ?? null;
        $country = $stored ?? app(StorefrontMarketRows::class)->defaultCountry();

        if (!app(StaffCountryScope::class)->allows(country: $country)) {
            $fail(self::MESSAGE);
        }
    }
}
