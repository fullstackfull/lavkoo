<?php

namespace App\Http\Requests\Member;

use App\Http\Requests\Admin\Profiles\ProfileRequest;
use App\Services\Profiles\Members\MemberPrincipal;
use App\Services\Profiles\ProfileForm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The words and pictures a member sends, under the rules of the panel. Whatever else is in the request is not read. */
class OwnPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, ValidationRule|array|string> */
    public function rules(): array
    {
        $member = MemberPrincipal::of($this);

        // A picture may be sent alone; a name is asked for where words are.
        return ($member->may('words') && $this->has('words') ? ProfileRequest::rulesOfTheWords(isNamed: $member->profile->shop_id === null) + ['words' => ['array:' . implode(',', ProfileForm::languages())]] : [])
            + ($member->may('pictures') ? ProfileRequest::rulesOfThePictures() : []);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['words.*.name.required' => translate('write_your_name')];
    }
}
