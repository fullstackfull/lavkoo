<?php

namespace App\Services\Payments\Local\MtnCash;

use App\Services\Payments\Engine\Data\Attempt;

/**
 * The number of the invoice an attempt has at MTN Cash, and the word that ties its code to it.
 *
 * Both are worked out from the attempt and not drawn, so an attempt has one invoice however often its button is pressed, and the invoice can be looked for
 * even where the answer to making it was lost. Fourteen digits, as the invoices of this shop always had; those begin with the year, and these never do
 * before 2050.
 */
final class MtnCashInvoice
{
    private const FIRST = 50_000_000_000_000;

    private const HOW_MANY = 50_000_000_000_000;

    public static function numberOf(Attempt $attempt): int
    {
        return self::FIRST + (int) (hexdec(substr(hash('sha256', 'mtn_cash|' . $attempt->id), 0, 13)) % self::HOW_MANY);
    }

    public static function guidOf(Attempt $attempt): string
    {
        return self::numberOf(attempt: $attempt) . '-' . substr(hash('sha256', 'mtn_cash_code|' . $attempt->id), 0, 10);
    }
}
