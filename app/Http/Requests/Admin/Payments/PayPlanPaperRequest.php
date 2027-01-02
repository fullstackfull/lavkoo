<?php

namespace App\Http\Requests\Admin\Payments;

use App\Services\Payments\Panel\MarketsOfTheShop;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The plan of a provider as its paper says it. Who pays the last coin and whether there are fees may stay unsaid, and are then not guessed. */
class PayPlanPaperRequest extends FormRequest
{
    private const AMOUNTS = ['fees', 'minimum', 'maximum'];

    private const AMOUNT = 'regex:/^\d{1,15}(\.\d{1,6})?$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'market' => ['required', 'string', Rule::in(array_keys(app(MarketsOfTheShop::class)->all()))],
            'product' => ['required', 'string', 'max:64'],
            'payments' => ['required', 'integer', 'between:2,60'],
            'first_share' => ['nullable', 'regex:/^\d{1,2}(\.\d{1,4})?$/', 'numeric', 'gt:0', 'lt:100'],
            'remainder' => ['nullable', 'in:first,last'],
            'gap_unit' => ['required', 'in:day,week,month'],
            'gap_count' => ['required', 'integer', 'between:1,365'],
            'fees' => ['nullable', 'string', self::AMOUNT, 'numeric', 'max:999999999999999'],
            'minimum' => ['nullable', 'string', self::AMOUNT, 'numeric', 'max:999999999999999'],
            'maximum' => ['nullable', 'string', self::AMOUNT, 'numeric', 'max:999999999999999'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
            'source' => ['required', 'string', 'max:500'],
            'terms_url' => ['nullable', 'url:https', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $places = app(MarketsOfTheShop::class)->find(market: $this->input('market'))?->places ?? 0;
            foreach (array_filter(self::AMOUNTS, $this->filled(...)) as $name) {
                if (BigDecimal::of($this->input($name))->strippedOfTrailingZeros()->getScale() > $places) {
                    $validator->errors()->add($name, translate('this_currency_has_no_coin_that_small'));
                }
            }
            if ($this->filled('minimum') && $this->filled('maximum') && BigDecimal::of($this->input('minimum'))->isGreaterThan($this->input('maximum'))) {
                $validator->errors()->add('maximum', translate('the_most_is_less_than_the_least'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function says(): array
    {
        return ['currency' => app(MarketsOfTheShop::class)->find(market: $this->validated('market'))?->currency] + collect($this->validated())->except('market')->all();
    }
}
