<?php

namespace App\Http\Requests\Admin\Dashboard;

use App\Contracts\Repositories\SalesFiguresRepositoryInterface;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Reports\ReportWindow;
use App\Services\Storefront\ProductCountry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class DashboardPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period' => ['nullable', Rule::in(DashboardPeriod::TYPES)],
            'from' => ['nullable', 'required_if:period,' . ReportWindow::CUSTOM, 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_if:period,' . ReportWindow::CUSTOM, 'date_format:Y-m-d'],
            'storefront' => ['nullable', Rule::in(ProductCountry::options())],
        ];
    }

    public function period(): DashboardPeriod
    {
        $type = $this->validated('period') ?? ReportWindow::THIS_MONTH;

        return new DashboardPeriod(
            type: $type,
            window: $type === DashboardPeriod::EVERYTHING
                ? ReportWindow::since(first: app(SalesFiguresRepositoryInterface::class)->getMomentOfTheFirstOrder() ?? Carbon::today())
                : ReportWindow::make(type: $type, from: $this->validated('from'), to: $this->validated('to')),
            market: $this->validated('storefront'),
        );
    }
}
