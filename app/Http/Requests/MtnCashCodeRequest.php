<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class MtnCashCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->routeIs('mtn-cash.code.confirm')
            ? ['otp' => ['required', 'string', 'regex:/^\d{6}$/D']]
            : ['phone' => ['required', 'string', 'max:30']];
    }

    /** The page reads `status` and `message`. */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'status' => false,
            'message' => translate($this->routeIs('mtn-cash.code.confirm') ? 'the_code_has_6_figures' : 'write_an_mtn_number_that_begins_with_09'),
        ], 422));
    }
}
