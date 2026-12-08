<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A migration that creates a table without an ownership classification fails CI (A1-10).
 *
 * Six markets share one schema, so "who owns this row" has to be answered once per table and written down -- and DECISIONS guardrail 3
 * forbids the lazy answer of a `country_id` on everything. The answer lives in `docs/gcc/table-ownership.json`; this reads the migration
 * SOURCE, not a database, so a new table is caught by the file that creates it rather than by whatever reads it wrongly six months later.
 *
 * Three ways to fail, and each is a different mistake:
 *   - a migration creates a table the register does not name: the classification was never made;
 *   - the register names a table no migration creates: a rename or a drop left the register describing a schema that is gone;
 *   - a table is classified `inherited`, the frozen bucket of the single-market platform, although it is new.
 *
 * `inherited` is the honest bucket for the 71 tables this platform had before an owner scope was a question. It is pinned by name, so it
 * can only shrink: classifying one of them properly is progress the guard notices, and adding to it is refused.
 *
 * A migration that passes a variable to `Schema::create` cannot be read statically. Such a file names its tables in the register's
 * `declares` map, and a declaration for a file that no longer needs one fails too -- an escape hatch that cannot rot into an exemption.
 */
class TableOwnershipTest extends TestCase
{
    private const REGISTER = 'docs/gcc/table-ownership.json';

    /** Every scope a table may be given. `by` is required for all but these three, which have no owner column to name. */
    private const SCOPES_WITHOUT_AN_OWNER_COLUMN = ['global', 'inherited', 'module_unscoped'];

    public function test_every_table_a_migration_creates_is_classified(): void
    {
        $created = array_keys($this->tablesCreatedByMigrations());
        $classified = array_keys($this->register()['tables']);

        sort($created);
        sort($classified);

        $this->assertSame(
            [],
            array_values(array_diff($created, $classified)),
            'A migration creates these tables and ' . self::REGISTER . ' does not classify them. Add an entry naming the owner scope.',
        );
        $this->assertSame(
            [],
            array_values(array_diff($classified, $created)),
            self::REGISTER . ' classifies these tables and no migration creates them. Remove the entry, or name the migration that does.',
        );
    }

    public function test_every_classification_is_one_of_the_declared_scopes_and_names_what_carries_it(): void
    {
        $register = $this->register();
        $scopes = array_keys($register['scopes']);

        $wrong = [];
        foreach ($register['tables'] as $table => $entry) {
            $scope = $entry['scope'] ?? null;
            if (!in_array($scope, $scopes, true)) {
                $wrong[$table] = "scope '{$scope}' is not one of " . implode(', ', $scopes);
                continue;
            }
            if (!in_array($scope, self::SCOPES_WITHOUT_AN_OWNER_COLUMN, true) && trim((string) ($entry['by'] ?? '')) === '') {
                $wrong[$table] = "scope '{$scope}' needs `by`: which column, or which path through a parent, carries the owner";
            }
        }

        $this->assertSame([], $wrong);
    }

    /**
     * The single-market platform's tables are frozen by name. A table classified `inherited` that is not on that list is a NEW table
     * being filed as old, which is how an unclassified table would otherwise slip through: `inherited` says nothing about ownership.
     */
    public function test_nothing_new_is_filed_as_inherited(): void
    {
        $register = $this->register();
        $frozen = $register['inherited_frozen_at'];

        $inherited = [];
        foreach ($register['tables'] as $table => $entry) {
            if (($entry['scope'] ?? null) === 'inherited') {
                $inherited[] = $table;
            }
        }
        sort($inherited);
        sort($frozen);

        $this->assertSame(
            [],
            array_values(array_diff($inherited, $frozen)),
            "These tables are classified `inherited` but are not in the frozen list: a new table must name a real owner scope.",
        );
        $this->assertSame(
            [],
            array_values(array_diff($frozen, $inherited)),
            'These tables left `inherited`. That is progress -- take them out of inherited_frozen_at so the bucket keeps shrinking.',
        );
    }

    /**
     * The second frozen bucket, and why there are two.
     *
     * `module_unscoped` says the same thing `inherited` says -- the scope is not decided -- about a different set of tables: the ones a
     * module's own migrations create, which this file could not see until its glob was widened. They could not be filed `inherited`
     * without breaking that bucket's promise to shrink, and they could not be called `global` without claiming there is nothing per
     * country to carry, which is exactly the question nobody has answered for them. So they have a bucket of their own, frozen the same
     * way: classifying one properly is progress the guard notices, and adding to it is refused.
     */
    public function test_nothing_new_is_filed_as_module_unscoped(): void
    {
        $register = $this->register();
        $frozen = $register['module_unscoped_frozen_at'];

        $undecided = [];
        foreach ($register['tables'] as $table => $entry) {
            if (($entry['scope'] ?? null) === 'module_unscoped') {
                $undecided[] = $table;
            }
        }
        sort($undecided);
        sort($frozen);

        $this->assertNotEmpty($frozen, 'the frozen list is empty, so this test would pass whatever the register did');
        $this->assertSame(
            [],
            array_values(array_diff($undecided, $frozen)),
            'These tables are classified `module_unscoped` and are not in the frozen list: a table classified after today must name a real owner scope.',
        );
        $this->assertSame(
            [],
            array_values(array_diff($frozen, $undecided)),
            'These tables left `module_unscoped`. That is progress -- take them out of module_unscoped_frozen_at so the bucket keeps shrinking.',
        );
    }

