<?php

namespace App\Http\Requests\Vendor;

use Illuminate\Foundation\Http\FormRequest;

class StandingDiscountAgreementRequest extends FormRequest
{
    /** @return array<string, mixed> also asked by the seller app's own door; an agreement given beforehand has an end within a year */
    public static function whatItBinds(): array
    {
        return [
            'shop_percent_up_to' => ['required', 'numeric', 'min:1', 'max:100'],
            'discount_percent_up_to' => ['required', 'numeric', 'min:1', 'max:100'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:+1 year'],
        ];
    }

    /**
     * @param array<string, mixed> $validated
     * @return array{shop_percent_up_to: float, discount_percent_up_to: float, until: string}
     */
    public static function boundsOf(array $validated): array
    {
        return [
            'shop_percent_up_to' => round((float) $validated['shop_percent_up_to'], 2),
            'discount_percent_up_to' => round((float) $validated['discount_percent_up_to'], 2),
            'until' => $validated['until'],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::whatItBinds() + ['agree' => ['accepted']];
    }

    public function messages(): array
    {
        return ['agree.accepted' => translate('tick_the_box_to_agree')]
            + array_fill_keys(['until.after_or_equal', 'until.before_or_equal'], translate('choose_a_day_from_today_until_a_year_from_now'));
    }
}
