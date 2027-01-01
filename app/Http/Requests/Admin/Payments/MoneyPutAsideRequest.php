<?php

namespace App\Http\Requests\Admin\Payments;

use Illuminate\Foundation\Http\FormRequest;

/** What an employee read on the gateway's own page about money that was put aside. */
class MoneyPutAsideRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'is_its_money' => ['required', 'boolean'],
            'evidence' => ['required', 'string', 'max:500'],
            'reference' => ['required_if_accepted:is_its_money', 'nullable', 'string', 'max:191'],
            'amount' => ['required_if_accepted:is_its_money', 'nullable', 'string', 'max:20', 'regex:/^\d{1,15}(\.\d{1,6})?$/'],
            'currency' => ['required_if_accepted:is_its_money', 'nullable', 'string', 'size:3'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'evidence.required' => translate('write_what_you_saw_at_the_gateway'),
            'reference.required_if_accepted' => translate('write_the_number_of_the_payment_at_the_gateway'),
            'amount.*' => translate('the_amount_is_not_the_one_of_the_order'),
            'currency.*' => translate('the_currency_is_not_the_one_of_the_order'),
        ];
    }
}
