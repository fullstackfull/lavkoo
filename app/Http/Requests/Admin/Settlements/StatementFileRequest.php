<?php

namespace App\Http\Requests\Admin\Settlements;

use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Payments\GatewayStatementFile;
use Illuminate\Foundation\Http\FormRequest;

/** The file of a statement, with what stands on the paper beside it. */
class StatementFileRequest extends FormRequest
{
    public const FIELDS = ['number', 'date', 'label', 'label_more', 'label_last', 'order', 'package', 'item', 'sku', 'total', 'debit', 'credit', 'tax_inside', 'currency', 'payout', 'payable', 'from', 'until', 'paid_on', 'fulfilled_by', 'funded_by',
        'sale', 'refund', 'commission', 'instalment', 'fee_tax', 'dispute', 'held', 'collected', 'shipping', 'collection', 'return_handling', 'fulfilment', 'channel_discount',
        'refund_fee', 'dispute_fee', 'transfer_fee', 'conversion_fee', 'adjustment', 'original_currency', 'original_amount', 'provider_rate'];

    public function authorize(ChannelMoney $switches): bool
    {
        abort_unless($switches->keepsStatements(), 404);

        return true;
    }

    public function rules(): array
    {
        $money = ['nullable', 'numeric', 'decimal:0,3', 'min:-99999999999', 'max:99999999999'];

        return [
            'sheet' => [$this->routeIs('*.preview') ? 'required' : 'nullable', 'file', 'mimes:csv,txt,xlsx', 'max:' . GatewayStatementFile::MOST_KILOBYTES],
            'number' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'payable' => $money,
            'payout' => ['nullable', 'string', 'max:191'],
            'paid_on' => ['nullable', 'date_format:Y-m-d'],
            'names' => ['nullable', 'array:' . implode(',', self::FIELDS)],
            'names.*' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, mixed> */
    public function told(): array
    {
        return array_diff_key($this->validated(), ['sheet' => null]);
    }
}
