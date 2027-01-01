<?php

namespace App\Http\Requests\Admin\Address;

use App\Enums\Address\AddressAbility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Every switch stands in the form with a hidden 0 before it, so a switch that is not sent is refused and never read as "off". */
class AddressAbilityRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return collect(AddressAbility::cases())
            ->mapWithKeys(static fn (AddressAbility $ability): array => [$ability->value => ['required', Rule::in(['0', '1', 0, 1])]])
            ->all();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return collect(AddressAbility::cases())
            ->mapWithKeys(static fn (AddressAbility $ability): array => [$ability->value => translate($ability->value)])
            ->all();
    }
}
