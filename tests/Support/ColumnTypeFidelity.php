<?php

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * What a Blueprint column type IS, what it holds, and which tree declares which column — read once, used by both
 * fidelity guards.
 *
 * `HarnessColumnTypesMatchProductionTest` asks its question of the shared fixtures in `tests/Support`;
 * `InlineTablesKeepTheirDistanceFromProductionTest` asks the same question of the tables a single test file builds
 * inline. The question is identical and so is every rule that answers it, so the rules live here rather than in two
 * copies that could drift: a guard reading its own private copy of `KIND` would pass on a disagreement the other one
 * fails, and nobody would know which was right.
 *
 * It decides nothing about what SHOULD be. It reads text: what a Blueprint call in one tree says against what a
 * Blueprint call in another says. The verdicts are the callers' own.
 */
final class ColumnTypeFidelity
{
    /** Where the platform declares its own columns. The installation dump is not in this repository, so migrations are all there is. */
    public const MIGRATION_TREES = [
        'database/migrations',
        'Modules/AI/database/migrations',
        'Modules/Blog/database/migrations',
        'Modules/TaxModule/database/migrations',
    ];

    private const EMPTY_AGAIN = 'database/migrations/2027_03_27_100000_let_two_empty_fields_be_empty_again.php';

    /**
     * What each Blueprint type is, and how much it holds, as MySQL implements it.
     *
     * `json` is its own kind rather than a long text, because MySQL validates what is written to a `json` column and
     * refuses what does not parse, and because the `->` path operators only work on one. A fixture that builds a
     * `json` column as a text takes values production rejects.
     *
     * The width of a string is its DECLARED length, which this map cannot see, so every `string` and `char` counts as
     * Laravel's default 255. A `string('x', 191)` against a production `string('x', 255)` therefore reads as equal.
     * That is a deliberate floor: catching the length would need the scanner to carry it, which is a change to the
     * money guard's own reading and belongs in its own increment.
     */
    public const KIND = [
        'boolean' => 'whole', 'tinyInteger' => 'whole', 'unsignedTinyInteger' => 'whole',
        'smallInteger' => 'whole', 'unsignedSmallInteger' => 'whole',
        'mediumInteger' => 'whole', 'unsignedMediumInteger' => 'whole',
        'integer' => 'whole', 'unsignedInteger' => 'whole',
        'bigInteger' => 'whole', 'unsignedBigInteger' => 'whole',
        'char' => 'text', 'string' => 'text', 'tinyText' => 'text', 'text' => 'text',
        'mediumText' => 'text', 'longText' => 'text',
        'json' => 'json', 'jsonb' => 'json',
        'decimal' => 'fraction', 'float' => 'fraction', 'double' => 'fraction',
    ];

    /** How many bytes a whole number holds, and how many characters a text column does. */
    public const WIDTH = [
        'boolean' => 1, 'tinyInteger' => 1, 'unsignedTinyInteger' => 1,
        'smallInteger' => 2, 'unsignedSmallInteger' => 2,
        'mediumInteger' => 3, 'unsignedMediumInteger' => 3,
        'integer' => 4, 'unsignedInteger' => 4,
        'bigInteger' => 8, 'unsignedBigInteger' => 8,
        'char' => 255, 'string' => 255, 'tinyText' => 255, 'text' => 65535,
        'mediumText' => 16777215, 'longText' => 4294967295,
        'json' => 4294967295, 'jsonb' => 4294967295,
    ];

    /** @var array<string, list<array<string, mixed>>> */
    private static array $declarations = [];

    /** @var array<string, mixed>|null */
    private static ?array $production = null;

    /** Which sort of disagreement two declarations of one column are, or `none` when they agree as far as this can see. */
    public static function sortOfDisagreement(string $harness, string $production): string
    {
        if (self::KIND[$harness] !== self::KIND[$production]) {
            return 'kind';
        }
        if (self::KIND[$harness] === 'fraction' || self::WIDTH[$harness] === self::WIDTH[$production]) {
            return 'none';
        }

        return self::WIDTH[$harness] < self::WIDTH[$production] ? 'narrower' : 'wider';
    }

    /**
     * What each column IS in production: its last forward declaration, in migration order.
     *
     * Forward only, so the `down()` of a later migration never counts as the state the column is in -- which is the
     * whole reason `reviews.attachment` read as a `string` until `json` was added to the scanner.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function production(): array
    {
        if (self::$production !== null) {
            return self::$production;
        }

        $forward = [];
        foreach (self::MIGRATION_TREES as $tree) {
            foreach (self::declarationsUnder($tree) as $declaration) {
                if ($declaration['table'] === null || $declaration['column'] === null || $declaration['method'] === 'down') {
                    continue;
                }

                $forward[$declaration['table'] . '.' . $declaration['column']][] = $declaration;
            }
        }

        $columns = [];
        foreach ($forward as $key => $rows) {
            usort($rows, fn (array $a, array $b) => [basename($a['file']), $a['line']] <=> [basename($b['file']), $b['line']]);
            $columns[$key] = end($rows);
        }

        foreach (self::emptyAgain() as $key) {
            $columns[$key] = ['nullable' => true, 'file' => self::EMPTY_AGAIN] + $columns[$key];
        }

        return self::$production = $columns;
    }

    /**
     * The columns one migration lets be empty again in a loop over its own list, which no written declaration shows.
     *
     * @return list<string>
     */
    private static function emptyAgain(): array
    {
        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/' . self::EMPTY_AGAIN);
        preg_match('/const FIELDS = \[(.+?)\];/', $migration, $list);
        preg_match_all("/'(\w+)' => '(\w+)'/", $list[1] ?? '', $fields, PREG_SET_ORDER);

        return array_map(static fn (array $field): string => $field[1] . '.' . $field[2], $fields);
    }

