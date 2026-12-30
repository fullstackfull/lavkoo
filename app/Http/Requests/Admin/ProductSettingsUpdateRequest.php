<?php

namespace App\Http\Requests\Admin;

use App\Services\Checkout\UnitsHeldWhilePaying;
use Illuminate\Foundation\Http\FormRequest;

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
