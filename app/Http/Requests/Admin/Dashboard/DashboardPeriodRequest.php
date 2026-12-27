<?php

namespace App\Http\Requests\Admin\Dashboard;

use App\Http\Requests\Concerns\AsksForAPeriod;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Storefront\ProductCountry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardPeriodRequest extends FormRequest
{
    use AsksForAPeriod;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [...$this->rulesOfThePeriod(), 'storefront' => ['nullable', Rule::in(ProductCountry::options())]];
    }

    public function period(): DashboardPeriod
    {
        return $this->periodAskedFor(market: $this->validated('storefront'));
    }
}
