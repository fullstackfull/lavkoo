<?php

namespace App\Services\Odoo\Expenses;

use App\Models\Admin;
use App\Services\OperationalCosts\Reports\ProfitFilters;
use App\Services\OperationalCosts\Reports\ProfitReportBuilder;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Staff\StaffCountryScope;
use Carbon\CarbonImmutable;

/**
 * What the running costs leave of the profit of the sales. The profit of the sales is the one the cost module works out; nothing of it is worked out again here.
 *
 * That profit knows no company, so it is laid beside the costs of all companies and only for whoever may see them all. It is called final only when every sale has its
 * costs, every expense its rate and nothing waits or may be counted twice.
 */
final readonly class ExpenseProfit
{
    public function __construct(
        private ProfitReportBuilder $sales,
        private ExpenseSums $sums,
        private ExpenseMoney $money,
        private FxConverter $rates,
        private ExpenseSettings $settings,
        private StaffCountryScope $countries,
    ) {
    }

    public function isFor(Admin $admin): bool
    {
        return $this->settings->isOn(switch: ExpenseSettings::PROFIT) && $this->countries->countriesHeldBy(admin: $admin) === null;
    }

    /** @return array{currency: string, revenue: Money|null, before: Money|null, costs: Money, after: Money|null, open_questions: list<string>} */
    public function of(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $report = $this->sales->build(filters: new ProfitFilters(from: $from, to: $to->endOfDay()), dimension: ProfitReportBuilder::DIMENSION_ORDER);
        $totals = $this->sales->table(report: $report, dimension: ProfitReportBuilder::DIMENSION_ORDER)->totals;
        $currency = $this->rates->baseCurrency();
        $costs = Money::zero();
        $open = [];
        foreach (ExpenseAccess::companies() as $country) {
            $sum = $this->sums->of(country: $country, from: $from, to: $to);
            // What is in the cost of the sales already, or may be, is not taken off a second time.
            $own = $sum['cost']->minus($sum['unclear']);
            $converted = $this->rates->convert(amount: $own, from: $sum['currency'], to: $currency);
            if ($converted === null && !$own->isZero()) {
                $open[] = 'expense_profit_no_rate';
            }
            $costs = $costs->plus($converted['amount'] ?? 0);
            array_push($open, ...array_keys(array_filter([
                'expense_profit_costs_wait' => $sum['waiting_count'] > 0,
                'expense_profit_no_rate' => $sum['unknown_rate'] > 0,
                'expense_profit_costs_may_count_twice' => $sum['unclear_count'] > 0,
                'expense_profit_costs_undivided' => !$sum['undivided']->isZero(),
            ])));
        }
        if ($totals->missingCosts > 0 || $report->uncostedSales() > 0 || $totals->incompleteActual > 0) {
            $open[] = 'expense_profit_sales_lack_costs';
        }
        if ($report->truncated) {
            $open[] = 'expense_profit_too_many_sales';
        }
        $before = $totals->estimatedProfit();
        if ($before === null) {
            $open[] = 'expense_profit_sales_lack_costs';
        }
        $decimals = $this->money->decimalsOf(currency: $currency);

        return [
            'currency' => $currency,
            'revenue' => $totals->revenueKnown() ? $totals->revenue : null,
            'before' => $before,
            'costs' => $costs->round($decimals),
            'after' => $before?->minus($costs->round($decimals)),
            'open_questions' => array_values(array_unique($open)),
        ];
    }
}