    /**
     * The modules are really read, which is what makes the three scans above mean what they say.
     *
     * Without this, a glob that silently stopped matching `Modules/*` would take the guard back to the blindness it was widened out of
     * and every other test here would still pass.
     */
    public function test_the_scan_reads_the_modules_own_migrations(): void
    {
        $created = $this->tablesCreatedByMigrations();

        $this->assertSame(
            [],
            array_values(array_diff(['taxes', 'order_taxes', 'blogs', 'ai_settings'], array_keys($created))),
            'the scan no longer finds tables the modules create, so its silence about them proves nothing',
        );
        $this->assertNotEmpty(
            array_filter($this->migrationFiles(), static fn (string $file): bool => str_contains($file, '/Modules/')),
            'no migration file under Modules/ was read at all',
        );
    }

    /**
     * DECISIONS guardrail 3, the half of A1-10 that was written down and never checked: the owner of a row is named by a scope of its
     * own, never by hanging a `country_id` on everything. The register has the honest alternative -- `derived`, where the row reads its
     * owner through the parent `by` names -- and 37 tables use it.
     *
     * Both halves are scanned, because the mistake can arrive from either side: a migration that adds the column, or a register entry
     * that names one as the thing carrying the owner. The scan reads the quoted literal and not the substring, so an INDEX whose name
     * happens to end `_country_idx` is not a finding (`storefront_legal_acceptances` has one).
     */
    public function test_no_migration_adds_a_blanket_country_id_and_no_entry_names_one(): void
    {
        $inMigrations = [];
        foreach ($this->migrationFiles() as $file) {
            foreach (file($file) ?: [] as $number => $line) {
                if (preg_match('/[\'"]country_id[\'"]/', $line) === 1) {
                    $inMigrations[] = basename($file) . ':' . ($number + 1) . ' ' . trim($line);
                }
            }
        }

        $this->assertSame([], $inMigrations, "A migration names a blanket `country_id`. Give the table a scope of its own, or classify it `derived` and name the parent:\n" . implode("\n", $inMigrations));

        $named = [];
        foreach ($this->register()['tables'] as $table => $entry) {
            if (preg_match('/\bcountry_id\b/', (string) ($entry['by'] ?? '')) === 1) {
                $named[] = $table . ' -> ' . $entry['by'];
            }
        }

        $this->assertSame([], $named, 'These register entries say a `country_id` carries the owner, which DECISIONS guardrail 3 forbids.');
    }

    /**
     * What the register can and cannot speak for, pinned so that "every table has a recorded owner scope" is never read as more than it
     * is. The register classifies the tables THIS REPOSITORY's migrations create. The platform's original schema arrives from
     * `installation/backup/database.sql`, which is not in version control, so a migration-source scan cannot see those tables and the
     * guard above cannot require an entry for them.
     *
     * This is why A1-10's first criterion is not met by the guard alone: `users`, `shops`, `sellers`, `transactions` and the rest of the
     * dump's tables have models in `app/Models` and no entry here. A test that demanded one would fail on arrival; a test that said
     * nothing would let the register read as complete. So this one states the boundary and fails if the register ever classifies a table
     * no migration creates -- which is the direction that would make it dishonest.
     */
    public function test_the_register_speaks_only_for_the_tables_this_repositorys_migrations_create(): void
    {
        $this->assertFileDoesNotExist($this->basePath() . '/installation/backup/database.sql', 'The platform dump is in the tree after all: the register can now be asked about its tables too, and this boundary should be revisited.');

        $classified = array_keys($this->register()['tables']);
        $created = array_keys($this->tablesCreatedByMigrations());

        $this->assertSame([], array_values(array_diff($classified, $created)));
        $this->assertNotEmpty(array_intersect(['users', 'shops', 'sellers', 'transactions'], $this->modelTables()), 'the model scan read nothing, so the sentence below would be vacuous');
        $this->assertSame(
            [],
            array_values(array_intersect(['users', 'shops', 'sellers', 'transactions', 'warehouses', 'theme_versions'], $classified)),
            'A dump table is now classified. That is progress for A1-10 -- say in the card which tables, and this list should shrink.',
        );
    }

