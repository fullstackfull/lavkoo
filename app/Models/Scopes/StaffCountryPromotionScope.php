<?php

namespace App\Models\Scopes;

use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A list of banners or of deals narrowed to the ones that run in a market of the signed-in employee (GCC-14c; a:234).
 *
 * The markets of a promotion are the mapping's (`StorefrontVisibility`), so the rule of which promotion runs where is NOT restated here: one
 * that names no market runs in every one of them and is listed to every employee who holds a market, one that names some is listed to the
 * employees of those, and an employee who holds none is shown nothing.
 *
 * It narrows only a request whose rule says that it LISTS promotions (`list:promotions` in `StaffPromotionRoutes`), the way the orders are
 * narrowed and for the same reason: an action that changes something runs on the real data. A product that is deleted has to come off every
 * banner that points at it, whichever market the banner is shown in. Which promotion an employee may CHANGE is the rule of the route
 * (`StaffCountryScope::coversEveryPromotion()`), and never a query that did not find it.
 *
 * It does nothing for a request that is not narrowed, which is every request while the staff country scopes are off, every request of a master
 * admin or an unrestricted employee, and every request of the storefront and the apps -- what a storefront shows is
 * `HasStorefrontVisibility`'s business.
 */
final class StaffCountryPromotionScope implements Scope
{
    public function __construct(private readonly string $entityType)
    {
    }

    public function apply(Builder $builder, Model $model): void
    {
        $countries = app(StaffCountryScope::class)->narrowedCountries(subject: StaffCountryScope::SUBJECT_PROMOTIONS);

        if ($countries !== null) {
            StorefrontVisibility::offeredInAnyOf(query: $builder, entityType: $this->entityType, countries: $countries);
        }
    }
}
