<?php

namespace App\Http\Requests\Admin;

use App\Services\Odoo\Taxes\Who\TaxAnswers;
use App\Services\Odoo\Taxes\Who\TaxShops;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Who pays the tax of a channel, with its parts when it is split, or of the goods of sellers. */
class OdooTaxAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(TaxShops $shops): array
    {
        $day = ['begins_on' => ['required', 'date_format:Y-m-d'], 'because' => ['nullable', 'string', 'max:500']];
        if (!$this->isAboutAChannel()) {
            return $day + [
                'answer' => ['required', Rule::in([...TaxAnswers::DEBTORS, TaxAnswers::AS_THE_REST])],
                'storefront' => ['nullable', Rule::in($shops->shopsOf((string) $this->input('country')))],
                'seller_id' => ['nullable', 'integer', 'min:0', Rule::when((int) $this->input('seller_id') > 0, [Rule::exists('sellers', 'id')])],
            ];
        }
        $answers = in_array($this->input('channel'), TaxAnswers::OWN_CHANNELS, true) ? array_values(array_diff(TaxAnswers::COLLECTORS, [TaxAnswers::BY_THE_CHANNEL])) : TaxAnswers::COLLECTORS;

        return $day + [
            'channel' => ['required', 'string', 'max:24', 'regex:/^[a-z0-9_-]+$/'],
            'answer' => ['required', Rule::in($answers)],
            'parts' => ['array:' . implode(',', TaxAnswers::SALE_KINDS)],
            'parts.*' => ['nullable', Rule::in(array_diff($answers, [TaxAnswers::SPLIT]))],
        ];
    }

    private function isAboutAChannel(): bool
    {
        return $this->routeIs('admin.accounting.odoo.taxes.who.channel');
    }
}
