<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\WalksTheDocsHub;

/**
 * Every schema change this programme added is classified, justified, reversible or stated as not, and verified (M2-23, `m:856`).
 *
 * `docs/gcc/MIGRATION_REGISTER.md` exists because the four statements the criterion asks for were already in the migrations -- each
 * docblock says what the change is for and why, and each `down()` either undoes it or carries a note saying why it deliberately does not
 * -- and a reviewer had to open 123 files to see any of it. The register collects them, and it is GENERATED, so it cannot drift.
 *
 * These cases hold the two halves apart on purpose:
 *
 *  - the register is what its tool produces, and every migration of this programme is in it exactly once, so nothing can be left out;
 *  - and the claims a reader takes from it are checked against the MIGRATIONS, not against the register: every one has a `down()`, an
 *    empty one says why it is empty, and every table the programme adds is named by at least one file under `tests/`. The rollback case
 *    reads the migration source itself rather than the tool's reading of it, because that is the claim a release leans on hardest.
 */
class MigrationRegisterIsCompleteTest extends TestCase
{
    use WalksTheDocsHub;

    private const REGISTER = 'docs/gcc/MIGRATION_REGISTER.md';

    private const TOOL = 'docs/gcc/tools/build_migration_register.php';

    /** The file date at which the deployed baseline ends. Everything from here is this programme's; the tool's docblock names the last four before it. */
    private const BOUNDARY = '2026_11_07';

    /** Fewer migrations than this means the scan found nothing and the cases below would pass by being empty. */
    private const AT_LEAST = 100;

