<?php

namespace App\Http\Requests\Admin;

use App\Rules\OneAccountPerEmail;
use App\Rules\OneAccountPerPhone;
use App\Services\Identity\CustomerPhone;
use App\Services\Staff\StaffCustomerVisibility;
use App\Traits\ResponseHandler;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CustomerRequest extends FormRequest
{
    use ResponseHandler;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'f_name' => 'required',
            'l_name' => 'required',
            'email' => ['required', 'email', 'unique:users', new OneAccountPerEmail(message: 'this_email_already_taken')],
            'phone' => (new OneAccountPerPhone(message: OneAccountPerPhone::ALREADY_REGISTERED))->before(['unique:users', 'min:4', 'max:20']),
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('first_name_is_required'),
            'l_name.required' => translate('last_name_is_required'),
            'email.required' => translate('email_is_required'),
            'email.email' => translate('email_must_be_valid'),
            'email.unique' => translate('this_email_already_taken'),
            'phone.required' => translate('phone_is_required'),
            'phone.max' => translate('please_ensure_your_phone_number_is_valid_and_does_not_exceed_20_characters'),
            'phone.min' => translate('phone_number_with_a_minimum_length_requirement_of_4_characters'),
        ];
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        $errors = $this->showingTheAccountThatHoldsTheNumber(errors: $this->errorProcessor($validator));

        throw new HttpResponseException(response()->json(['errors' => $errors], 422));
    }

    /**
     * Added once the errors have been translated: a customer's name is not a sentence to look up in a language file, and must not be added to one.
     *
     * @param list<array{error_code: string, message: string}> $errors
     * @return list<array{error_code: string, message: string}>
     */
    private function showingTheAccountThatHoldsTheNumber(array $errors): array
    {
        $holder = CustomerPhone::takenBy($this->input('phone'));
        $account = $holder === null ? null : app(StaffCustomerVisibility::class)->labelOf(customerId: $holder, employee: auth('admin')->user());

        if ($account === null) {
            return $errors;
        }

        return array_map(
            static fn (array $error): array => $error['error_code'] === 'phone'
                ? array_merge($error, ['message' => $error['message'] . ': ' . $account])
                : $error,
            $errors,
        );
    }
}
