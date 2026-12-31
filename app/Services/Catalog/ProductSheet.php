<?php

namespace App\Services\Catalog;

/** The sheet many products are brought in with at once: its columns, which of them may stay empty, and what is wrong with a sheet that was brought. */
class ProductSheet
{
    /** Each column in the order of the sheet that is handed out, with what a row may hold. */
    public const COLUMNS = [
        'name' => 'Rose cream',
        'category_id' => '1',
        'sub_category_id' => '',
        'sub_sub_category_id' => '',
        'brand_id' => '4',
        'unit' => 'pc',
        'minimum_order_qty' => '1',
        'status' => '1',
        'refundable' => '1',
        'youtube_video_url' => '',
        'unit_price' => '45.50',
        'tax_ids' => '1,2',
        'discount' => '10',
        'discount_type' => 'percent',
        'current_stock' => '120',
        'details' => '',
        'thumbnail' => 'rose-cream.png',
    ];

    public const MAY_STAY_EMPTY = ['sub_category_id', 'sub_sub_category_id', 'brand_id', 'youtube_video_url', 'details', 'thumbnail'];

    /** The line of a sheet its first product stands in: the names of the columns stand above it. */
    private const FIRST_LINE = 2;

    public static function hasToBeFilled(string $column): bool
    {
        return array_key_exists($column, self::COLUMNS) && !in_array($column, self::MAY_STAY_EMPTY, true);
    }

    /**
     * @param  iterable<int, array<string, mixed>>  $rows  the products of the sheet, each by the names of the columns
     * @param  list<string>  $more  further columns the shop has a place for; they may be missing and may stay empty
     * @return list<array{line: int, column: string, isKnown: bool, product: string}> every cell that has to be filled and is empty, and every column the sheet has no place for or lacks, in reading order
     */
    public static function faults(iterable $rows, array $more = []): array
    {
        $faults = [];
        $line = self::FIRST_LINE;
        foreach ($rows as $row) {
            foreach ($row as $column => $cell) {
                if ($column === '' || in_array($column, $more, true)) {
                    continue;
                }
                $isKnown = array_key_exists($column, self::COLUMNS);
                if ($isKnown ? $cell === '' && !in_array($column, self::MAY_STAY_EMPTY, true) : $line === self::FIRST_LINE) {
                    $faults[] = ['line' => $isKnown ? $line : 1, 'column' => (string) $column, 'isKnown' => $isKnown, 'product' => $isKnown ? (string) ($row['name'] ?? '') : ''];
                }
            }
            if ($line === self::FIRST_LINE) {
                foreach (array_keys(array_diff_key(self::COLUMNS, $row)) as $missing) {
                    $faults[] = ['line' => 1, 'column' => $missing, 'isKnown' => false, 'product' => ''];
                }
            }
            $line++;
        }

        return $faults;
    }
}
