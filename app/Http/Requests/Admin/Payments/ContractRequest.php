<?php

namespace App\Http\Requests\Admin\Payments;

use App\Services\Payments\Panel\Data\ContractFacts;
use Illuminate\Foundation\Http\FormRequest;

/** What a contract says, written on an account that stands. */
class ContractRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return RulesOfAContract::rules();
    }

    public function contract(): ContractFacts
    {
        return ContractFacts::fromForm(form: $this->validated('contract') ?? []);
    }
}
