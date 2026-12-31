<?php

namespace App\Http\Requests\Admin;

use App\Models\ProductFact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductFactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'names' => ['required', 'array'],
            'names.*' => ['nullable', 'string', 'max:120'],
            'kind' => [Rule::requiredIf(!$this->route('fact')), Rule::in([ProductFact::WORDS, ProductFact::CHOICES])],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', Rule::exists('categories', 'id')->where('position', 0)],
            'place' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'choices' => ['nullable', 'array', 'max:200'],
            'choices.*' => ['array'],
            'choices.*.*' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (array_filter((array) $this->input('names'), filled(...)) === []) {
                    $validator->errors()->add('names', translate('write_its_name'));
                }
            },
        ];
    }
}
