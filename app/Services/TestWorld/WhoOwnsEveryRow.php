<?php

namespace App\Services\TestWorld;

use Generator;
use Illuminate\Support\Facades\DB;

/** To whom every row of the database belongs, one line for each table and owner. A row that changes its owner changes the fingerprint of two lines, even when both counts stay as they were. */
final class WhoOwnsEveryRow
{
    private const OWNERS = ['storefront_country', 'country_code', 'market', 'legal_entity_id', 'payment_legal_entity_id', 'currency_code'];

    /** @return Generator<int, string> */
    public function ask(): Generator
    {
        $columns = DB::table('information_schema.columns as c')
            ->join('information_schema.tables as t', fn ($join) => $join->on('t.table_schema', 'c.table_schema')->on('t.table_name', 'c.table_name'))
            ->where('c.table_schema', DB::getDatabaseName())->where('t.table_type', 'BASE TABLE')->whereIn('c.column_name', ['id', ...self::OWNERS])
            ->orderBy('c.table_name')->get(['c.table_name as table', 'c.column_name as column'])->groupBy('table');

        foreach ($columns as $table => $found) {
            $names = $found->pluck('column')->map(strtolower(...));
            $owners = array_values(array_intersect(self::OWNERS, $names->all()));

            if ($owners === [] || !$names->contains('id')) {
                continue;
            }

            $owner = "CONCAT_WS(' ', " . implode(', ', array_map(static fn (string $name): string => "CONCAT('{$name}=', COALESCE(`{$name}`, '-'))", $owners)) . ')';

            foreach (DB::select("SELECT {$owner} AS owner, COUNT(*) AS found, BIT_XOR(CRC32(id)) AS mark FROM `{$table}` GROUP BY owner ORDER BY owner") as $row) {
                yield "{$table} | {$row->owner} | {$row->found} | {$row->mark}";
            }
        }
    }
}
