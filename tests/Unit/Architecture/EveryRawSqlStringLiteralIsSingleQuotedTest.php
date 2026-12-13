<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A string in raw SQL is written with SINGLE quotes, everywhere in this repository.
 *
 * Measured 2026-12-13, and found by the silent-column-read verdict rather than by reading: ten tests of
 * `Tests\Feature\Storefront\OrderCurrencyOnEverySurfaceTest` reported `self_delivery`, `inhouse_shipping`, `seller` and
 * `admin` as names no table in their world declares. They are not columns. They were STRING literals that 37 raw
 * expressions wrote with DOUBLE quotes -- `sum(CASE WHEN delivery_type="self_delivery" ...)` in the three report
 * controllers, and `IF(id <> "0", CONCAT(f_name, " ", ...))` in the customer picker.
 *
 * **Nothing was broken on a running store, and the reason is worth writing down rather than assuming.** MySQL reads a
 * double-quoted token as a string only while `ANSI_QUOTES` is off, and `config/database.php` sets `strict => false`, which
 * makes Laravel pin the session's `sql_mode` to `NO_ENGINE_SUBSTITUTION` -- so the server's own global mode never reaches
 * these queries, and Laravel's strict set does not include `ANSI_QUOTES` either. The literals were strings in production and
 * the reports answered the right figures.
 *
 * **What the double quotes cost is the asymmetry underneath them.** Standard SQL, PostgreSQL and SQLite read `"x"` as an
 * IDENTIFIER; SQLite falls back to a string literal ONLY when no column of that name is in scope. So these queries ran on
 * SQLite by that fallback, and the day a column named `seller`, `admin` or `self_delivery` appears on one of these tables --
 * `seller_is` and `free_delivery_bearer` are already there, and this programme adds columns to `orders` in most rounds -- the
 * CASE compares a column with a column, the money report answers a different figure, and nothing refuses. That is the same
 * silent-wrong-answer shape `Tests\Support\SilentColumnReads` exists to catch, which is why it caught these.
 *
 * So the rule is the delimiter and not the engine: single quotes mean a string on every engine, in every `sql_mode`, with no
 * fallback in the middle. The guard reads PHP TOKENS, not lines, so a literal is judged as the parser sees it, and it reads
 * its own reader first ({@see self::test_the_reader_names_a_double_quoted_string_wherever_it_is_written()}) -- a census whose
 * reader is not itself checked can go quiet and read as green.
 */
class EveryRawSqlStringLiteralIsSingleQuotedTest extends TestCase
{
    /** The calls that hand SQL text straight to the engine, where a quote is the engine's to read and not PHP's. */
    private const THE_RAW_SQL_CALLS = [
        'DB::raw', 'DB::statement', 'DB::unprepared', 'DB::select', 'DB::selectOne', 'DB::insert', 'DB::update', 'DB::delete',
        '->raw', '->selectRaw', '->whereRaw', '->orWhereRaw', '->havingRaw', '->orderByRaw', '->groupByRaw', '->fromRaw',
        '->joinSub', '->whereIntegerInRaw',
    ];

    /** @return array<string, array{0: string}> */
    public static function theDirectoriesThatHoldSql(): array
    {
        return ['the application' => ['app'], 'the modules' => ['Modules'], 'the tests' => ['tests'], 'the migrations and seeders' => ['database']];
    }

    #[DataProvider('theDirectoriesThatHoldSql')]
    public function test_no_raw_sql_in_this_directory_writes_a_string_with_double_quotes(string $directory): void
    {
        $written = [];

        foreach ($this->phpFilesOf(directory: $directory) as $file) {
            foreach (self::doubleQuotedStringsInRawSqlOf(source: (string) file_get_contents($file)) as $sql) {
                $written[] = str_replace(dirname(__DIR__, 3) . '/', '', $file) . ': ' . $sql;
            }
        }

        sort($written);

        $this->assertSame(
            [],
            $written,
            "a string in raw SQL is written with single quotes, which every engine reads as a string in every sql_mode; a "
            . "double-quoted token is an IDENTIFIER to standard SQL and to SQLite whenever a column of that name exists, "
            . "so one of these will one day compare a column with a column and answer a different figure:\n"
            . implode("\n", array_slice($written, 0, 10)),
        );
    }

