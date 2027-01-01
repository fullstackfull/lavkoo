<?php

namespace App\Http\Requests\Admin\Geography;

use App\Enums\Geography\PlaceLevel;
use App\Services\Geography\Directory\CountryForms;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CountryLevelsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'levels' => ['required', 'array:' . implode(',', array_diff(PlaceLevel::codes(), [PlaceLevel::Country->value]))],
            'levels.*.ar' => ['nullable', 'string', 'max:60'],
            'levels.*.en' => ['nullable', 'string', 'max:60'],
            'levels.*.use' => ['required', Rule::in(CountryForms::USES)],
            'levels.*.chosen' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, array{ar: string, en: string, use: string, chosen: bool}> */
    public function levels(): array
    {
        return array_map(static fn (array $level): array => ['ar' => trim((string) ($level['ar'] ?? '')), 'en' => trim((string) ($level['en'] ?? '')), 'use' => $level['use'], 'chosen' => (bool) ($level['chosen'] ?? false)], $this->validated('levels'));
    }
}