    /**
     * The `$table->...()` calls of these migrations that do NOT add a column, with what each one is.
     *
     * The tool reads a migration's columns out of its column-adding calls, and a type missing from its list reads as a migration that adds
     * NO column -- which is how `unsignedSmallInteger`, `dateTime` and `unsignedTinyInteger` came to be described in the register as
     * changing a column in place. Every call these migrations make is either one of the tool's column types or one of these, so a new
     * migration reaching for a type nobody listed fails here instead of being misdescribed.
     *
     * @var array<string, string>
     */
    private const NOT_A_COLUMN = [
        'id' => 'the primary key of a new table',
        'bigIncrements' => 'the primary key of a new table, written out',
        'increments' => 'the primary key of a new table, written out',
        'timestamps' => 'created_at and updated_at, which no row of this register is about',
        'softDeletes' => 'deleted_at, the same',
        'index' => 'an index',
        'fullText' => 'an index over the words of a column',
        'rawIndex' => 'an index over an expression, written out',
        'unique' => 'a unique key',
        'dropIndex' => 'an index removed',
        'dropFullText' => 'an index over words removed',
        'dropUnique' => 'a unique key removed',
        'dropColumn' => 'a column removed, which is the rollback half',
        'renameColumn' => 'a column renamed, not added',
        'foreign' => 'a foreign key over a column named elsewhere',
        'engine' => 'the storage engine of a new table',
        'morphs' => 'a pair of columns, and no migration of this programme uses it',
        'charset' => 'the character set of a new table',
        'collation' => 'the collation of a new table',
        'primary' => 'a key of several columns; those are added by calls of their own',
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function register(): string
    {
        $path = $this->repositoryRoot() . '/' . self::REGISTER;

        $this->assertFileExists($path, self::REGISTER . ' is the one register of schema changes; run ' . self::TOOL);

        return (string) file_get_contents($path);
    }

    /** @return array<string, string> file name => its source, for every migration this programme added */
    private function migrations(): array
    {
        $paths = glob($this->repositoryRoot() . '/database/migrations/*.php') ?: [];

        foreach (glob($this->repositoryRoot() . '/Modules/*/Database/Migrations/*.php') ?: [] as $moduleMigration) {
            $paths[] = $moduleMigration;
        }

        $ours = [];

        foreach ($paths as $path) {
            if (basename($path) >= self::BOUNDARY) {
                $ours[basename($path)] = (string) file_get_contents($path);
            }
        }

        ksort($ours);

        return $ours;
    }

    public function test_the_register_is_what_its_tool_produces(): void
    {
        $command = sprintf(
            '%s %s --check 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($this->repositoryRoot() . '/' . self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(
            0,
            $status,
            "the committed register is not what the generator produces, so it has drifted from the migrations it is made of. Run:\n  php "
            . self::TOOL . "\n" . implode("\n", $output),
        );
    }

    public function test_every_migration_this_programme_added_is_in_the_register_exactly_once(): void
    {
        $migrations = $this->migrations();
        $register = $this->register();

        $this->assertGreaterThanOrEqual(
            self::AT_LEAST,
            count($migrations),
            'the scan found ' . count($migrations) . ' migrations after ' . self::BOUNDARY . ', which is too few to be the real set: the cases here would then pass by being empty',
        );

        foreach (array_keys($migrations) as $file) {
            $rows = substr_count($register, '| `' . $file . '` |');

            $this->assertSame(
                1,
                $rows,
                $file . ' is in the register ' . $rows . ' times. Every schema change this programme added is one row, or a reviewer cannot see what a release carries',
            );
        }
    }

    public function test_no_migration_is_left_unclassified(): void
    {
        $register = $this->register();

        $this->assertStringNotContainsString(
            '| **other** |',
            $register,
            'a migration is classified as "other", which means the tool could not read what it does. Teach it that shape rather than leaving the migration unclassified',
        );

        $this->assertStringNotContainsString(
            'EMPTY, AND NOTHING SAYS WHY',
            substr($register, 0, (int) strpos($register, '## What this register does NOT say')),
            'a migration has an empty down() and nothing saying why. Either undo what it does, or say in its own down() why it cannot be undone',
        );
    }

    /**
     * The one clause a test cannot judge is whether a sentence is a REASON, so this guards the floor instead.
     *
     * All 56 justifications in the register were read on 2026-12-04 and each one names what does not suffice -- an existing column, a
     * provider that documents no idempotency, a table the dump made and no migration created. What a guard can hold is that a new
     * migration does not arrive with a docblock that says only WHAT its table is: 150 characters is below every one of the 56 and above
     * a bare naming sentence, so a thin docblock reddens here and is read by a person.
     */
    public function test_every_new_table_carries_a_justification_and_not_only_a_name(): void
    {
        $register = $this->register();
        $section = substr(
            $register,
            (int) strpos($register, '## New table'),
            (int) strpos($register, '## Column on an existing table') - (int) strpos($register, '## New table'),
        );

        $rows = array_values(array_filter(
            explode("\n", $section),
            static fn (string $line): bool => str_starts_with($line, '| `20'),
        ));

        $this->assertGreaterThan(40, count($rows), 'the new-table section holds ' . count($rows) . ' rows, which is too few to be the real set');

        foreach ($rows as $row) {
            $cells = explode(' | ', $row);

            $this->assertArrayHasKey(2, $cells, 'a new-table row has no justification column at all: ' . $row);

            $justification = trim($cells[2]);

            $this->assertGreaterThanOrEqual(
                150,
                strlen($justification),
                trim($cells[0], '| `') . " says what its table is and not why no existing table suffices:\n  \"" . $justification . "\"\n"
                . 'Put the reason in the migration\'s own docblock, where the person running it reads it, and regenerate the register',
            );
        }
    }

    public function test_every_blueprint_call_is_a_column_type_the_tool_reads_or_is_declared_not_to_be_a_column(): void
    {
        $known = $this->columnTypesTheToolReads();
        $unaccounted = [];

        foreach ($this->migrations() as $file => $source) {
            preg_match_all('/\$(?:table|blueprint)->([A-Za-z]+)\(/', $source, $calls);

            foreach (array_unique($calls[1]) as $call) {
                if (!in_array($call, $known, true) && !array_key_exists($call, self::NOT_A_COLUMN)) {
                    $unaccounted[$call][] = $file;
                }
            }
        }

        $this->assertSame(
            [],
            array_map(static fn (array $files): string => $files[0], $unaccounted),
            'a Blueprint call is in neither the tool\'s COLUMN_TYPES nor NOT_A_COLUMN, so the register either misses the column it adds '
            . 'or counts something that is not one. Add it to whichever it belongs to',
        );
    }

    public function test_a_row_that_says_the_migration_adds_no_column_is_a_migration_that_adds_none(): void
    {
        $types = implode('|', $this->columnTypesTheToolReads());
        $migrations = $this->migrations();
        $wrong = [];

        foreach (explode("\n", $this->register()) as $line) {
            if (!str_starts_with($line, '| `20') || !str_contains($line, 'changes an existing column, adds none')) {
                continue;
            }

            $file = explode('`', $line)[1];
            $source = $migrations[$file] ?? '';
            $down = $this->bodyOf(method: 'down', source: $source);
            $forward = $down === null ? $source : str_replace($down, '', $source);

            foreach (explode(';', $forward) as $statement) {
                // `->change()` is the one shape that names a column and adds none, which is what these rows are FOR.
                if (!str_contains($statement, '->change()') && preg_match('/->(?:' . $types . ')\(\s*[^,)]/', $statement) === 1) {
                    $wrong[$file] = trim((string) preg_replace('/\s+/', ' ', $statement));
                }
            }
        }

        $this->assertSame([], $wrong, 'the register says these migrations add no column, and each of them adds one');
    }

    /**
     * The column types the tool reads, taken from the tool itself so that there is one list and not two.
     *
     * @return list<string>
     */
    private function columnTypesTheToolReads(): array
    {
        $tool = (string) file_get_contents($this->repositoryRoot() . '/' . self::TOOL);

        $this->assertSame(
            1,
            preg_match('/const COLUMN_TYPES = \[(.*?)\];/s', $tool, $declared),
            self::TOOL . ' no longer declares COLUMN_TYPES, so this case cannot read what the register reads',
        );

        preg_match_all("/'([A-Za-z]+)'/", $declared[1], $types);

        $this->assertGreaterThan(20, count($types[1]), 'COLUMN_TYPES came back nearly empty, so the cases here would pass by being blind');

        return $types[1];
    }

    public function test_every_migration_can_be_rolled_back_or_says_in_its_own_words_why_it_cannot(): void
    {
        foreach ($this->migrations() as $file => $source) {
            $body = $this->bodyOf(method: 'down', source: $source);

            $this->assertNotNull($body, $file . ' has no down() at all, so a release that applies it cannot be undone');

            $statements = trim((string) preg_replace(['/\/\/.*/', '/\/\*.*?\*\//s', '/\s+/'], ['', '', ''], $body));

            if ($statements !== '') {
                continue;
            }

            $this->assertTrue(
                $this->statesWhyItIsEmpty(source: $source, body: $body),
                $file . " has an empty down() and says nothing about why. A rollback that silently does nothing is worse than one that\n"
                . 'refuses: put the reason in a docblock on down() or in a comment inside it, the way the purge migrations do',
            );
        }
    }

    /**
     * A rollback that can refuse is a different plan from one that always drops, and the register has to say which this one is.
     *
     * Thirty-four of these migrations guard their `down()`: a column carrying which market, which company or which payment a row was for
     * cannot be dropped without forgetting it, so the rollback throws while any row still carries one. The register described every one of
     * them as plainly dropping what it added -- the half a release manager leans on hardest, written as the easier half. This reads the
     * MIGRATION, finds the refusal there, and requires the row to carry it.
     */
    public function test_a_rollback_that_can_refuse_says_so_in_the_register(): void
    {
        $register = $this->register();
        $refusing = [];

        foreach ($this->migrations() as $file => $source) {
            $body = $this->bodyOf(method: 'down', source: $source);

            if ($body === null || !str_contains($body, 'throw new')) {
                continue;
            }

            $refusing[] = $file;

            $this->assertStringContainsString(
                'refuses while',
                $this->rowOf(file: $file, register: $register),
                $file . " refuses to roll back while rows still carry what it added, and its register row does not say so. Regenerate:\n  php "
                . self::TOOL,
            );
        }

        $this->assertGreaterThan(
            25,
            count($refusing),
            'only ' . count($refusing) . ' migrations were read as refusing their rollback, which is too few to be the real set: this case'
            . ' would then pass by being empty',
        );
    }

    /**
     * The table a row names is a table, and not the columns of the migration read twice.
     *
     * `2026_12_05_100000_add_attribution_to_wallet_and_loyalty_ledgers.php` loops `foreach (self::COLUMNS as $name => $columns)`, and the
     * tool matched `$name` as though it bound the VALUES: its row named `source_type`, `source_id` and four more columns as the tables the
     * migration changes, while `wallet_transactions` and `loyalty_point_transactions` appeared nowhere in it. A name in both cells of one
     * row is that mistake, and `Schema::hasColumn($table, $column)` is the one call that would make it true, which no migration here makes
     * with the same name twice.
     */
    public function test_no_row_names_one_thing_as_both_a_table_and_a_column_of_itself(): void
    {
        $rows = 0;

        // The section whose second cell is the TABLE a migration changes and whose third is the columns it adds there. The new-table
        // section's second cell is the tables it makes and its third the justification, which names tables on purpose.
        foreach (explode("\n", $this->sectionOf(heading: '## Column on an existing table')) as $line) {
            if (!str_starts_with($line, '| `20')) {
                continue;
            }

            $cells = explode(' | ', $line);

            if (count($cells) < 4) {
                continue;
            }

            $rows++;
            $both = array_intersect($this->backticked($cells[1]), $this->backticked($cells[2]));

            $this->assertSame(
                [],
                array_values($both),
                trim($cells[0], '| `') . ' names ' . implode(', ', $both) . " as both what it changes and what it adds, which is one name"
                . " read in two places. Teach the tool to read that shape and regenerate:\n  php " . self::TOOL,
            );
        }

        $this->assertGreaterThan(50, $rows, 'only ' . $rows . ' rows of the column section were read, which is too few to be its real set');
    }

    public function test_every_table_this_programme_adds_is_named_by_at_least_one_test_file(): void
    {
        $tests = $this->testSources();
        $tables = [];

        foreach ($this->migrations() as $file => $source) {
            foreach ($this->tablesCreatedIn($source) as $table) {
                $tables[$table] = $file;
            }
        }

        $this->assertGreaterThan(50, count($tables), 'the scan found ' . count($tables) . ' new tables, which is too few to be the real set');

        foreach ($tables as $table => $file) {
            $this->assertGreaterThan(
                0,
                $this->filesThatName(names: [$table], migration: $file, tests: $tests),
                "no file under tests/ names `{$table}` in its code, and none runs {$file} either. A table nothing names is a table nothing"
                . ' verifies -- and a docblock that mentions it is not a test of it',
            );
        }
    }

    /**
     * The figure in the verification column is files whose CODE names the thing, re-derived here rather than taken from the tool.
     *
     * The column counted `str_contains($source, $name)` until ROUND 20, and a substring is neither a word nor code: 727 of 1,885 files
     * were credited with verifying the `storefront` column of `payment_routing_rules`, 658 with `widen_orders_transaction_ref` because
     * `orders` is inside `order_details` and `reorder`, and one route census was counted for `prefix` because its docblock quoted
     * `['prefix' => 'registration']` while explaining a route group -- that file creates no table and runs no migration. 77 of the 128
     * rows carried a figure nobody could reproduce.
     *
     * This case re-derives the figure for every row that CREATES a table, by the rule the tool declares in `NAMES_IT` and by reading the
     * same files, and requires the register to agree. The duplication is the point: the rule is checked here, not shared from there, so
     * a change to the tool's counting shows up as a row the register and this case disagree about.
     */
    public function test_the_verification_column_counts_what_a_reader_can_recount(): void
    {
        $tests = $this->testSources();
        $register = $this->register();
        $rows = 0;

        foreach ($this->migrations() as $file => $source) {
            $tables = $this->tablesCreatedIn($source);

            if ($tables === []) {
                continue;
            }

            $rows++;
            $row = $this->rowOf(file: $file, register: $register);

            $this->assertSame(
                1,
                preg_match('/\| (\d+) test files?, e\.g\. `([^`]+)` \|/', $row, $printed),
                $file . ' has no verification cell in its register row at all: ' . $row,
            );

            $this->assertSame(
                $this->filesThatName(names: $tables, migration: $file, tests: $tests),
                (int) $printed[1],
                $file . ' says ' . $printed[1] . " test files name what it makes, and recounting by the rule the tool declares gives another\n"
                . "number. Either the rule moved or the register is stale. Regenerate:\n  php " . self::TOOL,
            );

            $this->assertFileExists(
                $this->repositoryRoot() . '/' . $printed[2],
                $file . ' names ' . $printed[2] . ' as the file to open first, and there is no such file. Regenerate: php ' . self::TOOL,
            );
        }

        $this->assertGreaterThan(50, $rows, 'only ' . $rows . ' rows create a table, which is too few to be the real set');
    }

    /** How many test files name any of these things in their code, or run the migration that made them -- the register's own rule. */
    private function filesThatName(array $names, string $migration, array $tests): int
    {
        $rule = $this->ruleTheToolDeclares();
        $found = 0;

        foreach ($tests as $source) {
            if (str_contains($source, $migration)) {
                $found++;

                continue;
            }

            foreach ($names as $name) {
                if (preg_match(sprintf($rule, preg_quote($name, '/')), $source) === 1) {
                    $found++;

                    break;
                }
            }
        }

        return $found;
    }

    /** The matching rule, read out of the tool so that there is one declaration of it and not two. */
    private function ruleTheToolDeclares(): string
    {
        $tool = (string) file_get_contents($this->repositoryRoot() . '/' . self::TOOL);

        $this->assertSame(
            1,
            preg_match("/const NAMES_IT = '([^']+)';/", $tool, $declared),
            self::TOOL . ' no longer declares NAMES_IT, so this case cannot count by the rule the register counts by',
        );

        return $declared[1];
    }

    public function test_the_register_is_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(
            'MIGRATION_REGISTER.md',
            $reached,
            'nothing a reader opens leads to the migration register, so a reviewer arrives at the migrations instead of at the register of them',
        );
    }

