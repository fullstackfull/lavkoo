<?php

namespace App\Models\Scopes;

use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * The settings rows of one shop (A1-10): a customer is served the rows of the storefront they are in, and an employee kept to some markets works with the
 * rows of those. A row that names no market is the default storefront's, which is the rule of {@see StorefrontMarketRows} and is not said again here.
 *
 * Everybody else -- an unrestricted employee, a queue, a command -- reads every row, as they always did, and nothing at all is narrowed on a platform that has
 * one shop.
 */
class OneMarketsSettingsRowScope implements Scope
{
    /** @param bool $ofACountry the row names a country and not a shop in it: its company's money is one, whichever of its shops is asked */
    public function __construct(private readonly bool $ofACountry = false)
    {
    }

    public function apply(Builder $builder, Model $model): void
    {
        $markets = $this->marketsInForce();

        if ($markets !== null) {
            $markets = $this->ofACountry ? array_values(array_unique(array_map(StorefrontCountry::of(...), $markets))) : $markets;
            app(StorefrontMarketRows::class)->narrowToCountries($builder, $model->getTable(), $markets);
        }
    }

    /** @return list<string>|null */
    protected function marketsInForce(): ?array
    {
        $storefront = StorefrontCatalog::storefront();

        return $storefront !== null ? [$storefront] : app(StaffCountryScope::class)->countriesOf(auth('admin')->user());
    }
}
