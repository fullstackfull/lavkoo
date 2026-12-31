<?php

namespace App\Http\Requests\Admin;

use App\Services\Catalog\LeastMargin;
use App\Services\Catalog\LowShelves;
use App\Services\Checkout\UnitsHeldWhilePaying;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductSettingsUpdateRequest extends FormRequest
{
    protected $stopOnFirstFailure = true;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stock_limit' => 'sometimes|integer|min:0',
            LowShelves::SETTING => ['sometimes', Rule::in(LowShelves::ALL)],
            LowShelves::ADDRESS => 'sometimes|nullable|email|max:191',
            LeastMargin::SETTING => 'sometimes|nullable|numeric|min:0|max:' . LeastMargin::MOST_PERCENT,
            UnitsHeldWhilePaying::SETTING => 'sometimes|nullable|integer|min:0|max:' . UnitsHeldWhilePaying::MOST_MINUTES,
        ];
    }

    public function messages(): array
    {
        return [
            'stock_limit.integer' => translate('The_stock_limit_must_be_an_integer'),
            'stock_limit.min' => translate('The_stock_limit_must_be_at_least_0'),
        ];
    }
}
