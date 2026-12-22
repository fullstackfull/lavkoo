<?php

namespace App\Services\Reports;

/**
 * Rows told apart by what their money is counted in, so that a total is never riyals added to dinars (owner-register decision §3.7).
 *
 * Every row carries the pair the money helpers read, `currency_code` and `currency_rate`, and so does every group, which is therefore handed to `orderMoney()` and
 * `orderCurrencyCode()` as it is: a total and its caption cannot name different money. Codes are compared trimmed and in upper case, because that is how they are
 * read when they are printed. The rate is part of the key as it was recorded: one currency at two rates is printed in two currencies and is two groups.
 */
final class RowsByCurrency
{
    /**
     * The groups in the order they are printed: the recorded currencies first, by code, and the rows that record none last. No row at all is one group that names
     * no currency, so a paper with nothing to add prints a zero and not nothing.
     *
     * @param iterable<object|array<string, mixed>> $rows
     *
     * @return list<array{currency_code: ?string, currency_rate: float|int|string|null, rows: list<object|array<string, mixed>>}>
     */
    public static function groupsOf(iterable $rows): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $code = strtoupper(trim((string) data_get($row, 'currency_code')));
            $rate = data_get($row, 'currency_rate');
            $key = $code === '' ? '2|' : '1|' . $code . '|' . (is_numeric($rate) ? (string) (float) $rate : '');

            $groups[$key] ??= ['currency_code' => $code === '' ? null : $code, 'currency_rate' => $rate, 'rows' => []];
            $groups[$key]['rows'][] = $row;
        }

        ksort($groups, SORT_STRING);

        return array_values($groups) ?: [['currency_code' => null, 'currency_rate' => null, 'rows' => []]];
    }
}
