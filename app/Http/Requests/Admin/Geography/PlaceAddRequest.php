<?php

namespace App\Http\Requests\Admin\Geography;

use App\Enums\Geography\PlaceLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceAddRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'country' => ['required', 'string', 'regex:/^[A-Z]{2}$/'],
            'under' => ['required', 'integer', 'min:1'],
            'level' => ['required', Rule::in(array_diff(PlaceLevel::codes(), [PlaceLevel::Country->value]))],
            'name' => ['required', 'string', 'max:200'],
            'name_ar' => ['nullable', 'string', 'max:200'],
            'name_en' => ['nullable', 'string', 'max:200'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['country' => translate('country'), 'under' => translate('place_above'), 'level' => translate('level_of_a_place'), 'name' => translate('name'), 'name_ar' => translate('address_name_ar'), 'name_en' => translate('address_name_en'), 'reason' => translate('reason')];
    }
}
