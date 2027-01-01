<?php

namespace App\Http\Requests\Admin\Payments;

use Illuminate\Foundation\Http\FormRequest;

class CloseARefundRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['was_given_back' => ['required', 'boolean'], 'evidence' => ['required', 'string', 'max:191']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'was_given_back.required' => translate('say_whether_the_customer_got_this_money_back'),
            'evidence.required' => translate('write_what_shows_it_such_as_the_number_of_the_transfer'),
        ];
    }
}
