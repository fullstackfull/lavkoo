<?php

namespace App\Http\Requests\API\v1;

use App\Models\WithdrawalMethod;
use App\Rules\OneAccountPerEmail;
use App\Rules\OneAccountPerPhone;
use App\Services\Identity\ProofBeforeAWeightyChange;
use App\Services\Platform\PasswordPolicy;
use App\Traits\ResponseHandler;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProfileApiRequest extends FormRequest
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
        $userId = $this->user()->id;

        return [
            'f_name' => ['required', 'string', 'max:255'],
            'l_name' => ['required', 'string', 'max:255'],
            'phone' => [
                'required',
                'string',
                Rule::unique('users', 'phone')->ignore($userId),
                new OneAccountPerPhone(exceptAccountId: $userId, message: 'Phone_already_exists'),
            ],
            'email' => [
                'nullable',
                'email',
                Rule::unique('users', 'email')->ignore($userId),
                new OneAccountPerEmail(exceptAccountId: $userId, message: 'Email_already_exists'),
            ],
            'password' => app(PasswordPolicy::class)->rules(required: false),
            'image' => getRulesStringForImageValidation(
                rules: ['nullable','image'],
                skipMimes: ['.svg','.gif'],
                maxSize: getFileUploadMaxSize(unit: 'kb'),
                isDisallowed: true
            )
        ];
    }

    public function messages(): array
    {
        return [
            'f_name.required' => translate('first_name_is_required'),
            'l_name.required' => translate('last_name_is_required'),
            'phone.required' => translate('phone_is_required'),
            'phone.unique' => translate('Phone_already_exists'),
            'email.email' => translate('Invalid_email_format'),
            'email.unique' => translate('Email_already_exists'),
            'password.min' => app(PasswordPolicy::class)->sentence(),
            'image.image' => translate('Invalid_image_file'),
            'image.max' => translate('Image_size_must_not_exceed') . ' ' . getFileUploadMaxSize() . ' MB.',
            'image.mimes' => translate('Invalid_image_format_type_must_be') . getFileUploadFormats(skip: ['.svg','.gif'], asMessage: true),
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $proof = app(ProofBeforeAWeightyChange::class);
            if ($validator->errors()->isEmpty() && $proof->isMissing(customer: $this->user(), request: $this)) {
                throw new HttpResponseException(response()->json(['errors' => $proof->answerFor(person: $this->user())['errors']], 403));
            }
        }];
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
