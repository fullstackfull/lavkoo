<?php

namespace App\Http\Requests\Admin;

use App\Services\Storefront\MarketOfASettingsRow;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeliveryCountryCodeAddRequest extends FormRequest
{
    protected $stopOnFirstFailure = true;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'country_code' => ['required', Rule::unique('delivery_country_codes', 'country_code')->where(function (Builder $codes): void {
                $markets = app(MarketOfASettingsRow::class);
                $markets->onlyOf(rows: $codes, table: 'delivery_country_codes', market: $markets->namedIn(request: $this, table: 'delivery_country_codes'));
            })],
        ];
    }

    public function messages(): array
    {
        return [
            'country_code.required' => translate('The_country_code_field_is_required'),
        ];
    }

}
