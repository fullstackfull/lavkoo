<?php

namespace App\Http\Requests\API\v3;


use App\Enums\GlobalConstant;
use App\Rules\DisallowedExtension;
use App\Traits\ResponseHandler;
use App\Utils\Helpers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DigitalProductFileUploadAfterSell extends FormRequest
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
            'order_id' => 'required',
            'digital_file_after_sell' => [
                'required',
                'file',
                new DisallowedExtension(),
                'max:' . getFileUploadMaxSize(unit: 'kb'),
                'mimes:jpg,jpeg,png,gif,zip,pdf',

            ],
        ];

    }

    public function messages(): array
    {
        return [
            'order_id.required' => translate('Order_ID_is_required'),
            'digital_file_after_sell.required' => translate('The_digital_file_is_required'),
            'digital_file_after_sell.mimes' => translate('The_digital_file_format_is_not_supported._Allowed_formats:_jpg,_jpeg,_png,_gif,_zip,_pdf.'),
        ];
    }


    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new HttpResponseException(response()->json(['errors' => $this->errorProcessor($validator)]));
    }
}
