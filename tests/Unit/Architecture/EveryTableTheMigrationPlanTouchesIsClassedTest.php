<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Every table the migration plan is going to touch carries an owner class, and the class is checked (M2-V3).
 *
 * `Tests\Unit\Architecture\TableOwnershipTest` holds the schema as it IS: a migration that creates a table the register does not name
 * fails. Nothing held the schema as it is PLANNED. Report 07's expand and backfill phases name 27 tables, and that is where the
 * six-market decision is actually made -- what `orders`, the two ledgers and `seller_wallets` are owned by is decided by the column
 * that phase 1 adds to them, not by the migration that created them in 2021. Of those 27, four sit in the register's frozen
 * `inherited` bucket, which says in as many words that their scope is NOT decided, and thirteen are in no section of the register at
 * all: six arrive in the untracked dump and have not been touched, and seven are proposals that do not exist.
 *
 * So the plan's own classification is written down in `named_by_the_migration_plan`, and this reads it against its sources:
 *   - a table the plan names with no entry fails: the classification was never made;
 *   - an entry the plan no longer names fails: the plan moved and the register kept a dead row;
 *   - a class that is not a quote from the document the entry names fails, so the register cannot misquote the inventory;
 *   - `scope_today` is COMPUTED from the two sections above, so the day one of these scopes is decided the file has to say so.
 *
 * The exemption list is held the same way: a name in `not_a_table` that the phases no longer mention fails, and so does one that is
 * a table the register itself classifies -- a real table cannot be hidden by calling it a flag.
 */
class EveryTableTheMigrationPlanTouchesIsClassedTest extends TestCase
{
    private const REGISTER = 'docs/gcc/table-ownership.json';

    /** The key of the register this file speaks for. */
    private const SECTION = 'named_by_the_migration_plan';

    /** The two phases whose tables are read: the expand and the Saudi-marker backfill. Phase 3 opens the next heading. */
    private const FIRST_PHASE = '### المرحلة 1';

    private const AFTER_THE_LAST_PHASE = '### المرحلة 3';

    /** The heading of the inventory's section of PROPOSED anchors, which names entities and not tables. */
    private const PROPOSED_ANCHORS = '### 5.1';

    /** Where a class may come from, and what resolving it means. */
    private const FROM_THE_MATRIX = 'inventory_matrix';

    private const FROM_THE_ANCHORS = 'inventory_proposed_anchors';

    private const DECIDED_HERE = 'decided_here';

    /** The column of the inventory's per-table rows that carries the proposed GCC class, counting from zero. */
    private const CLASS_COLUMN = 7;

    /** Characters below which a `why` is a label and not a reason. */
    private const A_REASON_NOT_A_WORD = 80;

    /** The scopes a `decided_here` class may use: the register's own vocabulary, which `TableOwnershipTest` holds. */
    private const SCOPES = ['global', 'country', 'storefront', 'legal_entity', 'customer', 'seller', 'warehouse', 'provider_account', 'channel_account', 'derived'];

    /** The buckets that say a scope is not decided. */
    private const UNDECIDED = ['inherited', 'module_unscoped'];

    public function test_every_table_the_plan_names_in_its_expand_and_backfill_phases_has_an_entry(): void
    {
        $section = $this->section();
        $named = $this->tableNamesThePhasesUse();

        $this->assertGreaterThanOrEqual(
            20,
            count($named),
            'The phases of ' . $section['plan'] . ' name fewer tables than they did: read the plan before trusting this count.',
        );

        foreach ($named as $table) {
            if (array_key_exists($table, $section['not_a_table'])) {
                continue;
            }

            $this->assertArrayHasKey(
                $table,
                $section['tables'],
                "The migration plan names `{$table}` and " . self::REGISTER . ' does not classify it. Add it to `' . self::SECTION
                . '` with the class its own source states, or to `not_a_table` with what it is instead.',
            );
        }
    }

