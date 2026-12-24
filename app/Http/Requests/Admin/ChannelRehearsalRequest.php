<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Switching the rehearsal of a marketplace account off is the last step before real writes, so it has to be confirmed. */
class ChannelRehearsalRequest extends FormRequest
{
    protected $errorBag = 'dry_run';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->boolean('dry_run') ? [] : ['confirm_live' => ['accepted']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['confirm_live.accepted' => translate('confirm_that_writes_may_leave_this_host')];
    }
}
