<?php

namespace App\Http\Requests\Admin\Settlements;

use App\Services\Odoo\Channels\Bank\BankReader;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Payments\GatewayStatementFile;
use Illuminate\Foundation\Http\FormRequest;

/** The lines a bank gives of one account, and the days they cover. */
class BankFileRequest extends FormRequest
{
    public function authorize(ChannelMoney $switches): bool
    {
        abort_unless($switches->readsTheBank(), 404);

        return true;
    }

    public function rules(): array
    {
        return [
            'sheet' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:' . GatewayStatementFile::MOST_KILOBYTES],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
            'names' => ['nullable', 'array:' . implode(',', array_keys(BankReader::COLUMNS))],
            'names.*' => ['nullable', 'string', 'max:100'],
        ];
    }
}
