<?php

namespace Tests\Support;

/**
 * Finds a read of a column no table in the world has -- the one fixture mistake SQLite cannot report.
 *
 * Laravel's SQLite grammar double-quotes every identifier, and SQLite reads a double-quoted identifier that resolves to
 * nothing as a STRING LITERAL rather than refusing it. So `select "stock_limit" from "sellers"` against a table without
 * that column answers the string `stock_limit` for every row: `(int)` makes it 0, a comparison against 0 is false, and the
 * code takes a fallback branch. The answer looks right, the test passes, and MySQL errors with
 * `Unknown column 'stock_limit' in 'field list'` on the next CI round. Measured twice in one day on this branch
 * (run 49053974875, `taxables.tax_for` and `sellers.stock_limit`), which is what this exists to stop costing a round trip.
 *
 * The check reads the statements a test actually ran, so it asks the only question that matters -- did the code under test
 * read a name nothing declares -- without demanding that a fixture declare every column of production.
 *
 * It is deliberately NOT a per-table check. Attributing an identifier to one table of a join, a subquery or a union needs a
 * real SQL parser, and the mistake this family makes is not a column on the wrong table: it is a column on NO table. So an
 * identifier is accepted when some table in the world has it, which keeps the parsing to tokens and the false positives at
 * none measured; what it gives up is a column that exists elsewhere, which MySQL still catches.
 */
final class SilentColumnReads
{
    /** A statement that introduces names instead of resolving them: everything it quotes is a name by definition. */
    private const DECLARES_ITS_NAMES = ['create', 'alter', 'drop', 'pragma', 'reindex', 'analyze', 'vacuum'];

    /** SQLite's own catalogue, which no fixture builds and every schema read goes through. */
    private const SQLITE_CATALOGUE = ['sqlite_master', 'sqlite_temp_master', 'sqlite_schema', 'sqlite_sequence'];

    /**
     * What the catalogue and the table-valued pragmas answer with, plus the two schema names SQLite qualifies the catalogue
     * by (`select "sql" from "main".sqlite_master ...`, which is how Laravel reads a table's definition). Allowed only in a
     * statement that reads one of them, not everywhere: `name` and `type` are columns half this schema has, and a blanket
     * allowance would hide a real missing one.
     */
    private const COLUMNS_THE_CATALOGUE_ANSWERS_WITH = [
        // sqlite_master and pragma_table_list / pragma_table_info
        'name', 'type', 'tbl_name', 'rootpage', 'sql', 'seq', 'cid', 'notnull', 'dflt_value', 'pk', 'ncol', 'wr', 'strict',
        'schema', 'hidden',
        // pragma_foreign_key_list, which Laravel reads with `group_concat("from") ... "table" as foreign_table`
        'id', 'table', 'from', 'to', 'on_update', 'on_delete', 'match',
        // pragma_index_list and pragma_index_info
        'unique', 'origin', 'partial', 'seqno',
        // the two schema names a catalogue read is qualified by
        'main', 'temp',
    ];

    /**
     * SQLite gives every ordinary table an implicit integer key under this name, and Laravel's SQLite grammar reaches for it
     * to put a LIMIT on an UPDATE or a DELETE (`update "x" set ... where "rowid" in (select "x"."rowid" ... limit 1)`). It is
     * a real column of every table and declared by none, so it is allowed everywhere rather than in catalogue reads alone.
     */
    private const SQLITE_GIVES_EVERY_TABLE = ['rowid'];

    /**
     * SQLite's name for the row an UPSERT would have inserted, which its `DO UPDATE` clause reads to keep the new value:
     * `insert into "provider_cities" (...) values (...) on conflict ("provider", "external_id") do update set
     * "name_ar" = "excluded"."name_ar"`. It is not a table any fixture builds and not one the catalogue lists -- the engine
     * provides it for the length of the statement. Allowed only in a statement that has such a clause, on the same reasoning
     * as the catalogue's columns: a blanket allowance would accept a column genuinely named `excluded`. The columns read off
     * it are the target table's own, so they are answered by the world like any others.
     */
    private const THE_UPSERT_PROVIDES = ['excluded'];

    /**
     * The words SQL spells itself with, which an alias read is never allowed to collect.
     *
     * The juxtaposition pattern below looks for a bare word after a closing parenthesis, and SQL puts one of these there
     * too: `where (a = ? or b = ?) and c`, `order by field(status, ?) desc, id`, `... in (select id from y) and z = ?`.
     * A word this reader collects counts as DECLARED, so a keyword slipping through would be a blind spot rather than a
     * false alarm -- hence the list, and hence the teeth that assert a real missing column is still named.
     */
    private const WORDS_SQL_SPELLS_ITSELF_WITH = [
        'and', 'as', 'asc', 'between', 'by', 'case', 'cross', 'desc', 'distinct', 'else', 'end', 'escape', 'except',
        'exists', 'from', 'full', 'group', 'having', 'in', 'inner', 'intersect', 'into', 'is', 'join', 'left', 'like',
        'limit', 'natural', 'not', 'null', 'offset', 'on', 'or', 'order', 'outer', 'returning', 'right', 'select',
        'set', 'then', 'union', 'using', 'values', 'when', 'where', 'window', 'with',
    ];