    public function test_no_entry_and_no_exemption_names_something_the_plan_no_longer_names(): void
    {
        $section = $this->section();
        $named = $this->tableNamesThePhasesUse();

        foreach (array_keys($section['tables']) as $table) {
            $this->assertContains(
                $table,
                $named,
                "`{$table}` is classified in `" . self::SECTION . '` and the migration plan no longer names it in its expand or'
                . ' backfill phase. Either the plan moved and this row is dead, or the name is wrong.',
            );
        }

        foreach ($section['not_a_table'] as $name => $why) {
            $this->assertContains(
                $name,
                $named,
                "`{$name}` is excused as 'not a table' and the plan's phases no longer mention it: an exemption that outlives its"
                . ' reason is how an exemption rots into a hole.',
            );
            $this->assertNotContains(
                $name,
                $this->everyTableTheRegisterKnows(),
                "`{$name}` is excused as 'not a table' while " . self::REGISTER . ' classifies it as one.',
            );
            $this->assertNotContains(
                $name,
                $this->tablesTheMigrationsName(),
                "`{$name}` is excused as 'not a table' and a migration hands it to `Schema::create` or `Schema::table`,"
                . ' which is what a table is.',
            );
            $this->assertGreaterThanOrEqual(
                self::A_REASON_NOT_A_WORD / 2,
                mb_strlen($why),
                "The exemption of `{$name}` has to say what it is instead.",
            );
        }
    }

    public function test_the_class_each_entry_states_is_a_quote_from_the_document_it_names(): void
    {
        $section = $this->section();
        $matrix = $this->classesTheInventoryGivesEachTable();
        $anchors = $this->proposedAnchorsSection();
        $plan = $this->read($section['plan']);

        foreach ($section['tables'] as $table => $entry) {
            foreach (['class', 'class_from', 'scope_today'] as $key) {
                $this->assertArrayHasKey($key, $entry, "The entry of `{$table}` must carry a `{$key}`.");
            }

            switch ($entry['class_from']) {
                case self::FROM_THE_MATRIX:
                    $this->assertArrayHasKey(
                        $table,
                        $matrix,
                        "`{$table}` says its class comes from the inventory's matrix and the matrix has no row for it.",
                    );
                    $this->assertSame(
                        $matrix[$table],
                        $entry['class'],
                        "`{$table}` quotes the inventory as '{$entry['class']}' and the inventory's own cell reads"
                        . " '{$matrix[$table]}'.",
                    );
                    break;

                case self::FROM_THE_ANCHORS:
                    $this->assertStringContainsString(
                        '`' . $entry['class'] . '`',
                        $anchors,
                        "`{$table}` quotes the inventory's PROPOSED anchors as '{$entry['class']}', which that section does not name.",
                    );
                    $this->assertStringContainsString(
                        '`' . $table . '`, PROPOSED',
                        str_replace("\u{060C}", ',', $plan),
                        "`{$table}` is classified as a proposed anchor and the plan does not mark it PROPOSED.",
                    );
                    $this->assertReason($table, $entry, 'what carries the data today');
                    break;

                case self::DECIDED_HERE:
                    $this->assertContains(
                        $entry['class'],
                        self::SCOPES,
                        "`{$table}` is classified here, so its class has to be one of the register's own scopes.",
                    );
                    $this->assertReason($table, $entry, 'why that scope and what exists today');
                    break;

                default:
                    $this->fail("`{$table}` names a source of its class, '{$entry['class_from']}', that this guard cannot resolve.");
            }
        }
    }

    public function test_whether_a_scope_is_decided_today_is_computed_and_not_claimed(): void
    {
        $section = $this->section();
        $register = $this->register();
        $values = array_keys($section['scope_today_values']);

        foreach ($section['tables'] as $table => $entry) {
            $this->assertContains(
                $entry['scope_today'],
                $values,
                "`{$table}` says its scope today is '{$entry['scope_today']}', which `scope_today_values` does not define.",
            );
            $this->assertSame(
                $this->scopeToday($table, $register),
                $entry['scope_today'],
                "`{$table}` records its scope today as '{$entry['scope_today']}' and the register says otherwise. A scope that has"
                . ' just been decided is progress this file has to carry.',
            );
        }
    }

    /**
     * Every table name the register speaks for anywhere: what migrations create, what this programme columned, and the two frozen
     * buckets. An exemption that is one of these is a classification being talked out of rather than made.
     *
     * @return list<string>
     */
    private function everyTableTheRegisterKnows(): array
    {
        $register = $this->register();

        return array_merge(
            array_keys($register['tables']),
            array_keys($register['given_an_owner_by_this_programme']),
            $register['inherited_frozen_at'],
            $register['module_unscoped_frozen_at'],
            array_keys($register[self::SECTION]['tables']),
        );
    }

