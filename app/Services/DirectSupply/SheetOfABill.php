<?php

namespace App\Services\DirectSupply;

/**
 * The lines of a supplier's bill as their sheet writes them, one row a line under a row of names: `order, sku, description, kind, quantity, unit_price, discount, amount, tax`.
 * The columns may stand in any order and be parted by a comma, a semicolon or a tab. A figure is a plain decimal: a sheet that writes 1.234,50 is refused by its line and not guessed at.
 */
class SheetOfABill
{
    public const MOST_LINES = 500;

    /** The names a column may have, by what it is here. */
    private const COLUMNS = [
        'external_reference' => ['order', 'order_number', 'reference', 'external_reference'],
        'sku' => ['sku', 'item', 'item_code'],
        'description' => ['description', 'name'],
        'kind' => ['kind', 'type'],
        'quantity' => ['quantity', 'qty', 'units'],
        'unit_price' => ['unit_price', 'price'],
        'discount' => ['discount'],
        'amount' => ['amount', 'net', 'total'],
        'tax_amount' => ['tax', 'vat', 'tax_amount'],
    ];

    private const FIGURES = ['quantity', 'unit_price', 'discount', 'amount', 'tax_amount'];

    private const FIGURE = '/^\d{1,14}(\.\d{1,6})?\z/';

    /** @return array{items: list<array<string, string|null>>, errors: list<array{line: int, code: string}>} */
    public function read(string $text): array
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            return ['items' => [], 'errors' => [['line' => 1, 'code' => 'not_utf8']]];
        }
        $text = (string) preg_replace('/^\x{FEFF}/u', '', $text);
        if (trim($text) === '') {
            return ['items' => [], 'errors' => []];
        }
        $rows = $this->rows($text);
        $columns = $this->columns(array_shift($rows)['cells'] ?? []);
        if (!in_array('amount', $columns, true) && !in_array('unit_price', $columns, true)) {
            return ['items' => [], 'errors' => [['line' => 1, 'code' => 'names_missing']]];
        }

        $items = [];
        $errors = [];
        foreach ($rows as ['line' => $line, 'cells' => $cells]) {
            if (count($items) + count($errors) >= self::MOST_LINES) {
                $errors[] = ['line' => $line, 'code' => 'too_many_lines'];
                break;
            }
            $item = $this->item($columns, $cells);
            $problem = $this->problem($item);
            if ($problem === null) {
                $items[] = $item;
            } else {
                $errors[] = ['line' => $line, 'code' => $problem];
            }
        }

        return ['items' => $items, 'errors' => $errors];
    }

    /** @return list<array{line: int, cells: list<string>}> */
    private function rows(string $text): array
    {
        $names = strtok($text, "\r\n") ?: '';
        $parted = collect(["\t", ';', ','])->sortByDesc(static fn (string $mark): int => substr_count($names, $mark))->first();
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $rows = [];
        for ($line = 1; ($cells = fgetcsv($stream, null, $parted, '"', '')) !== false; $line++) {
            $cells = array_map(static fn (?string $cell): string => trim((string) $cell), $cells);
            if (implode('', $cells) !== '') {
                $rows[] = ['line' => $line, 'cells' => $cells];
            }
        }
        fclose($stream);

        return $rows;
    }

    /**
     * @param list<string> $names
     * @return array<int, string>
     */
    private function columns(array $names): array
    {
        $columns = [];
        foreach ($names as $place => $name) {
            $name = strtolower((string) preg_replace('/[\s-]+/', '_', $name));
            foreach (self::COLUMNS as $column => $known) {
                if (in_array($name, $known, true) && !in_array($column, $columns, true)) {
                    $columns[$place] = $column;
                }
            }
        }

        return $columns;
    }

    /**
     * @param array<int, string> $columns
     * @param list<string> $cells
     * @return array<string, string|null>
     */
    private function item(array $columns, array $cells): array
    {
        $item = array_fill_keys(array_keys(self::COLUMNS), null);
        foreach ($columns as $place => $column) {
            $item[$column] = ($cells[$place] ?? '') === '' ? null : $cells[$place];
        }
        $item['kind'] = strtolower($item['kind'] ?? SupplierBills::GOODS);

        return $item;
    }

    /** @param array<string, string|null> $item */
    private function problem(array $item): ?string
    {
        foreach (self::FIGURES as $figure) {
            if ($item[$figure] !== null && preg_match(self::FIGURE, $item[$figure]) !== 1) {
                return 'not_a_figure';
            }
        }

        return match (true) {
            !in_array($item['kind'], [SupplierBills::GOODS, SupplierBills::SHIPPING, SupplierBills::FEE], true) => 'kind_unknown',
            $item['amount'] === null && $item['unit_price'] === null => 'no_amount',
            mb_strlen((string) $item['description']) > 500 || mb_strlen((string) $item['sku']) > 120 || mb_strlen((string) $item['external_reference']) > 191 => 'too_long',
            default => null,
        };
    }
}
