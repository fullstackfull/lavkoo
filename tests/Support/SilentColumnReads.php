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

    /** The names a statement introduces itself, which resolve to nothing before it runs and are not a fixture's business. */
    private static function aliasesIn(string $statement): array
    {
        preg_match_all('/\bas\s+"([^"]+)"/i', $statement, $matches);

        return $matches[1];
    }
}