    /** @return list<string> the table every Eloquent model of the application and its modules points at */
    private function modelTables(): array
    {
        $tables = [];
        foreach ([...glob($this->basePath() . '/app/Models/*.php') ?: [], ...glob($this->basePath() . '/Modules/*/app/Models/*.php') ?: []] as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1 || preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $source, $name) !== 1) {
                continue;
            }
            $class = trim($namespace[1]) . '\\' . $name[1];
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(Model::class)) {
                continue;
            }
            $tables[] = (new $class)->getTable();
        }

        return array_values(array_unique($tables));
    }

    /** A declaration exists for a migration that cannot be read statically, and for no other. */
    public function test_a_declaration_is_kept_only_while_the_migration_still_needs_one(): void
    {
        $declared = array_keys($this->register()['declares']);
        $unreadable = $this->migrationsWithAnUnreadableCreate();

        sort($declared);
        sort($unreadable);

        $this->assertSame($unreadable, $declared, 'Every migration whose Schema::create argument is not a literal or a self::CONST must be in `declares`, and no other.');
    }

    /** @return array<string, string> table => the migration that creates it */
    private function tablesCreatedByMigrations(): array
    {
        $declares = $this->register()['declares'];
        $tables = [];

        foreach ($this->migrationFiles() as $file) {
            $base = basename($file);
            $source = (string) file_get_contents($file);

            foreach ($this->createdIn($source) as $table) {
                $tables[$table] = $base;
            }

            if ($this->createsWithoutALiteral($source)) {
                foreach ($declares[$base] ?? [] as $table) {
                    $tables[$table] = $base;
                }
            }
        }

        return $tables;
    }

    /** @return list<string> */
    private function migrationsWithAnUnreadableCreate(): array
    {
        $files = [];
        foreach ($this->migrationFiles() as $file) {
            if ($this->createsWithoutALiteral((string) file_get_contents($file))) {
                $files[] = basename($file);
            }
        }

        return $files;
    }

    /**
     * The tables a migration creates, as its source states them: a quoted name, or a `self::CONST` this file assigns one to.
     *
     * @return list<string>
     */
    private function createdIn(string $source): array
    {
        $tables = [];
        foreach ($this->createArguments($source) as $argument) {
            if (preg_match("/^'([a-z0-9_]+)'$/", $argument, $match) === 1) {
                $tables[] = $match[1];
                continue;
            }
            if (preg_match('/^(?:self|static)::([A-Z_]+)$/', $argument, $match) === 1
                && preg_match("/const\s+{$match[1]}\s*=\s*'([a-z0-9_]+)'/", $source, $value) === 1) {
                $tables[] = $value[1];
            }
        }

        return $tables;
    }

    /** True when at least one `Schema::create` names its table in a way this test cannot read. */
    private function createsWithoutALiteral(string $source): bool
    {
        foreach ($this->createArguments($source) as $argument) {
            $isLiteral = preg_match("/^'[a-z0-9_]+'$/", $argument) === 1;
            $isResolvedConstant = preg_match('/^(?:self|static)::([A-Z_]+)$/', $argument, $match) === 1
                && preg_match("/const\s+{$match[1]}\s*=\s*'[a-z0-9_]+'/", $source) === 1;

            if (!$isLiteral && !$isResolvedConstant) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the first argument of every Schema::create call, as written */
    private function createArguments(string $source): array
    {
        preg_match_all('/Schema::create\(\s*([^,]+),/', $source, $matches);

        return array_map('trim', $matches[1]);
    }

    /** @return list<string> */
    /**
     * Every migration of this repository, the modules' own included.
     *
     * `Modules/` holds four self-contained mini-apps that ship their own migrations, and reading only `database/migrations` made all four
     * of this file's scans blind to them: eleven tables that a migration of this repository creates (AI 2, Blog 4, TaxModule 5) had no
     * recorded owner scope, and the register's promise -- "every table a migration of this repository creates" -- could not see that it
     * was unkept. The blanket-`country_id` scan and the `declares` scan were blind in the same place, so widening the glob widens all
     * four at once.
     */
    private function migrationFiles(): array
    {
        return [
            ...glob($this->basePath() . '/database/migrations/*.php') ?: [],
            ...glob($this->basePath() . '/Modules/*/database/migrations/*.php') ?: [],
        ];
    }

    /** @return array{tables: array<string, array<string, string>>, scopes: array<string, string>, declares: array<string, list<string>>, inherited_frozen_at: list<string>} */
    private function register(): array
    {
        $path = $this->basePath() . '/' . self::REGISTER;
        $this->assertFileExists($path);

        $register = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        foreach (['tables', 'scopes', 'declares', 'inherited_frozen_at'] as $key) {
            $this->assertArrayHasKey($key, $register, self::REGISTER . " must hold a '{$key}' key");
        }

        return $register;
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 3);
    }
}