    /**
     * Every column declaration the scanner can read under one directory of this repository, files in sorted order.
     *
     * @return list<array<string, mixed>>
     */
    public static function declarationsUnder(string $tree): array
    {
        if (isset(self::$declarations[$tree])) {
            return self::$declarations[$tree];
        }

        $root = dirname(__DIR__, 2);
        $directory = $root . '/' . $tree;
        if (!is_dir($directory)) {
            return self::$declarations[$tree] = [];
        }

        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        $scanner = new MoneyColumnPrecisionScanner();
        $declarations = [];
        foreach ($files as $file) {
            $relative = str_replace($root . '/', '', str_replace('\\', '/', $file));
            foreach ($scanner->declarationsIn((string) file_get_contents($file), $relative) as $declaration) {
                $declarations[] = $declaration;
            }
        }

        return self::$declarations[$tree] = $declarations;
    }

    /**
     * Every disagreement between one tree's Blueprint declarations and production's, column by declaration.
     *
     * A decimal against a decimal is skipped whatever its precision: that is the money guard's subject and it judges
     * it by a rule of its own, which this one would contradict.
     *
     * @param  callable(string): bool|null  $isOfInterest  which files of the tree to read; every file when null
     * @return list<array{key: string, harness: string, production: string, at: string, declared: string, sort: string}>
     */
    public static function divergencesIn(string $tree, ?callable $isOfInterest = null): array
    {
        $production = self::production();
        $divergences = [];

        foreach (self::declarationsUnder($tree) as $declaration) {
            if ($declaration['form'] !== 'blueprint' || $declaration['unresolved'] !== []) {
                continue;
            }
            if ($isOfInterest !== null && !$isOfInterest($declaration['file'])) {
                continue;
            }

            $key = $declaration['table'] . '.' . $declaration['column'];
            $declared = $production[$key] ?? null;
            if ($declared === null || !isset(self::KIND[$declaration['type']], self::KIND[$declared['type']])) {
                continue;
            }

            $sort = self::sortOfDisagreement(harness: $declaration['type'], production: $declared['type']);
            if ($sort === 'none') {
                continue;
            }

            $divergences[] = [
                'key' => $key,
                'harness' => $declaration['type'],
                'production' => $declared['type'],
                'at' => $declaration['file'] . ':' . $declaration['line'],
                'declared' => $declared['file'] . ':' . $declared['line'],
                'sort' => $sort,
            ];
        }

        return $divergences;
    }

    /**
     * Every disagreement about whether a column may be NULL, between one tree's declarations and production's.
     *
     * The dimension neither fidelity guard read. `HarnessMoneyColumnsMatchProductionTest` asks about a decimal's
     * precision and `HarnessColumnTypesMatchProductionTest` about a column's kind and width; nothing asked whether the
     * column may be empty, which is why `order_details_rewards.order_details_id` -- NOT NULL in the migration, nullable
     * in `BuildsReferralRewardWorld` -- was invisible to all of them until a test happened to insert a row without it.
     *
     * Both directions are reported, because both cost something and they cost different things:
     *
     *  - `laxer`: the fixture allows NULL where production does not, so a test can write a row the live database would
     *    refuse, and whatever it then proves is proved of data that cannot exist.
     *  - `stricter`: the fixture refuses NULL where production allows it, so a test cannot build a row production has,
     *    and a path that only runs for such a row is unreachable in the suite.
     *
     * Production's answer is its LAST FORWARD declaration, which is Laravel's own rule: a `->change()` that does not say
     * `->nullable()` makes the column NOT NULL, so the last word really is the last word. The 40,20 sweep's `ALTER` is
     * read the same way, by whether it says `NOT NULL`.
     *
     * @param  callable(string): bool|null  $isOfInterest  which files of the tree to read; every file when null
     * @return list<array{key: string, harness: bool, production: bool, at: string, declared: string, sort: string}>
     */
    public static function nullabilityDivergencesIn(string $tree, ?callable $isOfInterest = null): array
    {
        $production = self::production();
        $divergences = [];

        foreach (self::declarationsUnder($tree) as $declaration) {
            if ($declaration['form'] !== 'blueprint' || !isset($declaration['nullable'])) {
                continue;
            }
            if ($declaration['table'] === null || $declaration['column'] === null) {
                continue;
            }
            if ($isOfInterest !== null && !$isOfInterest($declaration['file'])) {
                continue;
            }

            $key = $declaration['table'] . '.' . $declaration['column'];
            $declared = $production[$key] ?? null;

            // A column production does not declare is `HarnessFixturesAgreeWhereProductionIsSilentTest`'s subject, not
            // this one's: two tables here come from the installation dump and have no migration at all.
            if ($declared === null || !isset($declared['nullable'])) {
                continue;
            }

            if ($declaration['nullable'] === $declared['nullable']) {
                continue;
            }

            $divergences[] = [
                'key' => $key,
                'harness' => $declaration['nullable'],
                'production' => $declared['nullable'],
                'at' => $declaration['file'] . ':' . $declaration['line'],
                'declared' => $declared['file'] . ':' . $declared['line'],
                'sort' => $declaration['nullable'] ? 'laxer' : 'stricter',
            ];
        }

        return $divergences;
    }
}
