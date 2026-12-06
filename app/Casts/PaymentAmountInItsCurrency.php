<?php

namespace App\Casts;

use App\Services\MyFatoorah\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A payment attempt's amount read in the decimals of the currency that attempt itself names (D2-V1, owner register item 21).
 *
 * **`decimal:2` does not annotate a column, it REWRITES what comes out of it**, and that is the defect this closes. The cast is
 * `BigDecimal::of($value)->toScale(2, HALF_UP)`, so a dinar payment of 10.234 stored whole in the `decimal(24,3)` column that
 * `2026_12_15_100000_carry_three_decimals_on_myfatoorah_refund_money` made room for was handed to every reader as `10.23`. Both halves of
 * the fix were undone at the last step by the model: the gateway was told `(float) $attempt->expected_amount`, and the comparison that
 * decides whether a payment is accepted was given the same truncated figure. The only path that escaped was the refund, which reads
 * `getRawOriginal()` past the cast and says in a comment that it is leaving the cast for somebody else. This is that.
 *
 * **It is the sibling of {@see RefundAmountInItsCurrency}, and a third cast rather than a parameter of it for the reason that one gives for
 * not being {@see MoneyInItsCurrency}: a different switch.** Each of the three answers to the decision that owns it --
 * `gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit` here, `gcc.refunds.gateway_refunds_in_the_currencys_minor_unit` there, and
 * nothing at all for the courier amounts, which were never two-decimal by contract. A single cast over all three would mean approving one
 * decision silently moved the others, which is the failure the switches exist to prevent. The places come from {@see Money::places()}, so
 * the switch is read in one place and the model cannot disagree with the service that wrote the row.
 *
 * **The currency column is a parameter**, because an attempt holds two amounts and two currencies: `expected_amount` beside
 * `expected_currency`, and `captured_amount` beside `captured_currency`. A row naming no currency is two places, which is
 * {@see Money::places()}'s own answer and the same answer `StorefrontCurrency` gives a currency it was never told about. Nothing here
 * decides how many places a currency has.
 *
 * **Exact decimal, not `number_format((float) $value, ...)` as the two siblings do**, and the difference is deliberate: those two produce a
 * figure for a payload and a screen, and this one produces a figure that is COMPARED with what a gateway says it took. `BigDecimal` is also
 * the expression the framework's own `decimal:` cast uses, so with the switch off the value and its type are identical to what this model
 * answered before, by construction rather than by argument.
 *
 * Only reading is formatted. Writing passes the value through untouched, exactly as `decimal:2` did: {@see Money::asStored()} is where the
 * invoice decides what the column is given, and an attempt's currency may not have been assigned yet when its amount is.
 */
final class PaymentAmountInItsCurrency implements CastsAttributes
{
    public function __construct(private readonly string $currencyColumn)
    {
    }

    /** @param array<string, mixed> $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $named = $attributes[$this->currencyColumn] ?? null;
        $places = Money::places(is_string($named) ? $named : null);

        return (string) BigDecimal::of((string) $value)->toScale($places, RoundingMode::HALF_UP);
    }

    /** @param array<string, mixed> $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        return $value;
    }
}
