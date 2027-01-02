<?php

namespace App\Http\Requests\Admin\Payments;

use Illuminate\Foundation\Http\FormRequest;

class EndAPaymentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['because' => ['required', 'string', 'max:500'], 'knowing_it_is_open' => ['nullable', 'boolean']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['because.required' => translate('write_what_you_saw_at_the_gateway')];
    }
}
