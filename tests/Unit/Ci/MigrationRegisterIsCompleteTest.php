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
            $named = false;

            foreach ($tests as $source) {
                if (str_contains($source, $table)) {
                    $named = true;

                    break;
                }
            }

            $this->assertTrue($named, "no file under tests/ names `{$table}`, which {$file} creates. A table nothing names is a table nothing verifies");
        }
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

    /** @return list<string> the source of every test file, read once */
    private function testSources(): array
    {
        $sources = [];
        $root = (string) realpath($this->repositoryRoot() . '/tests');
        $directory = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        foreach ($directory as $file) {
            if ($file->isFile() && str_ends_with((string) $file->getFilename(), '.php')) {
                $sources[] = (string) file_get_contents((string) $file->getPathname());
            }
        }

        return $sources;
    }
}
