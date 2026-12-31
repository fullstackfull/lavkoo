<?php

namespace App\Services\Payments;

/**
 * Reads the settlement lines out of the file a gateway gives its merchant.
 *
 * {@see StatementSheet} finds the columns, which name at least a reference, an amount and a currency. An amount that cannot be told is handed on as not
 * read ({@see FiguresOfAStatement}), and never as nothing.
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

    /**
     * @return list<array{reference: string, amount: string|null, currency: string, line: int, written: string}>|null `amount` is null where the figure that is
     *     written is no number, or could be two; the whole is null when no line names the columns, or the file cannot be opened
     */
    public static function read(string $file): ?array
    {
        $sheet = StatementSheet::read(file: $file, columns: self::COLUMNS);
        if ($sheet === null) {
            return null;
        }

        $lines = array_map(static fn (array $line): array => [
            'reference' => $line['reference'], 'amount' => null, 'currency' => strtoupper($line['currency']), 'line' => $line['line'], 'written' => $line['amount'],
        ], $sheet['lines']);
        $figures = new FiguresOfAStatement(lines: $lines);
        $isInTheSmallestCoin = $sheet['names']['amount'] === self::IN_THE_SMALLEST_COIN;
        foreach ($lines as $index => $line) {
            $lines[$index]['amount'] = $isInTheSmallestCoin
                ? self::fromTheSmallestCoin(count: $figures->countOf(written: $line['written'], currency: $line['currency']), currency: $line['currency'])
                : $figures->amountOf(written: $line['written'], currency: $line['currency']);
        }

        return $lines;
    }

    private static function fromTheSmallestCoin(?string $count, string $currency): ?string
    {
        return $count === null ? null : (string) ($count / 10 ** CurrencyMinorUnit::places($currency));
    }
}
