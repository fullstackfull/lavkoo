<?php

namespace App\Services\Fulfillment\Providers\Direct;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv as CsvWriter;
use Throwable;

/**
 * Writes and reads the files that are passed by hand between the shop and a carrier, CSV or XLSX. Every cell is written as text, so that nothing a customer
 * typed in an address is worked out as a formula by whoever opens the file, and a long number keeps all of its digits.
 */
final class SheetsOfACarrier
{
    private const MOST_BYTES = 5 * 1024 * 1024;
    private const MOST_ROWS = 5000;
    private const MOST_COLUMNS = 40;

    /** @param list<string> $head @param list<list<string>> $rows */
    public static function write(string $path, array $head, array $rows): void
    {
        $isCsv = self::isCsv($path);
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        foreach ([$head, ...$rows] as $down => $cells) {
            foreach (array_values($cells) as $across => $cell) {
                // A CSV has no kinds of cells: there only a mark in front keeps a program from reading a formula.
                $sheet->setCellValueExplicit([$across + 1, $down + 1], $isCsv && preg_match('/^[=+\-@\t\r]/', $cell) === 1 ? "'" . $cell : $cell, DataType::TYPE_STRING);
            }
        }
        $writer = $isCsv ? (new CsvWriter($book))->setUseBOM(true) : IOFactory::createWriter($book, 'Xlsx');
        $writer->save($path);
        $book->disconnectWorksheets();
    }

    /**
     * @param list<string> $head the columns the file has to have, in any order
     * @return list<array<string, string>> by column
     * @throws DirectRefusal where it is no such file
     */
    public static function read(string $path, array $head): array
    {
        if (!is_file($path) || filesize($path) > self::MOST_BYTES) {
            throw DirectRefusal::because('direct_file_is_too_large');
        }
        $before = Cell::getValueBinder();
        try {
            // A number of a waybill is a word: read as a figure it loses the noughts in front and, when it is long, its last digits.
            Cell::setValueBinder(new StringValueBinder());
            $reader = self::isCsv($path) ? new CsvReader() : new XlsxReader();
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
            $sheet = $book->getSheet(0);
            $last = min($sheet->getHighestDataRow(), self::MOST_ROWS + 2);
            $wide = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), self::MOST_COLUMNS);
            $cells = [];
            for ($down = 1; $down <= $last; $down++) {
                // The value as it is written and never what a formula would make of it.
                $cells[] = array_map(static fn (int $across): string => trim((string) $sheet->getCell([$across, $down])->getValue()), range(1, $wide));
            }
            $book->disconnectWorksheets();
        } catch (Throwable) {
            throw DirectRefusal::because('direct_file_cannot_be_read');
        } finally {
            Cell::setValueBinder($before);
        }

        $named = array_map(static fn (string $name): string => strtolower(trim($name, " \u{FEFF}")), array_shift($cells) ?? []);
        $lacking = array_diff($head, $named);
        if ($lacking !== []) {
            throw DirectRefusal::because('direct_file_lacks_columns', implode(', ', $lacking));
        }
        $filled = array_filter($cells, static fn (array $row): bool => implode('', $row) !== '');
        if (count($filled) > self::MOST_ROWS) {
            throw DirectRefusal::because('direct_file_is_too_large');
        }

        return array_values(array_map(static fn (array $row): array => array_intersect_key(array_combine($named, $row), array_flip($head)), $filled));
    }

    private static function isCsv(string $path): bool
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'csv';
    }
}
