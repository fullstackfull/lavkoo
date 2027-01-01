<?php

namespace App\Http\Controllers\Admin\Odoo\Expenses;

use App\Enums\Expenses\ExpenseAbility;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Services\Odoo\Expenses\ExpenseFilters;
use App\Services\Odoo\Expenses\ExpenseProfit;
use App\Services\Odoo\Expenses\ExpenseSums;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseReportController extends ExpensePagesController
{
    public function index(Request $request, ExpenseAccess $access, ExpenseSums $sums, ExpenseProfit $profit): View
    {
        $this->mustBeAbleTo(ability: ExpenseAbility::ReadAll);
        $countries = $access->countriesOf(admin: $this->admin());
        abort_if($countries === [], 403);
        $filters = ExpenseFilters::fromRequest(request: $request);
        $country = in_array($filters->country, $countries, true) ? $filters->country : $countries[0];
        $from = $filters->from ?? CarbonImmutable::today()->startOfMonth();
        $to = $filters->to !== null && $filters->to->greaterThanOrEqualTo($from) ? $filters->to : $from->endOfMonth()->startOfDay();

        return view('admin-views.odoo.expenses.report', [
            'countries' => $countries,
            'country' => $country,
            'from' => $from,
            'to' => $to,
            'sums' => $sums->of(country: $country, from: $from, to: $to),
            'budgets' => $sums->budgets(country: $country, month: $from),
            'profit' => $profit->isFor(admin: $this->admin()) ? $profit->of(from: $from, to: $to) : null,
        ]);
    }
}
