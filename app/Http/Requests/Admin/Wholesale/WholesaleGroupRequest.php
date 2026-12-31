<?php

namespace App\Http\Requests\Admin\Wholesale;

use App\Services\Wholesale\WholesaleGroups;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WholesaleGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'storefront_country' => ['nullable', 'string', Rule::in(app(WholesaleGroups::class)->countriesToChoose())],
            'is_active' => ['boolean'],
            // A whole price is never taken off by a slip of the hand.
            'percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'minimum_order' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => translate('name_of_the_group'), 'percent' => translate('off_every_price_in_percent'), 'minimum_order' => translate('smallest_order')];
    }
}
