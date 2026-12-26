<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Services\Storefront\LifecycleActor;
use Illuminate\Foundation\Http\FormRequest;

/** The company that sells in a country, as the owner and counsel give it. */
class MarketCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> the columns of the company, by the longest text each keeps */
    public function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:191'],
            'trade_name' => ['nullable', 'string', 'max:191'],
            'tax_registration_number' => ['nullable', 'string', 'max:64'],
            'commercial_registration_number' => ['nullable', 'string', 'max:64'],
            'invoice_series_key' => ['nullable', 'required_with:invoices_numbered_from', 'regex:/^[A-Za-z0-9-]{1,16}$/'],
            'invoices_numbered_from' => ['nullable', 'date_format:Y-m-d'],
            'invoice_number_format' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function person(): string
    {
        return LifecycleActor::nameOf(auth('admin')->user());
    }
}
