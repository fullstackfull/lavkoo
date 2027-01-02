<?php

namespace App\Http\Requests\Admin\Settlements;

use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\Statements\StatementReader;
use App\Services\Odoo\Channels\Statements\StatementTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Somebody who sends the shop statements. */
class SourceRequest extends FormRequest
{
    public function authorize(ChannelMoney $switches): bool
    {
        abort_unless($switches->keepsStatements(), 404);

        return true;
    }

    public function rules(StatementTemplates $templates, ChannelMoney $switches): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'template' => ['required', 'string', Rule::in(array_keys($templates->toChooseFrom()))],
            'account_id' => ['nullable', 'integer'],
            'storefront_country' => ['nullable', Rule::requiredIf($this->isNotFilled('account_id')), 'string', Rule::in($switches->countriesToChooseFrom())],
            'currency' => ['required', 'string', 'alpha', 'size:3'],
            'bank_account_id' => ['nullable', 'integer'],
            'days_to_arrive' => ['nullable', 'integer', 'between:0,120'],
            'costs_are_written' => ['nullable', Rule::in([StatementReader::COSTS_ABOVE_NOUGHT, StatementReader::COSTS_BELOW_NOUGHT])],
        ];
    }
}