    /**
     * Every name the statements declare: the columns, tables and indexes created or altered while the test ran. A fixture
     * that drops and rebuilds a table inside one test is covered, because the rebuild is in the log even when the live
     * schema has moved on.
     */
    public static function namesDeclaredBy(array $statements): array
    {
        $declared = [];
        foreach ($statements as $statement) {
            if (self::declaresItsNames($statement)) {
                $declared = array_merge($declared, self::quotedIn($statement));
            }
        }

        return array_values(array_unique($declared));
    }

    /**
     * The identifiers the statements read that are in neither the declared names nor the statement's own aliases, each with
     * the statement that read it. One entry per identifier and statement; the order is the order they were run in.
     *
     * @return list<array{identifier: string, statement: string}>
     */
    public static function unknownIdentifiers(array $statements, array $known): array
    {
        $known = array_flip(array_merge(array_map('strval', $known), self::SQLITE_CATALOGUE, self::SQLITE_GIVES_EVERY_TABLE));
        $unknown = [];
        foreach ($statements as $statement) {
            if (self::declaresItsNames($statement)) {
                continue;
            }

            $introduced = array_flip(array_merge(
                self::aliasesIn($statement),
                self::readsTheCatalogue($statement) ? self::COLUMNS_THE_CATALOGUE_ANSWERS_WITH : [],
                self::updatesOnConflict($statement) ? self::THE_UPSERT_PROVIDES : [],
            ));
            foreach (self::quotedIn($statement) as $identifier) {
                if (isset($known[$identifier]) || isset($introduced[$identifier])) {
                    continue;
                }
                $unknown[$identifier . "\0" . $statement] = ['identifier' => $identifier, 'statement' => $statement];
            }
        }

        return array_values($unknown);
    }

    /** A schema read: SQLite answers it from its catalogue or a `pragma_...()` table-valued function, not from a fixture. */
    private static function readsTheCatalogue(string $statement): bool
    {
        if (stripos($statement, 'pragma_') !== false) {
            return true;
        }

        foreach (self::SQLITE_CATALOGUE as $catalogue) {
            if (stripos($statement, $catalogue) !== false) {
                return true;
            }
        }

        return false;
    }

    /** An UPSERT: the only shape in which SQLite provides the `excluded` row, and only for the length of the statement. */
    private static function updatesOnConflict(string $statement): bool
    {
        return stripos($statement, 'on conflict') !== false && stripos($statement, 'do update') !== false;
    }

    private static function declaresItsNames(string $statement): bool
    {
        $firstWord = strtolower(strtok(ltrim($statement), " \t\n("));

        return in_array($firstWord, self::DECLARES_ITS_NAMES, true);
    }

    /**
     * The double-quoted identifiers of a statement, with single-quoted literals taken out first: a JSON path is written
     * `json_extract("options", '$."size"')`, and the `"size"` inside the literal is part of the path, not a column.
     */
    private static function quotedIn(string $statement): array
    {
        $withoutLiterals = preg_replace("/'(?:[^']|'')*'/", "''", $statement) ?? $statement;
        preg_match_all('/"([^"]*)"/', $withoutLiterals, $matches);

        return array_values(array_filter(array_unique($matches[1]), static fn (string $name): bool => $name !== ''));
    }

    /**
     * The names a statement introduces itself, which resolve to nothing before it runs and are not a fixture's business.
     *
     * Both spellings, because the writer decides which: Laravel's grammar quotes an alias it builds (`"table" as
     * "foreign_table"`), and a raw expression written in the application quotes nothing (`MAX(created_at) as loaded_at`).
     * The second was measured, not imagined -- the address overview reads
     * `... MAX(created_at) as loaded_at from "address_cities" ... order by "loaded_at" desc`, which declares the alias
     * unquoted and reads it back QUOTED, so only the quoted half was seen and the alias was reported as a missing column in
     * 18 tests of tests/Feature/Address.
     *
     * The unquoted pattern also collects the type of a `cast("x" as integer)`, which costs nothing: a bare word is never
     * reported, so the only loss would be a statement that casts to a type AND reads a quoted column of that exact name.
     *
     * The third was measured on the first whole-suite run with this gate on: SQL lets an alias be declared by
     * JUXTAPOSITION, with no `as` at all, and the money reports do it --
     * `select IFNULL(sum(admin_commission),0) as sums, YEAR(created_at) year, MONTH(created_at) month from
     * "order_transactions" ... group by "year", "month"`, with the orders variant adding `DAY(created_at) day,
     * DAYNAME(created_at) day_of_week`. Both halves of each alias are the same word, so this was 39 verdict lines
     * across five tests of tests/Feature/StaffScope. The pattern is kept narrow on purpose -- a bare word after a
     * closing parenthesis, followed by a comma, the end of the statement, or `from` -- and every word SQL spells itself
     * with is dropped, because a word collected here counts as declared and a keyword through this door would hide a
     * real missing column rather than report a false one.
     */
    private static function aliasesIn(string $statement): array
    {
        preg_match_all('/\bas\s+"([^"]+)"/i', $statement, $quoted);
        preg_match_all('/\bas\s+([A-Za-z_][A-Za-z0-9_]*)/i', $statement, $bare);
        preg_match_all('/\)\s+([A-Za-z_][A-Za-z0-9_]*)\s*(?=,|$|\bfrom\b)/i', $statement, $juxtaposed);

        return array_merge($quoted[1], $bare[1], array_filter(
            $juxtaposed[1],
            static fn (string $word): bool => !in_array(strtolower($word), self::WORDS_SQL_SPELLS_ITSELF_WITH, true),
        ));
    }
}
