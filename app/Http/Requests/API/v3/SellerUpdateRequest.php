<?php

namespace App\Http\Requests\API\v3;

use App\Models\Seller;
use App\Services\Identity\ProofBeforeAWeightyChange;
use App\Traits\ResponseHandler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Contracts\Validation\Validator;

class SellerUpdateRequest extends FormRequest
{
    use ResponseHandler;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => getRulesStringForImageValidation(
                rules: ['nullable'],
                skipMimes: ['.svg', '.gif'],
                maxSize: getFileUploadMaxSize(unit: 'kb'),
                isDisallowed: true),
        ];
    }

    public function messages(): array
    {
       return [
           'image.required' => translate('profile_image_is_required'),
           'image.mimes' => translate('The_profile_image_must_be_a_file_of_type:_') . getFileUploadFormats(skip: ['.svg', '.gif'], asMessage: true),
           'image.max' => translate('The_profile_image_may_not_be_greater_than_') . getFileUploadMaxSize() . ' MB.',

       ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator): void {
            if ($this['password'] != null && app(ProofBeforeAWeightyChange::class)->isMissingForSeller(seller: Seller::query()->findOrFail($this->seller['id']), request: $this)) {
                $validator->errors()->add(ProofBeforeAWeightyChange::FIELD, ProofBeforeAWeightyChange::sentence());
            }
        }];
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
