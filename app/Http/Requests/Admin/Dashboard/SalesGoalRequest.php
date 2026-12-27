<?php

namespace App\Http\Requests\Admin\Dashboard;

use App\Services\Storefront\ProductCountry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalesGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'storefront' => ['required', Rule::in(ProductCountry::options())],
            'goal' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'storefront.*' => translate('choose_one_of_your_markets'),
            'goal.*' => translate('the_goal_is_an_amount_of_money_or_nothing_to_take_it_away'),
        ];
    }
}
