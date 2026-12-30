<?php

namespace App\Services\Payments;

use Illuminate\Support\Arr;

/**
 * Reads the settlement lines out of the file a gateway gives its merchant.
 *
 * The file is an ordinary CSV with a header row naming at least a reference, an amount and a currency. Providers spell those differently, so a few names
 * are accepted for each; a header that names none of them is refused rather than parsed by position, because reading a column of amounts as a column of
 * references would produce a report full of confident nonsense. For the same reason an amount that cannot be told is handed on as not read
 * ({@see FiguresOfAStatement}), and never as nothing.
 */
final class GatewayStatementFile
{
    /** The column names each field is accepted under, lower-cased and with spaces and hyphens read as underscores. */
    public const COLUMNS = [
        'reference' => ['reference', 'transaction_id', 'transaction', 'txn_id', 'id', 'gateway_reference'],
        'amount' => ['amount', self::IN_THE_SMALLEST_COIN, 'total', 'gross', 'paid_amount', 'settlement_amount'],
        'currency' => ['currency', 'currency_code', 'iso_currency'],
    ];

    /** A settlement file is a few thousand lines; anything far larger is not the file the operator meant to give. */
    public const MOST_KILOBYTES = 5 * 1024;

    /** The one accepted column whose figures are not whole units of the currency. */
    private const IN_THE_SMALLEST_COIN = 'amount_cents';

    /** What a spreadsheet of any country puts between two columns. */
    private const BETWEEN_COLUMNS = [',', ';', "\t", '|'];

    /** A title, the name of the merchant and the period may stand above the names of the columns. */
    private const LINES_ABOVE_THE_HEADER = 20;

    /**
     * @return list<array{reference: string, amount: string|null, currency: string, line: int, written: string}>|null `amount` is null where the figure that is
     *     written is no number, or could be two; the whole is null when no line names the columns, or the file cannot be opened
     */
    public static function read(string $file): ?array
    {
        $text = file_get_contents($file);
        $handle = fopen('php://temp', 'r+b');
        if ($text === false || $handle === false) {
            return null;
        }

        try {
            fwrite($handle, self::inUtf8(text: $text));
            unset($text);
            rewind($handle);
            $header = self::headerIn(handle: $handle);
            if ($header === null) {
                return null;
            }

            $lines = [];
            $number = $header['line'];
            while (($row = fgetcsv($handle, separator: $header['between'], escape: '')) !== false) {
                $number++;
                if (array_filter($row, static fn (?string $cell): bool => trim((string) $cell) !== '') !== []) {
                    $lines[] = self::lineOf(row: $row, columns: $header['columns'], number: $number);
                }
            }
        } finally {
            fclose($handle);
        }

        $figures = new FiguresOfAStatement(lines: $lines);
        $isInTheSmallestCoin = $header['columns']['amount'][1] === self::IN_THE_SMALLEST_COIN;
        foreach ($lines as $index => $line) {
            $lines[$index]['amount'] = $isInTheSmallestCoin
                ? self::fromTheSmallestCoin(count: $figures->countOf(written: $line['written'], currency: $line['currency']), currency: $line['currency'])
                : $figures->amountOf(written: $line['written'], currency: $line['currency']);
        }

        return $lines;
    }

    /** A spreadsheet saves "Unicode text" in two bytes a letter, with a mark at the start or without one, and an old one in the letters of Western Europe. */
    private static function inUtf8(string $text): string
    {
        $start = substr($text, 0, 200);
        $encoding = match (true) {
            str_starts_with($start, "\xFF\xFE") => 'UTF-16LE',
            str_starts_with($start, "\xFE\xFF") => 'UTF-16BE',
            preg_match('/^(?:[^\x00]\x00){4}/', $start) === 1 => 'UTF-16LE',
            preg_match('/^(?:\x00[^\x00]){4}/', $start) === 1 => 'UTF-16BE',
            !mb_check_encoding($text, 'UTF-8') => 'Windows-1252',
            default => null,
        };

        return $encoding === null ? $text : (string) mb_convert_encoding($text, 'UTF-8', $encoding);
    }

    /**
     * The line that names the columns, and what stands between them. The file is left standing behind it.
     *
     * @param resource $handle
     * @return array{line: int, between: string, columns: array{reference: array{int, string}, amount: array{int, string}, currency: array{int, string}}}|null
     */
    private static function headerIn($handle): ?array
    {
        for ($number = 1; $number <= self::LINES_ABOVE_THE_HEADER && ($line = fgets($handle)) !== false; $number++) {
            foreach (self::BETWEEN_COLUMNS as $between) {
                $columns = self::columnsIn(header: str_getcsv($line, separator: $between, escape: ''));
                if ($columns !== null) {
                    return ['line' => $number, 'between' => $between, 'columns' => $columns];
                }
            }
        }

        return null;
    }

    /**
     * @param list<string|null> $row
     * @param array{reference: array{int, string}, amount: array{int, string}, currency: array{int, string}} $columns
     * @return array{reference: string, amount: null, currency: string, line: int, written: string}
     */
    private static function lineOf(array $row, array $columns, int $number): array
    {
        $at = static fn (string $field): string => self::cell(written: (string) ($row[$columns[$field][0]] ?? ''));

        return ['reference' => $at('reference'), 'amount' => null, 'currency' => strtoupper($at('currency')), 'line' => $number, 'written' => $at('amount')];
    }

    /** A number that must stay text is written as ="12" or with an apostrophe before it. */
    private static function cell(string $written): string
    {
        return (string) preg_replace(['/^="(.*)"$/s', "/^'/"], ['$1', ''], trim($written, " \t\n\r\0\x0B\u{FEFF}"));
    }

    private static function fromTheSmallestCoin(?string $count, string $currency): ?string
    {
        return $count === null ? null : (string) ($count / 10 ** CurrencyMinorUnit::places($currency));
    }

    /**
     * @param list<string|null> $header
     * @return array{reference: array{int, string}, amount: array{int, string}, currency: array{int, string}}|null where each field stands and under which name
     */
    private static function columnsIn(array $header): ?array
    {
        $at = [];
        foreach ($header as $index => $name) {
            // A spreadsheet writes a mark before the first name.
            $at[strtolower(str_replace([' ', '-'], '_', self::cell(written: (string) $name)))] = $index;
        }

        $columns = [];
        foreach (self::COLUMNS as $field => $names) {
            $known = Arr::first($names, static fn (string $name): bool => array_key_exists($name, $at));
            if ($known === null) {
                return null;
            }
            $columns[$field] = [$at[$known], $known];
        }

        return $columns;
    }
}
