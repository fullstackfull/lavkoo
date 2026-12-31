<?php

namespace App\Http\Requests\Admin\Profiles;

use App\Models\Admin;
use App\Services\Profiles\Members\MemberPrincipal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Who is let in to look after a page, and what they may change there. */
class ProfileMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(): array
    {
        $abilities = ['abilities' => ['array'], 'abilities.*' => [Rule::in(MemberPrincipal::ABILITIES)]];
        $page = ['profile_id' => ['required', 'integer', Rule::exists('public_profiles', 'id')->whereNull('shop_id')->whereNull('seller_id')]];

        return $abilities + match ($this->route()->getActionMethod()) {
            'invite' => $page + [
                'f_name' => ['required', 'string', 'max:30'],
                'l_name' => ['required', 'string', 'max:30'],
                'email' => ['required', 'email', 'max:80', Rule::unique('sellers', 'email'), static fn (string $field, mixed $email, Closure $fail) => Admin::masterAdminUsesEmail($email) ? $fail(translate('this_address_has_an_account_already')) : null],
            ],
            'takeFromTheApplications' => $page + ['seller_id' => ['required', 'integer', Rule::exists('sellers', 'id')->where('status', 'pending')]],
            default => [],
        };
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.unique' => translate('this_address_has_an_account_already'), 'profile_id.exists' => translate('this_page_belongs_to_somebody_already')];
    }
}
