<?php

namespace App\Http\Requests\Admin;

use App\Services\Geography\Carriers\PlacesOfAFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the columns of a shipping company's file mean, and whether it is the whole of its list. */
class CarrierPlacesFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'map' => ['required', 'array'],
            'map.*' => ['nullable', 'string', 'max:200'],
            'level' => ['required', Rule::in(PlacesOfAFile::levelsOffered())],
            'is_whole' => ['nullable', 'boolean'],
            'cities' => ['nullable', 'integer', 'min:1', 'max:' . (int) config('geography.upload.max_rows')],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['level' => translate('level_of_a_place'), 'cities' => translate('places_cities_the_company_declares')];
    }

    /** @return array<string, string> */
    public function map(): array
    {
        return array_filter(array_intersect_key($this->validated('map'), array_flip(PlacesOfAFile::COLUMNS)), static fn (?string $head): bool => $head !== null && $head !== '');
    }
}
