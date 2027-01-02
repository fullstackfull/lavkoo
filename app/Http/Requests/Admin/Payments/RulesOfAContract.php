<?php

namespace App\Http\Requests\Admin\Payments;

use App\Enums\Payments\PaymentChannel;
use Illuminate\Validation\Rule;

/** The form of a contract, which stands in the form of a new account and alone. What its words mean together is asked of the engine. */
final class RulesOfAContract
{
    private const AMOUNT = 'regex:/^\d{1,15}(\.\d{1,6})?$/';

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'contract' => ['nullable', 'array:contract_country,merchant_country,reference,branch,starts_on,ends_on,confirmed_by,confirmed_on,currencies,terms'],
            'contract.contract_country' => ['nullable', 'string', 'size:2'],
            'contract.merchant_country' => ['nullable', 'string', 'size:2'],
            'contract.reference' => ['nullable', 'string', 'max:191'],
            'contract.branch' => ['nullable', 'string', 'max:100'],
            'contract.starts_on' => ['nullable', 'date_format:Y-m-d'],
            'contract.ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:contract.starts_on'],
            'contract.confirmed_by' => ['nullable', 'string', 'max:120'],
            'contract.confirmed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'contract.currencies' => ['nullable', 'array'],
            'contract.currencies.*' => ['array:on,minimum,maximum'],
            'contract.currencies.*.on' => ['nullable', 'boolean'],
            'contract.currencies.*.minimum' => ['nullable', 'string', 'max:20', self::AMOUNT],
            'contract.currencies.*.maximum' => ['nullable', 'string', 'max:20', self::AMOUNT],
            'contract.terms' => ['nullable', 'array:markets,order_countries,display_currencies,channels,domains,app_ids,products,languages,silent_currencies'],
            'contract.terms.markets.*' => ['nullable', 'string', 'max:16'],
            'contract.terms.order_countries.*' => ['nullable', 'string', 'max:200'],
            'contract.terms.display_currencies.*' => ['nullable', 'string', 'size:3'],
            'contract.terms.channels.*' => ['nullable', Rule::enum(PaymentChannel::class)],
            'contract.terms.domains' => ['nullable', 'string', 'max:1000'],
            'contract.terms.app_ids' => ['nullable', 'string', 'max:1000'],
            'contract.terms.products' => ['nullable', 'string', 'max:1000'],
            'contract.terms.silent_currencies.*' => ['nullable', 'string', 'size:3'],
            'contract.terms.languages.*' => ['nullable', 'string', 'max:8'],
        ];
    }
}