    /**
     * The reader's own teeth. Each case is a shape the tree held or could hold: the two PHP delimiters, the SQL that was
     * actually there, and a double-quoted IDENTIFIER, which is a different thing and is reported too -- raw SQL in this
     * repository names its columns bare or through the query builder, so a quoted identifier is a dialect choice nobody has
     * made here either.
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function theShapesTheReaderHasToName(): array
    {
        return [
            'the report CASE, as it was written' => [
                '<?php $q->selectRaw(\'sum(CASE WHEN delivery_type="self_delivery" THEN 1 ELSE 0 END) as n\');',
                ['sum(CASE WHEN delivery_type="self_delivery" THEN 1 ELSE 0 END) as n'],
            ],
            'the same SQL inside a PHP double-quoted string, where the quote is escaped' => [
                '<?php $q->selectRaw("sum(CASE WHEN delivery_type=\"self_delivery\" THEN 1 ELSE 0 END) as n");',
                ['sum(CASE WHEN delivery_type="self_delivery" THEN 1 ELSE 0 END) as n'],
            ],
            'the customer picker, as it was written' => [
                '<?php DB::raw(\'id, CONCAT(f_name, " ", l_name) as text\');',
                ['id, CONCAT(f_name, " ", l_name) as text'],
            ],
            'one piece of a concatenated expression' => [
                '<?php DB::raw(\'sum(CASE WHEN a=\' . ($t ? \'"x"\' : \'"y"\') . \' THEN 1 END)\');',
                ['"x"', '"y"'],
            ],
            'the fixed form says nothing' => [
                '<?php $q->selectRaw("sum(CASE WHEN delivery_type=\'self_delivery\' THEN 1 ELSE 0 END) as n");',
                [],
            ],
            'a double-quoted identifier is named as well' => [
                '<?php $q->whereRaw(\'"orders"."id" = 1\');',
                ['"orders"."id" = 1'],
            ],
            'a string outside a raw call is PHP, not SQL, and is left alone' => [
                '<?php $name = \'he said "no"\'; $q->where(\'name\', $name);',
                [],
            ],
            'the SQL of a nested call is read too' => [
                '<?php $q->selectRaw(trim(\'x="y"\'));',
                ['x="y"'],
            ],
        ];
    }

    /**
     * @param list<string> $named
     */
    #[DataProvider('theShapesTheReaderHasToName')]
    public function test_the_reader_names_a_double_quoted_string_wherever_it_is_written(string $source, array $named): void
    {
        $this->assertSame($named, self::doubleQuotedStringsInRawSqlOf(source: $source));
    }

    /**
     * Every string literal handed to a raw-SQL call in this source that carries a double quote, as the engine would see it.
     *
     * Tokens and not a regular expression: the delimiter of a PHP string decides what `"` means inside it, which is the whole
     * subject here, and only the parser knows where one literal ends. A call's arguments are everything up to the paren that
     * closes it, nested calls included -- `selectRaw(trim('x="y"'))` hands the engine the same text.
     *
     * @return list<string>
     */
    private static function doubleQuotedStringsInRawSqlOf(string $source): array
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn ($token): bool => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true),
        ));

        $found = [];

        foreach ($tokens as $position => $token) {
            if ((is_array($token) ? $token[1] : $token) !== '(' || !self::aRawSqlCallEndsAt(tokens: $tokens, position: $position - 1)) {
                continue;
            }

            $depth = 0;
            for ($inside = $position; $inside < count($tokens); $inside++) {
                $text = is_array($tokens[$inside]) ? $tokens[$inside][1] : $tokens[$inside];
                $depth += $text === '(' ? 1 : ($text === ')' ? -1 : 0);

                if ($depth === 0) {
                    break;
                }

                if (is_array($tokens[$inside]) && $tokens[$inside][0] === T_CONSTANT_ENCAPSED_STRING) {
                    $sql = self::theTextPhpHandsOn(literal: $tokens[$inside][1]);
                    if (str_contains($sql, '"')) {
                        $found[] = $sql;
                    }
                }
            }
        }

        return array_values(array_unique($found));
    }

    /** Whether the tokens ending at this position spell one of the raw-SQL calls. */
    private static function aRawSqlCallEndsAt(array $tokens, int $position): bool
    {
        $tail = '';
        for ($back = max(0, $position - 2); $back <= $position; $back++) {
            $tail .= is_array($tokens[$back]) ? $tokens[$back][1] : $tokens[$back];
        }

        foreach (self::THE_RAW_SQL_CALLS as $call) {
            if (str_ends_with($tail, $call)) {
                return true;
            }
        }

        return false;
    }

    /** The text a PHP string literal hands on: its own delimiter decides what a `"` inside it is. */
    private static function theTextPhpHandsOn(string $literal): string
    {
        $body = substr($literal, 1, -1);

        return $literal[0] === "'"
            ? str_replace(['\\\\', "\\'"], ['\\', "'"], $body)
            : str_replace(['\\"', '\\\\'], ['"', '\\'], $body);
    }

    /** @return list<string> */
    private function phpFilesOf(string $directory): array
    {
        $root = dirname(__DIR__, 3) . '/' . $directory;
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
