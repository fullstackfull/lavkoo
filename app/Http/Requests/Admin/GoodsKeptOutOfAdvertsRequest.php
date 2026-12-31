<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GoodsKeptOutOfAdvertsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'categories' => ['nullable', 'array', 'max:2000'],
            'categories.*' => ['integer', 'exists:categories,id'],
            'products' => ['nullable', 'string', 'max:5000', 'regex:/^[\d\s,،]*$/u'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['products.regex' => translate('write_only_the_numbers_of_the_products_with_a_comma_between_them')];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $unknown = array_diff($this->productIds(), Product::query()->withoutGlobalScopes()->whereIn('id', $this->productIds())->pluck('id')->all());
            if ($validator->errors()->isEmpty() && $unknown !== []) {
                $validator->errors()->add('products', translate('there_is_no_product_with_this_number') . ': ' . implode(', ', $unknown));
            }
        });
    }

    /** @return array{categories: list<int>, products: list<int>} */
    public function kept(): array
    {
        return ['categories' => array_values(array_map(intval(...), (array) $this->input('categories', []))), 'products' => $this->productIds()];
    }

    /** @return list<int> */
    private function productIds(): array
    {
        $typed = $this->input('products');

        return is_string($typed) ? array_values(array_unique(array_map(intval(...), preg_split('/[^\d]+/', $typed, flags: PREG_SPLIT_NO_EMPTY) ?: []))) : [];
    }
}
