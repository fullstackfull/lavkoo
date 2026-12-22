<?php

namespace App\Services\Payments\Bnpl;

use App\Services\Storefront\StorefrontCurrency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What one `payment_requests` row says is to be paid, as a pay-later provider is asked for it (D2-09).
 *
 * The amount at the decimals its currency actually has, as text. The column keeps twenty places and a sum of lines can fill them, while a
 * provider is asked for a figure somebody can pay -- so the figure that is asked for, the figure frozen on the attempt and the figure an
 * authorisation is compared with are all read here, once, and can not be three roundings of one payment.
 */
final readonly class BnplStoredPayment
{
    public string $amount;

    public string $currency;

    /** @param object{payment_amount: mixed, currency_code: mixed} $row the stored row, as the database gives it */
    public function __construct(object $row)
    {
        $this->currency = strtoupper(trim((string) $row->currency_code));
        $this->amount = (string) BigDecimal::of((string) $row->payment_amount)->toScale(
            app(StorefrontCurrency::class)->decimalsOf($this->currency),
            RoundingMode::HALF_UP,
        );
    }

    /** Is this still the figure an attempt was started for? */
    public function isWhatWasRequested(string $amount, string $currency): bool
    {
        return $this->currency === strtoupper($currency) && BigDecimal::of($this->amount)->isEqualTo($amount);
    }
}
