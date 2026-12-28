<?php

namespace App\Services\Shipping;

/**
 * How long a way of sending takes, read out of the words its duration was written in ("2 to 4 days", "من يومين إلى ٤ أيام", "24 hours"), so that a list can draw a
 * road as long as the parcel is on it. The words themselves stay what the customer reads; a duration that names no number has no length.
 */
final readonly class DaysOnTheRoad
{
    private const UNITS = [
        '/hour|\bhrs?\b|ساع/iu' => 1 / 24,
        '/week|أسبوع|اسبوع|أسابيع|اسابيع/iu' => 7,
        '/month|شهر|أشهر|اشهر|شهور/iu' => 30,
    ];

    private function __construct(public float $earliest, public float $latest)
    {
    }

    public static function readFrom(?string $duration): ?self
    {
        $written = strtr((string) $duration, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), array_map('strval', range(0, 9))));

        if (preg_match_all('/\d+(?:[.,]\d+)?/', $written, $found) === 0) {
            return null;
        }

        $numbers = array_map(static fn (string $number): float => (float) str_replace(',', '.', $number), $found[0]);
        $days = self::daysOfItsUnit(written: $written);
        $latest = max($numbers) * $days;

        return $latest > 0 ? new self(earliest: min($numbers) * $days, latest: $latest) : null;
    }

    private static function daysOfItsUnit(string $written): float
    {
        foreach (self::UNITS as $name => $days) {
            if (preg_match($name, $written) === 1) {
                return $days;
            }
        }

        return 1;
    }
}
