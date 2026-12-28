<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SocialMediaUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', Rule::unique('social_medias', 'name')->ignore($this['id'])],
            'link' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('The_name_field_is_required'),
            'name.unique' => translate('name_already_used'),
            'link.required' => translate('the_link_field_is_required'),
        ];
    }
}
