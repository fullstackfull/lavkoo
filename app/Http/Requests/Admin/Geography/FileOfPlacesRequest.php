<?php

namespace App\Http\Requests\Admin\Geography;

use App\Enums\Geography\PlaceLevel;
use App\Services\Geography\Uploads\ColumnsOfAFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the columns of a file mean, and where the file is from. */
class FileOfPlacesRequest extends FormRequest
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
            'level' => ['required', Rule::in(array_diff(PlaceLevel::codes(), [PlaceLevel::Country->value]))],
            'source' => ['required', 'string', 'max:120'],
            'licence' => ['required', 'string', 'max:80'],
            'url' => ['nullable', 'url:http,https', 'max:255'],
            'may_be_passed_on' => ['nullable', 'boolean'],
            'map' => ['required', 'array'],
            'map.*' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['country' => translate('country'), 'level' => translate('level_of_a_place'), 'source' => translate('where_the_file_is_from'), 'licence' => translate('licence'), 'url' => translate('address_of_the_source')];
    }

    /** @return array{country: string, level: string, source: string, licence: string, url: string|null, may_be_passed_on: bool} */
    public function said(): array
    {
        return [
            'country' => $this->validated('country'), 'level' => $this->validated('level'), 'source' => trim($this->validated('source')), 'licence' => trim($this->validated('licence')),
            'url' => $this->validated('url'), 'may_be_passed_on' => $this->boolean('may_be_passed_on'),
        ];
    }

    /** @return array<string, string> */
    public function map(): array
    {
        return array_filter(array_intersect_key($this->validated('map'), array_flip(ColumnsOfAFile::ALL)), static fn (?string $head): bool => $head !== null && $head !== '');
    }
}