    /** The body of a method, by matching its braces rather than by assuming how it is indented. */
    /** One section of the register, from its heading to the next, so a case reads the columns that section actually has. */
    private function sectionOf(string $heading): string
    {
        $register = $this->register();
        $at = strpos($register, $heading);

        $this->assertNotFalse($at, $heading . ' is no longer a section of the register, so this case cannot read the rows it is about');

        $next = strpos($register, "\n## ", (int) $at + 1);

        return substr($register, (int) $at, $next === false ? PHP_INT_MAX : $next - (int) $at);
    }

    /** The register's one row for a migration, so a case can read what the register says about that migration alone. */
    private function rowOf(string $file, string $register): string
    {
        $at = strpos($register, '| `' . $file . '` |');

        $this->assertNotFalse($at, $file . ' has no row in the register at all');

        return substr($register, (int) $at, (int) strpos($register, "\n", (int) $at) - (int) $at);
    }

    /**
     * The names a register cell holds, read from its backticks.
     *
     * @return list<string>
     */
    private function backticked(string $cell): array
    {
        preg_match_all('/`([a-z0-9_]+)`/', $cell, $names);

        return array_values(array_unique($names[1]));
    }

    private function bodyOf(string $method, string $source): ?string
    {
        $at = strpos($source, 'function ' . $method . '(');
        $open = $at === false ? false : strpos($source, '{', $at);

        if ($open === false) {
            return null;
        }

        $depth = 0;

        for ($position = $open; $position < strlen($source); $position++) {
            $depth += ($source[$position] === '{' ? 1 : ($source[$position] === '}' ? -1 : 0));

            if ($depth === 0) {
                return substr($source, $open + 1, $position - $open - 1);
            }
        }

        return null;
    }

