<?php

namespace App\Http\Requests\Concerns;

use App\Contracts\Repositories\SalesFiguresRepositoryInterface;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Marketplace\ShopInTheGrant;
use App\Services\Reports\ReportWindow;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** The period of a dashboard, asked for in the same words by the panel and by the phone of a shop. */
trait AsksForAPeriod
{
    /** @return array<string, list<mixed>> */
    private function rulesOfThePeriod(): array
    {
        return [
            'period' => ['nullable', Rule::in(DashboardPeriod::TYPES)],
            'from' => ['nullable', 'required_if:period,' . ReportWindow::CUSTOM, 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_if:period,' . ReportWindow::CUSTOM, 'date_format:Y-m-d'],
        ];
    }

    private function periodAskedFor(?string $market = null, ?ShopInTheGrant $shop = null): DashboardPeriod
    {
        $type = $this->validated('period') ?? ReportWindow::THIS_MONTH;

        return new DashboardPeriod(
            type: $type,
            window: $type === DashboardPeriod::EVERYTHING
                ? ReportWindow::since(first: app(SalesFiguresRepositoryInterface::class)->getMomentOfTheFirstOrder(shop: $shop) ?? Carbon::today())
                : ReportWindow::make(type: $type, from: $this->validated('from'), to: $this->validated('to')),
            market: $market,
            shop: $shop,
        );
    }
}
