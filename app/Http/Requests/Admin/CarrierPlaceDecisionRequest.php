<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CarrierPlaceDecisionRequest extends FormRequest
{
    public const DECISIONS = ['approve', 'refuse', 'not_served', 'undo', 'name'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(self::DECISIONS)],
            'place_id' => ['required', 'integer', 'min:1'],
            'mark' => ['required_unless:decision,name', 'nullable', 'string', 'size:64'],
            'external_id' => ['required_if:decision,approve,refuse', 'nullable', 'string', 'max:191'],
            'replaces' => ['nullable', 'boolean'],
            'keeps_the_name' => ['nullable', 'boolean'],
            'name' => ['required_if:decision,name', 'nullable', 'string', 'max:191'],
        ];
    }
}
