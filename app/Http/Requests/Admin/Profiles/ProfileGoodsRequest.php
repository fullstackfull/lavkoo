<?php

namespace App\Http\Requests\Admin\Profiles;

use App\Models\Profile\ProfileCollection;
use App\Services\Profiles\ProfileGoods;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileGoodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(ProfileCollection::KINDS)],
            'is_shown' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:-9999', 'max:9999'],
            'words' => ['array'],
            'words.*.title' => ['nullable', 'string', 'max:120'],
            'words.*.intro' => ['nullable', 'string', 'max:300'],
            'products' => ['array', 'max:' . ProfileGoods::MOST_IN_A_LIST],
            'products.*.id' => ['required', 'integer'],
            'products.*.says' => ['nullable', 'string', 'max:300'],
            'products.*.step' => ['nullable', 'string', 'max:60'],
        ];
    }
}
