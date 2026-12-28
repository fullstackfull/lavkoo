<?php

namespace App\Services\Wallet;

use Carbon\Carbon;

/** The days a customer asks the movements of his wallet or his points for, as the page sends them: "d/m/Y - d/m/Y". */
final class DaysOfALedger
{
    /** @return array{Carbon, Carbon}|null the first moment and the last, or null where the text names no two days */
    public static function between(mixed $asked): ?array
    {
        $days = is_string($asked) ? explode(' - ', $asked) : [];

        if (count($days) !== 2) {
            return null;
        }

        [$from, $until] = array_map(self::day(...), $days);

        return $from && $until ? [min($from, $until)->startOfDay(), max($from, $until)->endOfDay()] : null;
    }

    private static function day(string $written): ?Carbon
    {
        if (!preg_match('~^\s*(\d{1,2})/(\d{1,2})/(\d{4})\s*$~', $written, $part) || !checkdate((int) $part[2], (int) $part[1], (int) $part[3])) {
            return null;
        }

        return Carbon::create((int) $part[3], (int) $part[2], (int) $part[1]);
    }
}