    /**
     * Every name a migration of this repository hands to `Schema::create` or `Schema::table`, the modules' own included. A name the
     * schema builder is given is a table whatever the register says, which is how a table of the untracked dump is recognised too.
     *
     * @return list<string>
     */
    private function tablesTheMigrationsName(): array
    {
        $named = [];

        foreach (array_merge(
            glob($this->basePath() . '/database/migrations/*.php') ?: [],
            glob($this->basePath() . '/Modules/*/Database/Migrations/*.php') ?: [],
            glob($this->basePath() . '/Modules/*/database/migrations/*.php') ?: [],
        ) as $file) {
            preg_match_all("/Schema::(?:create|table)\('([a-z0-9_]+)'/", (string) file_get_contents($file), $found);
            $named = array_merge($named, $found[1]);
        }

        $this->assertGreaterThan(300, count($named), 'The migration scan read almost nothing: the paths it globs have moved.');

        return array_values(array_unique($named));
    }

    /** @param array<string, string> $entry */
    private function assertReason(string $table, array $entry, string $what): void
    {
        $this->assertArrayHasKey('why', $entry, "The entry of `{$table}` has to say {$what}.");
        $this->assertGreaterThanOrEqual(
            self::A_REASON_NOT_A_WORD,
            mb_strlen($entry['why']),
            "The `why` of `{$table}` has to say {$what}, in a sentence and not a word.",
        );
    }

    /** @param array<string, mixed> $register */
    private function scopeToday(string $table, array $register): string
    {
        if (array_key_exists($table, $register['tables'])) {
            return in_array($register['tables'][$table]['scope'], self::UNDECIDED, true)
                ? 'undecided_in_the_register'
                : 'created_with_a_scope';
        }

        return array_key_exists($table, $register['given_an_owner_by_this_programme'])
            ? 'given_an_owner_column'
            : 'nothing_yet';
    }

    /**
     * Every name the two phases write in backticks, in the order they appear.
     *
     * @return list<string>
     */
    private function tableNamesThePhasesUse(): array
    {
        $plan = $this->read($this->section()['plan']);
        $first = mb_strpos($plan, self::FIRST_PHASE);
        $after = mb_strpos($plan, self::AFTER_THE_LAST_PHASE);

        $this->assertIsInt($first, 'The migration plan no longer opens the phase this guard reads: ' . self::FIRST_PHASE);
        $this->assertIsInt($after, 'The migration plan no longer holds the heading this guard stops at: ' . self::AFTER_THE_LAST_PHASE);
        $this->assertGreaterThan($first, $after, 'The phases of the migration plan are out of order.');

        preg_match_all('/`([a-z][a-z0-9_]*)`/', mb_substr($plan, $first, $after - $first), $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * The proposed GCC class the inventory gives each table it has a row for.
     *
     * @return array<string, string>
     */
    private function classesTheInventoryGivesEachTable(): array
    {
        $classes = [];

        foreach (explode("\n", $this->read($this->section()['inventory'])) as $line) {
            if (! str_starts_with($line, '| `')) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim(trim($line), '|')));

            if (count($cells) > self::CLASS_COLUMN) {
                $classes[trim($cells[0], '` ')] = $cells[self::CLASS_COLUMN];
            }
        }

        return $classes;
    }

    private function proposedAnchorsSection(): string
    {
        $inventory = $this->read($this->section()['inventory']);
        $from = mb_strpos($inventory, self::PROPOSED_ANCHORS);

        $this->assertIsInt($from, 'The inventory no longer holds its section of PROPOSED anchors: ' . self::PROPOSED_ANCHORS);

        $next = mb_strpos($inventory, "\n## ", $from);

        return mb_substr($inventory, $from, $next === false ? null : $next - $from);
    }

    /** @return array{what_this_is: string, plan: string, inventory: string, scope_today_values: array<string, string>, not_a_table: array<string, string>, tables: array<string, array<string, string>>} */
    private function section(): array
    {
        $register = $this->register();

        $this->assertArrayHasKey(self::SECTION, $register, self::REGISTER . ' must hold a `' . self::SECTION . '` section');
        $section = $register[self::SECTION];

        foreach (['what_this_is', 'plan', 'inventory', 'scope_today_values', 'not_a_table', 'tables'] as $key) {
            $this->assertArrayHasKey($key, $section, '`' . self::SECTION . "` must hold a '{$key}' key");
        }

        return $section;
    }

    /** @return array<string, mixed> */
    private function register(): array
    {
        return json_decode($this->read(self::REGISTER), true, 512, JSON_THROW_ON_ERROR);
    }

    private function read(string $path): string
    {
        $file = $this->basePath() . '/' . $path;
        $this->assertFileExists($file);

        return (string) file_get_contents($file);
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 3);
    }
}
