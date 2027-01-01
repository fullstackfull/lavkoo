<?php

namespace App\Services\Payments\Kashier;

use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Local\ProviderReply;
use Brick\Math\BigDecimal;

/** Kashier writes amounts in pounds with a point; the engine counts them in hundredths. */
final class KashierMoney
{
    public const PLACES = 2;

    public const CURRENCIES = ['EGP', 'USD', 'GBP', 'EUR'];

    /** @throws AmountNotExact */
    public static function of(string $amount, string $currency): ExactAmount
    {
        return in_array(strtoupper($currency), self::CURRENCIES, true)
            ? ExactAmount::of(amount: $amount, currency: $currency, places: self::PLACES)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    /** As it is signed and as a JSON number is written: 100 and 99.5, never 100.00. */
    public static function text(ExactAmount $amount): string
    {
        return (string) BigDecimal::ofUnscaledValue($amount->units, self::PLACES)->strippedOfTrailingZeros();
    }

    /** The same amount as a number, null where this server would write it with other digits than the ones that were signed. */
    public static function number(ExactAmount $amount): int|float|null
    {
        $number = json_decode(self::text(amount: $amount));

        return json_encode($number) === self::text(amount: $amount) ? $number : null;
    }

    /** What an answer says in hundredths, null where it says nothing or something that is no amount. */
    public static function unitsIn(ProviderReply $said, string $path): ?int
    {
        $text = $said->text($path);

        if (preg_match('/^\d{1,15}(\.\d+)?$/D', $text) !== 1) {
            return null;
        }

        try {
            return ExactAmount::of(amount: $text, currency: '', places: self::PLACES)->units;
        } catch (AmountNotExact) {
            return null;
        }
    }
}
