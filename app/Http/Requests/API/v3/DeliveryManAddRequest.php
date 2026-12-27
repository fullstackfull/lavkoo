<?php

namespace App\Http\Requests\API\v3;

use App\Http\Requests\Request;
use App\Models\DeliveryMan;
use App\Traits\ResponseHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class DeliveryManAddRequest extends Request
{
    use ResponseHandler;

    public function authorize(): bool
    {
        return true;
    }

    /** The panel keeps the code with its plus and a courier signs in with it; the seller app has sent it without. */
    protected function prepareForValidation(): void
    {
        $this->merge(['country_code' => DeliveryMan::countryCodeWithItsPlus($this->input('country_code'))]);
    }

    public function rules(): array
    {
        return [
            'f_name' => 'required',
            'l_name' => 'required',
            'phone' => ['required', Rule::unique('delivery_men', 'phone')->where('country_code', $this->input('country_code'))],
            'email' => 'required|email|unique:delivery_men,email',
            'country_code' => 'required',
            'password' => 'required|same:confirm_password|min:8',
            'identity_image.*' => getRulesStringForImageValidation(
                rules: ['nullable'],
                skipMimes: ['.svg'],
                maxSize: getFileUploadMaxSize(unit: 'kb'),
                isDisallowed: true
            ),

        ];
    }

    public function messages(): array
    {
        return [
            'f_name.required' => translate('first_name_is_required'),
            'l_name.required' => translate('last_name_is_required'),
            'phone.unique' => translate('This_phone_number_is_already_taken'),
            'identity_image.*.mimes' => translate('The_image_must_be_a_file_of_type:'). getFileUploadFormats(skip: ['.svg'], asMessage: true),
            'identity_image.*.max'   => translate('The image must not exceed '). getFileUploadMaxSize() . ' MB.',

        ];
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new HttpResponseException(
            response()->json([
                'errors' => $this->errorProcessor($validator)
            ], 403)
        );
    }
}
