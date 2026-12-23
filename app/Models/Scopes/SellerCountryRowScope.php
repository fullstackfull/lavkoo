<?php

namespace App\Models\Scopes;

use App\Services\Marketplace\AccountsPerMarket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A row that names a market is not there for a person of the shop who does not hold it (K-V2): neither listed nor found by its number. One that names none is
 * read as it always was. It does nothing while the setting is off, for a shop with no grant, for an administrator or for a job.
 */
final class SellerCountryRowScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (!AccountsPerMarket::isOn()) {
            return;
        }

        $held = app(AccountsPerMarket::class)->countriesHeld();

        if ($held === null || !AccountsPerMarket::areToldApartIn($model->getTable())) {
            return;
        }

        $country = $model->qualifyColumn(AccountsPerMarket::COLUMN);
        $builder->where(static fn (Builder $row): Builder => $row->whereNull($country)->orWhereIn($country, $held));
    }
}
