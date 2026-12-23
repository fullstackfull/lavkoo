<?php

namespace App\Services\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Every table, column and index of the default connection as one flat list, so that two moments can be compared. It reads no row of any table. */
final class DatabaseStructure
{
    /** @return array<string, string> what it is => how it is defined */
    public function now(): array
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? $this->fromTheInformationSchema() : $this->tableByTable();
    }

    /**
     * @param array<string, string> $before
     * @param array<string, string> $after
     * @return array{added: list<string>, changed: list<string>, gone: list<string>}
     */
    public function difference(array $before, array $after): array
    {
        $both = array_intersect_key($after, $before);

        return [
            'added' => array_keys(array_diff_key($after, $before)),
            'changed' => array_keys(array_filter($both, static fn (string $definition, string $what): bool => $definition !== $before[$what], ARRAY_FILTER_USE_BOTH)),
            'gone' => array_keys(array_diff_key($before, $after)),
        ];
    }

    /** @return array<string, string> */
    private function fromTheInformationSchema(): array
    {
        $structure = [];
        $columns = DB::select('SELECT table_name AS t, column_name AS c, column_type AS type, is_nullable AS nullable, column_default AS fallback, collation_name AS words FROM information_schema.columns WHERE table_schema = DATABASE()');
        $indexes = DB::select('SELECT table_name AS t, index_name AS i, non_unique AS shared, GROUP_CONCAT(column_name ORDER BY seq_in_index) AS c FROM information_schema.statistics WHERE table_schema = DATABASE() GROUP BY table_name, index_name, non_unique');

        foreach ($columns as $column) {
            $structure["table {$column->t}"] = '';
            $structure["column {$column->t}.{$column->c}"] = implode('|', [$column->type, $column->nullable, $column->fallback ?? 'none', $column->words]);
        }

        foreach ($indexes as $index) {
            $structure["index {$index->t}.{$index->i}"] = $index->c . '|' . $index->shared;
        }

        return $structure;
    }

    /** @return array<string, string> */
    private function tableByTable(): array
    {
        $structure = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $structure["table {$table}"] = '';

            foreach (Schema::getColumns($table) as $column) {
                $structure["column {$table}.{$column['name']}"] = implode('|', [$column['type'], (int) $column['nullable'], $column['default'] ?? 'none']);
            }

            foreach (Schema::getIndexes($table) as $index) {
                $structure["index {$table}.{$index['name']}"] = implode(',', $index['columns']) . '|' . (int) $index['unique'];
            }
        }

        return $structure;
    }
}
