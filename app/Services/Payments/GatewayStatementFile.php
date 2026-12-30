<?php

namespace App\Services\Payments;

use Illuminate\Support\Arr;

/**
 * Reads the settlement lines out of the file a gateway gives its merchant.
 *
 * The file is an ordinary CSV with a header row naming at least a reference, an amount and a currency. Providers spell those differently, so a few names
 * are accepted for each; a header that names none of them is refused rather than parsed by position, because reading a column of amounts as a column of
 * references would produce a report full of confident nonsense.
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
    public const MOST_KILOBYTES = 20 * 1024;

    /** The one accepted column whose figures are not whole units of the currency. */
    private const IN_THE_SMALLEST_COIN = 'amount_cents';

    /** @return list<array{reference: string, amount: string, currency: string}>|null null when the header names no usable column, or the file cannot be opened */
    public static function read(string $file): ?array
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }

        try {
            $header = fgetcsv($handle);
            $columns = self::columnsIn(header: is_array($header) ? $header : []);
            if ($columns === null) {
                return null;
            }

            $lines = [];
            while (($row = fgetcsv($handle)) !== false) {
                if ($row !== [null] && $row !== []) {
                    $lines[] = self::lineOf(row: $row, columns: $columns);
                }
            }

            return $lines;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param list<string|null> $row
     * @param array{reference: array{int, string}, amount: array{int, string}, currency: array{int, string}} $columns
     * @return array{reference: string, amount: string, currency: string}
     */
    private static function lineOf(array $row, array $columns): array
    {
        $at = static fn (string $field, string $otherwise = ''): string => trim((string) ($row[$columns[$field][0]] ?? $otherwise));
        $amount = $at('amount', '0');
        $currency = $at('currency');

        return [
            'reference' => $at('reference'),
            'amount' => $columns['amount'][1] === self::IN_THE_SMALLEST_COIN && is_numeric($amount)
                ? (string) ($amount / 10 ** CurrencyMinorUnit::places($currency))
                : $amount,
            'currency' => $currency,
        ];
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
            $at[strtolower(str_replace([' ', '-'], '_', trim((string) $name, " \t\n\r\0\x0B\u{FEFF}")))] = $index;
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
