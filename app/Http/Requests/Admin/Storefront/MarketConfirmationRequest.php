<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Services\Storefront\StorefrontDecisionRecord;
use App\Services\Storefront\StorefrontTaxApproval;
use Illuminate\Validation\Rule;

/** Who outside the platform confirmed something for a market, on which day and where it is written: a way to pay, a shipping method, its tax, its legal texts. */
class MarketConfirmationRequest extends StorefrontDefaultRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $text = ['required', 'string', 'max:' . StorefrontDecisionRecord::MAXIMUM_TEXT_LENGTH];

        return [
            'confirmed_by' => $text,
            'reference' => $text,
            'confirmed_on' => [$this->routeIs('admin.storefronts.markets.tax.approve') ? 'nullable' : 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'shipping_method_id' => ['nullable', 'integer'],
            'decision' => ['nullable', 'string', Rule::in(StorefrontTaxApproval::DECISIONS)],
            'text_hashes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return list<string> */
    public function textHashes(): array
    {
        return preg_split('/[\s,]+/', (string) $this->input('text_hashes'), flags: PREG_SPLIT_NO_EMPTY);
    }
}
