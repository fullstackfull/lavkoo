<?php

namespace App\Http\Requests\Admin\Address;

use App\Models\AddressPlaceProposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MissingPlaceDecisionRequest extends FormRequest
{
    use TranslatesValidationMessages;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['status' => ['required', 'string', Rule::in(AddressPlaceProposal::STATUSES)]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['status' => translate('status')];
    }
}
