<?php

namespace App\Http\Requests\API\v1;

use App\Traits\ResponseHandler;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/** What a customer or a shop writes about a return that is looked at again, on every surface. */
class SecondLookRequest extends FormRequest
{
    use ResponseHandler;

    private const MOST_PICTURES = 5;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'refund_request_id' => ['required', 'integer'],
            'message' => ['required', 'string', 'max:2000'],
            'images' => ['nullable', 'array', 'max:' . self::MOST_PICTURES],
            'images.*' => getRulesStringForImageValidation(rules: ['nullable'], skipMimes: ['.svg'], maxSize: getFileUploadMaxSize(unit: 'kb'), isDisallowed: true),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->is('api/*')
            ? throw new HttpResponseException(response()->json(['errors' => $this->errorProcessor($validator)], 403))
            : parent::failedValidation($validator);
    }
}
