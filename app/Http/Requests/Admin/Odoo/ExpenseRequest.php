<?php

namespace App\Http\Requests\Admin\Odoo;

use App\Enums\Expenses\ExpenseCategory;
use App\Enums\Expenses\ExpenseDocument;
use App\Enums\Expenses\ExpenseNature;
use App\Enums\Expenses\ShareKind;
use App\Models\ShopExpense;
use App\Services\Odoo\Expenses\ExpenseAccess;
use App\Services\Odoo\Expenses\ExpensePapers;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** The form of an expense, on the page, on a phone and from the app. Whether an amount fits its currency and the parts fit the whole is asked where they are worked out. */
class ExpenseRequest extends FormRequest
{
    private const SHORT = ['branch', 'department', 'payment_source', 'journal', 'account', 'cost_centre', 'project', 'channel', 'rate_source'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::ofAnExpense(countries: app(ExpenseAccess::class)->countriesOf(admin: $this->user('admin'))) + self::ofPapers();
    }

    /** @return array<string, mixed> */
    public static function ofAnExpense(array $countries): array
    {
        $amount = ['nullable', 'string', 'max:24', 'regex:/^\d+(\.\d+)?$/'];
        $day = ['nullable', 'date_format:Y-m-d'];

        return [
            'country' => ['required', Rule::in($countries)],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'nature' => ['nullable', Rule::enum(ExpenseNature::class)],
            'document_type' => ['nullable', Rule::enum(ExpenseDocument::class)],
            'paid_by' => ['nullable', Rule::in([ShopExpense::PAID_BY_THE_COMPANY, ShopExpense::PAID_BY_AN_EMPLOYEE])],
            'employee_id' => ['nullable', 'integer', 'required_if:paid_by,' . ShopExpense::PAID_BY_AN_EMPLOYEE],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'party_name' => ['nullable', 'string', 'max:191', 'required_without:supplier_id'],
            'document_number' => ['nullable', 'string', 'max:120'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'served_on' => $day,
            'due_on' => $day,
            'period_start' => [...$day, 'required_with:period_end'],
            'period_end' => [...$day, 'after_or_equal:period_start'],
            'description' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:1000'],
            'currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'net' => ['required', ...array_slice($amount, 1)],
            'discount' => $amount,
            'tax_recoverable' => $amount,
            'tax_not_recoverable' => $amount,
            'rate' => $amount,
            'rate_on' => $day,
            'campaign' => ['nullable', 'string', 'max:120'],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'cost_invoice_id' => ['nullable', 'integer', Rule::exists('operational_cost_invoices', 'id')],
            'shipment_reference' => ['nullable', 'string', 'max:120'],
            'settlement_reference' => ['nullable', 'string', 'max:120'],
            'lines' => ['nullable', 'array', 'max:100'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.quantity' => $amount,
            'lines.*.unit_price' => $amount,
            'shares' => ['nullable', 'array', 'max:100'],
            'shares.*.kind' => ['nullable', Rule::enum(ShareKind::class)],
            'shares.*.country' => ['nullable', 'string', 'max:8'],
            'shares.*.target' => ['nullable', 'string', 'max:120'],
            'shares.*.percent' => $amount,
            'shares.*.amount' => $amount,
        ] + array_fill_keys(self::SHORT, ['nullable', 'string', 'max:60']);
    }

    /** @return array<string, mixed> */
    public static function ofPapers(): array
    {
        return [
            'papers' => ['nullable', 'array', 'max:10'],
            'papers.*' => ['file', 'max:' . ExpensePapers::LARGEST_KILOBYTES, 'mimetypes:' . implode(',', array_keys(ExpensePapers::TYPES))],
            'paper_kind' => ['nullable', Rule::in(ExpensePapers::KINDS)],
        ];
    }

    /** @return array<string, mixed> */
    public function typed(): array
    {
        $typed = $this->safe()->except(['papers', 'paper_kind']);
        // The form offers a few empty rows; what nobody filled in was not typed.
        $isTyped = static fn (array $row): bool => array_filter(array_diff_key($row, ['kind' => true]), filled(...)) !== [];
        foreach (['lines', 'shares'] as $rows) {
            $typed[$rows] = array_values(array_filter($typed[$rows] ?? [], $isTyped));
        }

        return $typed;
    }

    /** @return list<UploadedFile> */
    public function papers(): array
    {
        return array_values(array_filter((array) $this->file('papers')));
    }
}
