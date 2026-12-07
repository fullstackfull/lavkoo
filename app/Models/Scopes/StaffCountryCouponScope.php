<?php

namespace App\Models\Scopes;

use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A coupon query of a request narrowed to the countries of the signed-in employee only reaches the coupons of those countries (GCC-14c; G-11).
 *
 * This is the query scope `StaffCouponRoutes` named as missing in its own rule table, in writing, for three actions: the coupon list, its
 * export and the vendor-coupon list all returned coupon ROWS, and the rule they carried was `list_not_narrowed` because there was nothing to
 * narrow them with. Every action that names a coupon BY ID has been checked since GCC-14c (`StaffCountryScope::coversEveryCoupon()`), so an
 * employee restricted to Kuwait could not switch off a Saudi coupon -- but the list handed them every Saudi coupon's code, discount and
 * budget, and the export wrote them to a file.
 *
 * The rule of which market a coupon belongs to is NOT restated here. A coupon with no country of its own is the DEFAULT storefront's -- which
 * is every coupon that exists today -- so an employee who holds the default market sees those and an employee who holds another market does
 * not; a table with no market column at all is the default market's whole, which is the shape of an installation that has not run the coupon
 * migration. `StorefrontMarketRows::narrowToCountries()` is that one rule, shared with the ledgers, and it wraps what the query already holds
 * in parentheses before adding its own condition -- which matters here more than anywhere, because the coupon search is a bare `orWhere`
 * block on title, code and discount type, and an unparenthesised condition beside it would let every market's coupons back through.
 *
 * It does nothing for a request that is not bound, which is every request while the staff country scopes are off, every request of a master
 * admin or an unrestricted employee, and every request of the storefront, the apps and the vendor panel. A customer redeeming a coupon at
 * checkout is never narrowed by this; which coupons a STOREFRONT may offer is `CouponCountry::narrow()`'s business and answers for the market
 * being served, not for an employee.
 */
final class StaffCountryCouponScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $countries = app(StaffCountryScope::class)->boundCountries();

        if ($countries !== null) {
            app(StorefrontMarketRows::class)->narrowToCountries($builder, $model->getTable(), $countries);
        }
    }
}
