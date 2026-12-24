<?php

namespace App\Models\Scopes;

use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Schema;

/**
 * A rider's withdrawal request, or a row of a rider's ledger, narrowed to the markets of the signed-in employee (G-14, second criterion; i:140).
 *
 * A rider belongs to no market, so the row is judged by the CURRENCY it names, which is the rule of `StaffCountryScope::coversTheMarketsOfCurrency()` that the
 * decision on the same row follows. A row that names none is in no employee's list, as its decision is refused to every one of them.
 *
 * It narrows only a request a rider's money SCREEN narrowed (`SUBJECT_RIDER_MONEY`): what moves the money runs on the real rows, and whether an employee may
 * move it is the guard's answer. So it does nothing for the apps, the queue, the vendor panel or an employee who is not restricted.
 */
final class StaffCountryRiderMoneyScope implements Scope
{
    private const CURRENCY = 'currency_code';

    public function apply(Builder $builder, Model $model): void
    {
        $currencies = app(StaffCountryScope::class)->currenciesOfRiderMoneyOfTheRequest();

        if ($currencies === null) {
            return;
        }

        $currencies === [] || !Schema::hasColumn($model->getTable(), self::CURRENCY)
            ? $builder->whereRaw('1 = 0')
            : $builder->whereIn($model->qualifyColumn(self::CURRENCY), $currencies);
    }
}
