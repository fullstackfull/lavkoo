<?php

namespace App\Models\Scopes;

use App\Services\Staff\StaffCompanyScope;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Schema;

/**
 * A row that names a selling COMPANY where the rows of the neighbouring scopes name a country -- an Odoo mapping, a queued Odoo entry, an Odoo
 * reconciliation -- narrowed to the companies of the signed-in employee (G1-12).
 *
 * Which companies those are is `StaffCompanyScope`'s answer and nothing of it is restated here. A row that names none is the platform's own or one
 * nobody could tell, so it is shown only to an employee nobody restricts, and before the migration that adds the column has run that is every row:
 * a restricted employee sees none, which is what they saw while these screens were refused them whole.
 *
 * It does nothing for a request that is not narrowed, which is every request while the staff country scopes are off, every request of a master admin
 * or an unrestricted employee, and every command and job -- the runs that post, drain and reconcile read these rows untouched by it.
 */
final class StaffCountryCompanyRowScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $companies = app(StaffCompanyScope::class)->companyIds();

        if ($companies === null) {
            return;
        }

        Schema::hasColumn($model->getTable(), LegalEntityRegistry::COLUMN)
            ? $builder->whereIn($model->qualifyColumn(LegalEntityRegistry::COLUMN), $companies)
            : $builder->whereRaw('1 = 0');
    }
}
