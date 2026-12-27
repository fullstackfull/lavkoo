<?php

namespace App\Http\Requests\API\v3;

use App\Http\Requests\Concerns\AsksForAPeriod;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Marketplace\ShopInTheGrant;
use App\Utils\Helpers;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SellerFiguresRequest extends FormRequest
{
    use AsksForAPeriod;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->rulesOfThePeriod();
    }

    public function period(ShopInTheGrant $shop): DashboardPeriod
    {
        return $this->periodAskedFor(shop: $shop);
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 422));
    }
}
