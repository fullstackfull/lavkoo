<?php

namespace App\Http\Requests\Admin;

use App\Services\CourierCash\CashOfCouriers;
use App\Services\CourierCash\CourierStatements;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Payments\GatewayStatementFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The sheet of a courier, with what stands on the paper beside it. */
class CourierStatementRequest extends FormRequest
{
    public function authorize(CashOfCouriers $cash): bool
    {
        abort_unless($cash->isOn(), 404);

        return true;
    }

    public function rules(CashOfCouriers $cash): array
    {
        return [
            'courier' => ['required', 'string', Rule::in(array_keys($cash->couriers()))],
            'number' => ['required', 'string', 'max:100'],
            'currency' => ['required', 'string', 'alpha', 'size:3'],
            'paid_on' => ['nullable', 'date'],
            'paid_out' => ['nullable', 'numeric', 'decimal:0,3', 'min:-99999999999', 'max:99999999999'],
            'note' => ['nullable', 'string', 'max:500'],
            'names' => ['nullable', 'array:' . implode(',', array_keys(CourierStatements::COLUMNS))],
            'names.*' => ['nullable', 'string', 'max:100'],
            'sheet' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:' . GatewayStatementFile::MOST_KILOBYTES],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['currency' => CurrencyCode::canonical((string) $this->input('currency'))]);
    }
}