    /** An empty `down()` is a decision only where it is written down: in a docblock on the method, or in a comment inside it. */
    private function statesWhyItIsEmpty(string $source, string $body): bool
    {
        if (preg_match('/\/\/\s*\S/', $body) === 1 || preg_match('/\/\*.*?\S.*?\*\//s', $body) === 1) {
            return true;
        }

        $at = (int) strpos($source, 'function down(');
        $before = substr($source, 0, $at);
        $closes = strrpos($before, '*/');

        return $closes !== false && strlen($before) - $closes < 200;
    }

    /** The tables a migration creates, with its own string constants resolved -- `Schema::create(self::TABLE, ...)` is the common shape. */
    private function tablesCreatedIn(string $source): array
    {
        preg_match_all("/const\s+([A-Z_][A-Z0-9_]*)\s*=\s*'([^']*)'\s*;/", $source, $constants, PREG_SET_ORDER);
        $values = [];

        foreach ($constants as $constant) {
            $values[$constant[1]] = $constant[2];
        }

        preg_match_all("/Schema::create\(\s*([^,)]+?)\s*[,)]/", $source, $calls);
        $tables = [];

        foreach ($calls[1] as $expression) {
            $expression = trim($expression);

            if (preg_match('/^\'([^\']+)\'$/', $expression, $literal) === 1) {
                $tables[] = $literal[1];

                continue;
            }

            if (preg_match('/^(?:self|static)::([A-Z_][A-Z0-9_]*)$/', $expression, $constant) === 1 && isset($values[$constant[1]])) {
                $tables[] = $values[$constant[1]];
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * Every test file keyed by path, with its COMMENTS REMOVED, which is what the verification column is counted over.
     *
     * Stripping is half the rule: a column name inside a docblock says what a file is ABOUT, and only its code says what it touches.
     *
     * @return array<string, string>
     */
    private function testSources(): array
    {
        $sources = [];
        $root = (string) realpath($this->repositoryRoot() . '/tests');
        $directory = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        foreach ($directory as $file) {
            if ($file->isFile() && str_ends_with((string) $file->getFilename(), '.php')) {
                $sources[(string) $file->getPathname()] = $this->withoutComments((string) file_get_contents((string) $file->getPathname()));
            }
        }

        return $sources;
    }

    /** One PHP source with every comment and docblock replaced by a newline, so that prose cannot name a column. */
    private function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (!is_array($token)) {
                $code .= $token;

                continue;
            }

            $code .= $token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT ? "\n" : $token[1];
        }

        return $code;
    }
}
