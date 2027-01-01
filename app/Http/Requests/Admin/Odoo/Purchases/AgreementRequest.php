<?php

namespace App\Http\Requests\Admin\Odoo\Purchases;

use App\Enums\DirectSupply\SupplyRole;
use App\Enums\SalesChannels\SalesChannel;
use App\Http\Controllers\Admin\OperationalCosts\DecimalRules;
use App\Services\DirectSupply\SupplyAgreements;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What was agreed with a supplier. The figures and the days are weighed again by `SupplyAgreements`, which is also what a machine would call. */
class AgreementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer'],
            'role' => ['required', Rule::enum(SupplyRole::class)],
            'commission_percent' => [$this->input('role') === SupplyRole::Mediates->value ? 'required' : 'nullable', 'numeric', 'max:100', 'regex:' . DecimalRules::PERCENT],
            'request_sent_by' => ['required', Rule::in(SupplyAgreements::SENT_BY)],
            'provider_code' => ['nullable', 'string', 'max:64', Rule::in(array_keys((array) config('fulfillment.providers', [])))],
            'sales_channel' => ['nullable', Rule::enum(SalesChannel::class)],
            'account_id' => ['nullable', 'integer', Rule::exists('sales_channel_accounts', 'id')],
            'storefront_country' => ['nullable', 'regex:/^[A-Za-z]{2}\z/'],
            'legal_entity_id' => ['nullable', 'integer', Rule::exists('legal_entities', 'id')],
            'contract_ref' => ['nullable', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['supplier_id' => translate('supplier'), 'role' => translate('what_the_shop_is_in_it'), 'commission_percent' => translate('our_commission'), 'starts_on' => translate('valid_from'), 'ends_on' => translate('valid_to')];
    }
}
