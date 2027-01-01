<?php

namespace App\Http\Requests\Admin\Odoo;

use App\Enums\Expenses\ExpenseCategory;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Services\Odoo\Expenses\ExpenseContracts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $amount = ['string', 'max:24', 'regex:/^\d+(\.\d+)?$/'];

        return [
            'name' => ['required', 'string', 'max:191'],
            'country' => ['required', Rule::in(app(ExpenseAccess::class)->countriesOf(admin: $this->user('admin')))],
            'category' => ['required', Rule::enum(ExpenseCategory::class)->except([ExpenseCategory::Payroll])],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'party_name' => ['nullable', 'string', 'max:191', 'required_without:supplier_id'],
            'currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'net' => ['required', ...$amount],
            'tax_recoverable' => ['nullable', 'string', 'max:24', 'regex:/^\d+(\.\d+)?$/'],
            'tax_not_recoverable' => ['nullable', 'string', 'max:24', 'regex:/^\d+(\.\d+)?$/'],
            'every' => ['required', Rule::in(ExpenseContracts::EVERY)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after:starts_on'],
            'days_to_pay' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }
}
