<?php

namespace App\Http\Requests\Member;

use App\Services\Profiles\SocialNetworks;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The accounts of a member on social networks, under the rules of the panel. */
class OwnNetworksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(): array
    {
        $rules = SocialNetworks::rules();

        return ['networks' => ['required', ...$rules['networks']]] + $rules;
    }
}
