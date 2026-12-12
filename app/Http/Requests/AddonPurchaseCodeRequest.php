<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddonPurchaseCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:255',
            'username' => 'required|string',
            'purchase_key' => [
                'required',
                'string',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('The_name_field_is_required'),
            'name.string' => translate('The_name_must_be_a_valid_string.'),
            'name.max' => translate('The_name_may_not_be_greater_than_150_characters.'),

            'email.required' => translate('The_email_address_is_required.'),
            'email.email' => translate('Please_provide_a_valid_email_address.'),
            'email.max' => translate('The_email_may_not_be_greater_than_255_characters.'),

            'username.required' => translate('The_username_field_is_required.'),
            'username.string' => translate('The_username_must_be_a_valid_string.'),

            'purchase_key.required' => translate('The_purchase_key_is_required.'),
            'purchase_key.string' => translate('The_purchase_key_must_be_a_valid_string.'),
        ];
    }
}
