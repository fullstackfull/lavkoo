<?php

namespace App\Http\Requests\API\v3;

use App\Traits\ResponseHandler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Contracts\Validation\Validator;

class SellerRegistrationRequest extends FormRequest
{
    use ResponseHandler;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {   $maxFileSize = getFileUploadMaxSize(unit: 'kb');
        return [
            'email' => 'required|email|unique:sellers,email',
            'shop_address' => 'required',
            'f_name' => 'required',
            'l_name' => 'required',
            'shop_name' => 'required',
            'phone' => 'required|unique:sellers,phone',
            'password' => 'required|min:8',
            'image' => getRulesStringForImageValidation(
                rules: ['required'],
                skipMimes: ['.svg', '.gif'],
                maxSize: $maxFileSize,
                isDisallowed: true),
            'logo' =>  getRulesStringForImageValidation(
                rules: ['required'],
                skipMimes: ['.svg', '.gif'],
                maxSize: $maxFileSize,
                isDisallowed: true
            ),
            'banner' => getRulesStringForImageValidation(
                rules: ['required'],
                skipMimes: ['.svg'],
                maxSize: $maxFileSize,
                isDisallowed: true
            ),
            'bottom_banner' => getRulesStringForImageValidation(
                rules: ['nullable'],
                skipMimes: ['.svg'],
                maxSize: $maxFileSize,
                isDisallowed: true
            ),
            'tin_certificate' => 'nullable|mimes:pdf,doc,docx,jpg|max:' . $maxFileSize,
            'tax_identification_number' => 'nullable|string',
            'tin_expire_date' => 'nullable|date|after_or_equal:today',

        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => translate('email_is_required'),
            'email.unique' => translate('This_email_is_already_registered.'),
            'phone.unique' => translate('This_phone_number_is_already_registered.'),
            'password.min' => translate('Password_must_be_at_least_8_characters.'),

            'image.required' => translate('profile_image_is_required'),
            'image.mimes' => translate('The_profile_image_must_be_a_file_of_type:_') . getFileUploadFormats(skip: ['.svg', '.gif'], asMessage: true),
            'image.max' => translate('The_profile_image_may_not_be_greater_than_') . getFileUploadMaxSize() . ' MB.',

            'logo.required' => translate('shop_logo_is_required'),
            'logo.mimes' => translate('The_logo_must_be_a_file_of_type:_') . getFileUploadFormats(skip: ['.svg', '.gif'], asMessage: true),
            'logo.max' => translate('The_logo_may_not_be_greater_than_') . getFileUploadMaxSize() . ' MB.',

            'banner.required' => translate('Shop_banner_is_required.'),
            'banner.mimes' => translate('The_banner_must_be_a_file_of_type:_') . getFileUploadFormats(skip: ['.svg'], asMessage: true),
            'banner.max' => translate('The_banner_may_not_be_greater_than_') . getFileUploadMaxSize() . ' MB.',

            'bottom_banner.mimes' => translate('The_bottom_banner_must_be_a_file_of_type:_') . getFileUploadFormats(skip: ['.svg'], asMessage: true),
            'bottom_banner.max' => translate('The_bottom_banner_may_not_be_greater_than_') . getFileUploadMaxSize() . ' MB.',

            'tin_expire_date.after_or_equal' => translate('TIN_expiry_date_must_be_today_or_later.'),
            'tin_certificate.mimes' => translate('The_tin_certificate_must_be_a_file_of_type:_') . getFileUploadFormats(skip: ['.png', '.gif', '.svg'], asMessage: true) . getFileUploadFormats(type: 'file', skip: ['.txt'], asMessage: 'true'),
            'tin_certificate.max' => translate('The_tin_certificate_may_not_be_greater_than_') . getFileUploadMaxSize() . ' MB.',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            response()->json([
                'message' => $this->errorProcessor($validator)
            ], 403)
        );
    }
}
