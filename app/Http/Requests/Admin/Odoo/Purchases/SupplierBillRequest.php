<?php

namespace App\Http\Requests\Admin\Odoo\Purchases;

use App\Http\Controllers\Admin\OperationalCosts\DecimalRules;
use App\Services\DirectSupply\SupplierBills;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A bill or a credit note of a supplier: typed by hand, pasted, or read from the sheet it came in. */
class SupplierBillRequest extends FormRequest
{
    /** What of a line says something; its kind alone does not, because one is always chosen. */
    private const SAYS_SOMETHING = ['description', 'sku', 'external_reference', 'unit_price', 'discount', 'amount', 'tax_amount'];

    private const MOST_KILOBYTES = 10240;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => is_string($this->input('currency')) ? strtoupper(trim($this->input('currency'))) : null,
            'items' => array_values(array_filter((array) $this->input('items', []), static fn ($line): bool => is_array($line) && array_filter(array_intersect_key($line, array_flip(self::SAYS_SOMETHING)), filled(...)) !== [])),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in([SupplierBills::BILL, SupplierBills::CREDIT_NOTE])],
            'supplier_id' => ['required', 'integer'],
            'legal_entity_id' => ['nullable', 'integer', Rule::exists('legal_entities', 'id')],
            'corrects_invoice_id' => ['nullable', 'integer'],
            'invoice_number' => ['required', 'string', 'max:120'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:invoice_date'],
            'currency' => ['required', 'regex:/^[A-Z]{3}\z/'],
            'tax_state' => ['required', Rule::in(SupplierBills::TAX_STATES)],
            'total' => DecimalRules::amount(),
            'notes' => ['nullable', 'string', 'max:2000'],
            'pasted_lines' => ['nullable', 'string', 'max:200000'],
            'paper' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,csv,txt', 'extensions:pdf,jpg,jpeg,png,csv', 'max:' . self::MOST_KILOBYTES],
            'items' => ['nullable', 'array', 'max:200'],
            'items.*.kind' => ['required', Rule::in([SupplierBills::GOODS, SupplierBills::SHIPPING, SupplierBills::FEE])],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.sku' => ['nullable', 'string', 'max:120'],
            'items.*.external_reference' => ['nullable', 'string', 'max:191'],
            'items.*.quantity' => DecimalRules::amount(),
            'items.*.unit_price' => DecimalRules::amount(),
            'items.*.discount' => DecimalRules::amount(),
            'items.*.amount' => DecimalRules::amount(),
            'items.*.tax_amount' => DecimalRules::amount(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['supplier_id' => translate('supplier'), 'invoice_number' => translate('invoice_number'), 'invoice_date' => translate('Invoice_Date'), 'due_on' => translate('pay_until'), 'currency' => translate('Currency'), 'paper' => translate('file_of_the_bill'),
            'items.*.quantity' => translate('quantity'), 'items.*.unit_price' => translate('unit_price'), 'items.*.discount' => translate('discount'), 'items.*.amount' => translate('amount'), 'items.*.tax_amount' => translate('tax')];
    }

    /** @return list<array<string, string|null>> */
    public function typedLines(): array
    {
        return array_values($this->validated('items') ?? []);
    }

    /** The lines that were pasted, or those of a sheet; a picture and a printed page hold none that a machine reads. */
    public function sheetText(): string
    {
        $pasted = (string) $this->validated('pasted_lines');
        $paper = $this->file('paper');

        return trim($pasted) === '' && $paper !== null && strtolower($paper->getClientOriginalExtension()) === 'csv' ? (string) file_get_contents($paper->getRealPath()) : $pasted;
    }
}
