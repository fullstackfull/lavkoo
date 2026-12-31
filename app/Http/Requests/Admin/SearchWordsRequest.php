<?php

namespace App\Http\Requests\Admin;

use App\Services\Analytics\AnalyticsPermissionService;
use Illuminate\Foundation\Http\FormRequest;

class SearchWordsRequest extends FormRequest
{
    public function authorize(AnalyticsPermissionService $permissions): bool
    {
        return $permissions->can(AnalyticsPermissionService::SETTINGS);
    }

    public function rules(): array
    {
        return [
            'equal_words' => 'nullable|string|max:30000',
            'same' => 'nullable|array|max:50',
            'same.*.word' => 'required|string|max:191',
            'same.*.as' => 'nullable|string|max:191',
            'forgives_a_letter' => 'nullable|boolean',
        ];
    }
}
