<?php

namespace App\Casts;

use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A buy-now-pay-later amount read at the decimals the currency BESIDE IT actually has (D2-09, C-15).
 *
 * The fourth of this application's money casts and, unlike the three before it, **it has no switch**. The others each answer to a decision
 * about changing what an existing path already does: `PaymentAmountInItsCurrency` to
 * `gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit`, `RefundAmountInItsCurrency` to
 * `gcc.refunds.gateway_refunds_in_the_currencys_minor_unit`. Moving one of those moves money on a path that has been taking it for years in
 * two places, so each waits for the owner.
 *
 * There is no such path here. Nothing has ever taken a buy-now-pay-later payment on this platform, so there is no two-decimal behaviour to
 * preserve and no reading to be approved -- and starting a NEW money path at two places, in a programme whose Kuwaiti, Bahraini and Omani
 * markets have three (ISO 4217), would be writing the defect `PaymentAmountInItsCurrency`'s own comment describes and then asking for a
 * switch to escape it. So the decimals come straight from {@see StorefrontCurrency::decimalsOf()}, which reads
 * `gcc.storefronts.currency.decimals` -- the one place in this application that says how many places a currency has -- and this cast decides
 * nothing of its own.
 *
 * **The currency column is a parameter** because an attempt holds amounts against two currencies: what was requested beside
 * `requested_currency`, and what was authorised, captured and refunded beside `authorised_currency`. A row naming no currency yet is handed
 * to {@see StorefrontCurrency::decimalsOf()} as it is, which answers its own default for a currency it was never told about -- the same
 * answer every other reader of an unknown currency gets, decided there and not here.
 *
 * **Exact decimal rather than `number_format((float) $value, ...)`**, for the reason the sibling gives: these figures are COMPARED with what
 * a provider says it authorised and captured, not printed. A float of a three-decimal dinar amount is not the amount.
 *
 * Only reading is formatted. Writing passes the value through untouched, because a service that has computed a remaining capturable balance
 * must be able to store it without this rounding it first, and because an attempt's currency may not be assigned when its amount is.
 */
final class BnplAmountInItsCurrency implements CastsAttributes
{
    public function __construct(private readonly string $currencyColumn)
    {
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $places = app(StorefrontCurrency::class)->decimalsOf((string) ($attributes[$this->currencyColumn] ?? ''));

        return (string) BigDecimal::of((string) $value)->toScale($places, RoundingMode::HALF_UP);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value;
    }
}
