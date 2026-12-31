<?php

namespace App\Http\Requests\Member;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** What of the look is chosen. Which keys there are and what each may answer is known to the registry of the settings, which leaves out the rest. */
class OwnPageLookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(): array
    {
        return ['settings' => ['required', 'array']];
    }
}
