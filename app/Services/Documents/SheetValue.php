<?php

namespace App\Services\Documents;

use App\Services\Localization\NamesOfTheMonths;
use DateTime;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * What a cell of a sheet holds behind the text it was written as: an amount, a share, a number or a day, with the format that writes it back.
 *
 * Whatever does not come back letter for letter stays the text it was, and so does a long row of digits: a telephone number is no figure.
 */
final class SheetValue
{
    private const NUMBER = '-?\d{1,3}(?:,\d{3})+(?:\.\d+)?|-?\d{1,9}(?:\.\d+)?';

    /** The hands in which the pages of the sheets write a day, and whether the hour belongs to it. */
    private const DAYS = [
        'd M, Y' => false,
        'd M, y' => false,
        'd M Y' => false,
        'd F Y' => false,
        'm/d/Y' => false,
        'Y-m-d' => false,
        'Y-m-d H:i' => true,
        'd M, Y h:i A' => true,
        'd M ,Y, h:i:s A' => true,
        'd M Y, h:i:s a' => true,
        'd F Y h:i:s a' => true,
        'd F Y, h:i A' => true,
    ];

    private function __construct(public readonly int|float $value, public readonly string $format, public readonly bool $isDay = false)
    {
    }

    /** @param list<string> $currencies the codes and signs an amount may stand beside */
    public static function behind(string $written, array $currencies): ?self
    {
        return self::day(written: $written) ?? self::figure(written: $written, currencies: $currencies);
    }

    /** The day as its reader says it, for a file that cannot name a month by itself. */
    public function dayInWords(): string
    {
        return dateForItsReaders(date: Date::excelToDateTimeObject($this->value), format: str_contains($this->format, 'h:mm') ? 'j M Y g:i A' : 'j M Y');
    }

    /** @param list<string> $currencies */
    private static function figure(string $written, array $currencies): ?self
    {
        if (!preg_match('/^(?<before>[^\d-]*?)(?<number>' . self::NUMBER . ')(?<after>[^\d]*)$/u', $written, $parts)) {
            return null;
        }

        $isShare = trim($parts['after'], " \u{00A0}") === '%' && $parts['before'] === '';
        $sign = trim($parts['before'] . $parts['after'], " \u{00A0}");

        if (!$isShare && $sign !== '' && !in_array($sign, $currencies, true)) {
            return null;
        }

        $value = (float) str_replace(',', '', $parts['number']);
        $digits = self::digitsOf(number: $parts['number'], isAmount: $sign !== '');
        $format = $isShare ? $digits . $parts['after'] : self::around(digits: $digits, before: $parts['before'], after: $parts['after']);
        $read = new self(value: self::plain($isShare ? round($value / 100, 12) : $value), format: $format);

        return NumberFormat::toFormattedString($read->value, $read->format) === $written ? $read : null;
    }

    private static function digitsOf(string $number, bool $isAmount): string
    {
        $decimals = strlen((string) strrchr($number, '.'));

        return (str_contains($number, ',') || $isAmount ? '#,##0' : '0') . ($decimals > 1 ? '.' . str_repeat('0', $decimals - 1) : '');
    }

    /** The sign of a currency keeps its side of a figure below nothing as well, where a sheet would put the minus before both. */
    private static function around(string $digits, string $before, string $after): string
    {
        if ($before . $after === '') {
            return $digits;
        }

        $quoted = static fn (string $sign): string => $sign === '' ? '' : '"' . str_replace('"', '', $sign) . '"';

        return $quoted($before) . $digits . $quoted($after) . ';' . $quoted($before) . '-' . $digits . $quoted($after);
    }

    private static function plain(float $value): int|float
    {
        return floor($value) === $value ? (int) $value : $value;
    }

    private static function day(string $written): ?self
    {
        if (!preg_match('/^\d{2,4}[ -]/', $written)) {
            return null;
        }

        foreach (self::DAYS as $hand => $hasHour) {
            $day = DateTime::createFromFormat('!' . $hand, $written);

            if ($day !== false && $day->format($hand) === $written) {
                return new self(value: round((float) Date::PHPToExcel($day), 8), format: self::formatOfADay(hasHour: $hasHour), isDay: true);
            }
        }

        return null;
    }

    /** An Arabic sheet names the month in Arabic, as the country does, and a French or an Italian one in its own language, whatever the program that opens it speaks. */
    private static function formatOfADay(bool $hasHour): string
    {
        [$day, $hour] = match (getLanguageCode(country_code: getDefaultLanguage())) {
            'ar' => ['[$-' . NamesOfTheMonths::numberForASheet() . ']d mmmm yyyy', 'h:mm AM/PM'],
            'fr' => ['[$-40C]d mmm yyyy', 'hh:mm'],
            'it' => ['[$-410]d mmm yyyy', 'hh:mm'],
            default => ['d mmm yyyy', 'h:mm AM/PM'],
        };

        return $hasHour ? "{$day} {$hour}" : $day;
    }
}
