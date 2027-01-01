<?php

namespace App\Models\Scopes;

use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Settlements and bank lines narrowed to the countries of the signed-in employee: by the country the row names itself, or by that of the row it belongs to.
 * It does nothing where no country is bound: for whoever is not restricted, and in the queue.
 */
final class StaffCountryStatementScope implements Scope
{
    /** @param array{0: string, 1: string}|null $through the table that names the country, and the column of this row that names it */
    public function __construct(private readonly ?array $through = null)
    {
    }

    public function apply(Builder $builder, Model $model): void
    {
        $countries = app(StaffCountryScope::class)->boundCountries();
        if ($countries === null) {
            return;
        }

        $this->through === null
            ? $builder->whereIn($model->qualifyColumn('storefront_country'), $countries)
            : $builder->whereIn($model->qualifyColumn($this->through[1]), fn (QueryBuilder $owner): QueryBuilder => $owner
                ->select('id')->from($this->through[0])->whereIn('storefront_country', $countries));
    }
}
