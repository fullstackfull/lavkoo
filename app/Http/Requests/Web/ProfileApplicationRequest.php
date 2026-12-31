<?php

namespace App\Http\Requests\Web;

use App\Services\Profiles\Members\PageApplications;
use App\Services\Profiles\SocialNetworks;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Somebody asks for a page of their own. */
class ProfileApplicationRequest extends FormRequest
{
    public function authorize(PageApplications $applications): bool
    {
        abort_unless($applications->areTaken(), 404);

        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(PageApplications $applications): array
    {
        return [
            'type_id' => ['required', 'integer', Rule::in($applications->kinds()->modelKeys())],
            'f_name' => ['required', 'string', 'max:30'],
            'l_name' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:80'],
            'says' => ['nullable', 'string', 'max:1000'],
        ] + SocialNetworks::rules();
    }
}
