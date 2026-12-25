<?php

namespace App\Services\Markets;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whatever names a market anywhere in the database: what keeps its currency and its path from being changed, and what keeps it from being deleted.
 *
 * It keeps no list of tables. It asks the database which columns there are and looks into every one whose name says that it holds a storefront, a market or a
 * country, and into the settings, whose keys end in the market and whose values may name it. So a table that is added next year is looked into without
 * anybody remembering this class. A column is read by the CODE: a word such as "Egypt" in an address says where a parcel goes and not which market sold it.
 *
 * Two things are left out, both of the register itself: its own row, and the audit lines of its own acts. Without that no market could ever be deleted, because
 * adding it wrote one. Every other line of the trail counts, so a market that was ever marked ready or had a text approved is one with a history.
 */
final class MarketHistory
{
    public const ACTIONS_OF_THE_REGISTER = 'storefront.market.';

    private const REGISTER = 'markets';

    private const SETTINGS = 'business_settings';

    private const TRAIL = 'audit_logs';

    private const HOLDS_A_MARKET = '/storefront|market|countr/i';

    /** What the trail calls what a line is about: the market itself, for a step of its lifecycle or a decision about it. */
    private const SUBJECT_OF_A_LINE = 'subject_id';

    private const TEXT_TYPES = ['char', 'bpchar', 'varchar', 'enum', 'tinytext', 'text', 'mediumtext', 'longtext', 'json'];

    /** The types a list of markets is kept in, as JSON. */
    private const LONG_TYPES = ['tinytext', 'text', 'mediumtext', 'longtext', 'json'];

    /** @return array<string, int> the tables that name the market, each with the number of its rows that do, by `table.column` */
    public function of(string $code): array
    {
        $named = [];

        foreach (Schema::getTableListing(schema: Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            foreach ($this->columnsOf(table: $table) as $column => $mayHoldAList) {
                $rows = $this->rowsThatName(code: $code, table: $table, column: $column, mayHoldAList: $mayHoldAList)->count();

                if ($rows > 0) {
                    $named["{$table}.{$column}"] = $rows;
                }
            }
        }

        $settings = Schema::hasTable(self::SETTINGS) ? $this->settingsOf(code: $code)->count() : 0;

        return $settings === 0 ? $named : [...$named, self::SETTINGS => $settings];
    }

    public function has(string $code): bool
    {
        return $this->of(code: $code) !== [];
    }

    /** @return array<string, bool> the columns that say which market a row is of, each with whether it may hold several of them */
    private function columnsOf(string $table): array
    {
        $columns = [];

        foreach (Schema::getColumns($table) as $column) {
            $type = strtolower((string) $column['type_name']);

            $saysWhichMarket = preg_match(self::HOLDS_A_MARKET, (string) $column['name']) === 1 || ($table === self::TRAIL && $column['name'] === self::SUBJECT_OF_A_LINE);

            if ($saysWhichMarket && in_array($type, self::TEXT_TYPES, true)) {
                $columns[(string) $column['name']] = in_array($type, self::LONG_TYPES, true);
            }
        }

        // A second shop of the country is a row of the register that names it, under a column whose name does not say so.
        return $table === self::REGISTER ? ['country' => false] : $columns;
    }

    private function rowsThatName(string $code, string $table, string $column, bool $mayHoldAList): Builder
    {
        return DB::table($table)
            ->where(static fn (Builder $rows): Builder => $mayHoldAList
                ? $rows->whereIn($column, [$code, strtolower($code)])->orWhere($column, 'like', '%"' . $code . '"%')
                : $rows->whereIn($column, [$code, strtolower($code)]))
            ->when($table === self::REGISTER, static fn (Builder $rows): Builder => $rows->where('code', '!=', $code))
            ->when($table === self::TRAIL, static fn (Builder $rows): Builder => $rows->where('action', 'not like', self::ACTIONS_OF_THE_REGISTER . '%'));
    }

    /** The settings whose key ends in the market (`storefront_lifecycle_eg`) and those whose value names it. The underscore is a character here and no wildcard. */
    private function settingsOf(string $code): Builder
    {
        return DB::table(self::SETTINGS)->where(static fn (Builder $rows): Builder => $rows
            ->whereRaw("lower(type) like ? escape '!'", ['%!_' . strtolower($code)])
            ->orWhere('value', 'like', '%"' . $code . '"%'));
    }
}
