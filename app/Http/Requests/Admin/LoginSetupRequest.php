<?php

namespace App\Http\Requests\Admin;

use App\Enums\GlobalConstant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @property string $type
 * @property string $url
 */
class LoginSetupRequest extends FormRequest
{
    protected $stopOnFirstFailure = true;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(GlobalConstant::ADMIN_PANEL_LOGIN_URL_KEYS)],
            // One path segment, because that is all the route can serve: `Route::get('{loginUrl}')` under the `login` prefix matches a
            // single segment, so a stored value carrying a slash makes its own login page unreachable rather than moving it.
            'url' => ['required', 'string', 'max:255', 'regex:/^[^\/\\\\\s]+$/u'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => translate('The_type_is_required'),
            'url.required' => translate('The_url_is_required'),
        ];
    }

}
