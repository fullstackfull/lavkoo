<?php

namespace App\Rules;

use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An amount has no more decimals than the currency it is typed in (d:614).
 *
 * 10.005 is an amount of dinars and not of riyals. A figure finer than its currency's smallest coin is sent back with the reason, because a column
 * would round it without a word and a limit that was rounded is not the one its author typed. It reads numbers only: a rule before it says so.
 */
final class NoFinerThanItsCurrency implements ValidationRule
{
    public function __construct(private readonly string $currencyCode)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $amount = BigDecimal::of((string) $value);
        $decimals = app(StorefrontCurrency::class)->decimalsOf($this->currencyCode);

        if (!$amount->isEqualTo($amount->toScale($decimals, RoundingMode::DOWN))) {
            $fail(strtr((string) translate('an_amount_in_this_currency_has_no_more_decimals_than_its_smallest_coin'), [
                ':currency' => $this->currencyCode,
                ':decimals' => $decimals,
            ]));
        }
    }
}
