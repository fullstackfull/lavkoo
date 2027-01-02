<?php

namespace App\Services\Payments;

use DateTimeInterface;
use Illuminate\Support\Arr;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Reads the rows under the names of the columns out of a sheet another company sends: a CSV as a spreadsheet of any country writes it, or an Excel file.
 *
 * Companies spell the names differently, so a few are accepted for each column. A sheet that does not name what is needed is refused rather than parsed by
 * position, because reading a column of amounts as a column of references would produce a report full of confident nonsense.
 */
final class StatementSheet
{
    /** What a spreadsheet of any country puts between two columns. */
    private const BETWEEN_COLUMNS = [',', ';', "\t", '|'];

    /** A title, the name of the company and the period may stand above the names of the columns. */
    private const LINES_ABOVE_THE_HEADER = 20;

    private const AN_EXCEL_FILE_BEGINS_WITH = "PK\x03\x04";

    /**
     * @param array<string, list<string>> $columns the names each field is accepted under, as {@see nameOf()} writes them
     * @param list<string>|null $needed the fields without which the sheet is refused; null for all of them
     * @return array{names: array<string, string>, lines: list<array<string, string|int>>}|null each line has the text of every field ('' where the sheet has no
     *     such column) and its number under `line`; null when no row names the columns, or the file cannot be opened
     */
    public static function read(string $file, array $columns, ?array $needed = null): ?array
    {
        $needed ??= array_keys($columns);
        $text = file_get_contents($file);
        if ($text === false) {
            return null;
        }

        return str_starts_with($text, self::AN_EXCEL_FILE_BEGINS_WITH)
            ? self::under(rows: self::rowsOfExcel(file: $file), columns: $columns, needed: $needed)
            : self::readText(text: self::inUtf8(text: $text), columns: $columns, needed: $needed);
    }

    /** @return list<list<string|null>> the first rows as they stand, for a person who has to say which column is which */
    public static function firstRows(string $file, int $most = self::LINES_ABOVE_THE_HEADER): array
    {
        $text = file_get_contents($file);
        if ($text === false) {
            return [];
        }
        if (str_starts_with($text, self::AN_EXCEL_FILE_BEGINS_WITH)) {
            return self::firstOf(rows: self::rowsOfExcel(file: $file), most: $most);
        }

        $handle = fopen('php://temp', 'r+b');
        fwrite($handle, self::inUtf8(text: $text));
        $widest = [];
        foreach (self::BETWEEN_COLUMNS as $between) {
            rewind($handle);
            $rows = self::firstOf(rows: self::rowsOfText(handle: $handle, between: $between), most: $most);
            if (max([0, ...array_map(count(...), $rows)]) > max([0, ...array_map(count(...), $widest)])) {
                $widest = $rows;
            }
        }
        fclose($handle);

        return $widest;
    }

    /**
     * @param iterable<int, list<string|null>> $rows
     * @return list<list<string|null>>
     */
    private static function firstOf(iterable $rows, int $most): array
    {
        $first = [];
        foreach ($rows as $row) {
            $first[] = $row;
            if (count($first) === $most) {
                break;
            }
        }

        return $first;
    }

    /** How a name is compared: lower-cased, with spaces and hyphens read as underscores. */
    public static function nameOf(string $written): string
    {
        return mb_strtolower(str_replace([' ', '-'], '_', self::cell(written: $written)));
    }

    /** @return array{names: array<string, string>, lines: list<array<string, string|int>>}|null */
    private static function readText(string $text, array $columns, array $needed): ?array
    {
        $handle = fopen('php://temp', 'r+b');
        if ($handle === false) {
            return null;
        }

        try {
            fwrite($handle, $text);
            foreach (self::BETWEEN_COLUMNS as $between) {
                rewind($handle);
                $found = self::under(rows: self::rowsOfText(handle: $handle, between: $between), columns: $columns, needed: $needed);
                if ($found !== null) {
                    return $found;
                }
            }
        } finally {
            fclose($handle);
        }

        return null;
    }

    /**
     * @param iterable<int, list<string|null>> $rows
     * @return array{names: array<string, string>, lines: list<array<string, string|int>>}|null
     */
    private static function under(iterable $rows, array $columns, array $needed): ?array
    {
        $at = null;
        $lines = [];
        $number = 0;
        foreach ($rows as $row) {
            $number++;
            if ($at === null) {
                $at = self::columnsIn(header: $row, columns: $columns, needed: $needed);
                if ($at === null && $number >= self::LINES_ABOVE_THE_HEADER) {
                    return null;
                }
            } elseif (array_filter($row, static fn (?string $cell): bool => trim((string) $cell) !== '') !== []) {
                $lines[] = array_map(static fn (?array $column): string => $column === null ? '' : self::cell(written: (string) ($row[$column[0]] ?? '')), $at) + ['line' => $number];
            }
        }

        return $at === null ? null : ['names' => array_map(static fn (?array $column): string => $column[1] ?? '', $at), 'lines' => $lines];
    }

    /**
     * @param resource $handle
     * @return iterable<int, list<string|null>>
     */
    private static function rowsOfText($handle, string $between): iterable
    {
        while (($row = fgetcsv($handle, separator: $between, escape: '')) !== false) {
            yield $row;
        }
    }

    /** @return iterable<int, list<string|null>> the rows of the first sheet */
    private static function rowsOfExcel(string $file): iterable
    {
        $reader = new Reader();
        try {
            $reader->open($file);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    yield array_map(self::textOf(...), $row->toArray());
                }

                break;
            }
        } catch (OpenSpoutException) {
            return;
        } finally {
            $reader->close();
        }
    }

    private static function textOf(mixed $cell): ?string
    {
        return match (true) {
            $cell instanceof DateTimeInterface => $cell->format('Y-m-d'),
            is_float($cell) => rtrim(rtrim(sprintf('%.6F', $cell), '0'), '.'),
            is_scalar($cell) => (string) $cell,
            default => null,
        };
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

        $text = $encoding === null ? $text : (string) mb_convert_encoding($text, 'UTF-8', $encoding);

        // Left there, the mark stands before the quote of the first name, which is then no quoted cell.
        return preg_replace('/^\x{FEFF}/u', '', $text) ?? $text;
    }

    /** A number that must stay text is written as ="12" or with an apostrophe before it. */
    private static function cell(string $written): string
    {
        return (string) preg_replace(['/^="(.*)"$/s', "/^'/"], ['$1', ''], trim($written, " \t\n\r\0\x0B\u{FEFF}"));
    }

    /**
     * @param list<string|null> $header
     * @return array<string, array{int, string}|null>|null where each field stands and under which name
     */
    private static function columnsIn(array $header, array $columns, array $needed): ?array
    {
        $at = [];
        foreach ($header as $index => $name) {
            $at[self::nameOf(written: (string) $name)] = $index;
        }

        $found = [];
        foreach ($columns as $field => $names) {
            $known = Arr::first($names, static fn (string $name): bool => array_key_exists($name, $at));
            if ($known === null && in_array($field, $needed, true)) {
                return null;
            }
            $found[$field] = $known === null ? null : [$at[$known], $known];
        }

        return $found;
    }
}
