<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ColumnTypeFidelity;
use Tests\TestCase;

/**
 * Every table a class in `tests/Support` owns is owned in fact -- asked once, of every owner the tree holds.
 *
 * Four classes own a table outright, each written after the same defect: several fixtures declared one table, they disagreed, and
 * because every one of them was wrapped in `if (!Schema::hasTable(...))` the declaration that RAN FIRST won. `system_tax_setups` had
 * ten declarations in five shapes (card #240), `digital_product_variations` nine in seven (#241), `provider_fulfillments` two in one
 * wrong shape (#264), and `taxes` eleven in seven, two of which declared ONE of production's seven columns and cost two CI jobs eight
 * errors each (#291).
 *
 * Three of the four were then guarded by a file of their own -- `OneFixtureDeclares<Table>Test`, around 180 lines, asking the same four
 * questions in each copy. `TaxesTable`, written the day before this guard, was guarded by nothing: a twelfth fixture could declare
 * `taxes` for itself and every test would still pass. Writing a fourth copy would have answered that one table and left the fifth owner
 * in the same position, so the questions that are the SAME for every owner are asked here, once, over whatever owners the tree holds:
 *
 * 1. the owners are found at all, and each one names a single table;
 * 2. no other file under `tests/` declares an owned table;
 * 3. every column an owner declares is a column its migration declares -- an owner invents nothing;
 * 4. a narrow table built FIRST ends with the owner's whole shape, but for the columns that cannot be added to a table that stands;
 * 5. every owner is called by something.
 *
 * What is deliberately NOT asked here:
 *
 * - **the type, width and nullability of a column.** `HarnessColumnTypesMatchProductionTest` holds `tests/Support` to zero divergences
 *   of kind or width, `TheHarnessKeepsLaravelsStringLengthTest` to the declared length and `FixturesKeepProductionsNullabilityTest` to
 *   production's nullability. Asking it again here would mean a second copy of the rules, which is what {@see ColumnTypeFidelity} exists
 *   to prevent.
 * - **whether an owner declares EVERY column production declares.** {@see \Tests\Support\ProviderFulfillmentsTable} deliberately leaves
 *   out the money block, whose precision one migration states and another widens, and `generation`, so that a test may hold two
 *   shipments of one order. A narrower owner is a decision, and that class states its own. The three per-table guards each assert the
 *   completeness their own table needs, which is the question that is not shared.
 */
class EveryTableAnOwnerClassOwnsIsOwnedInFactTest extends TestCase
{
    /**
     * The tables this guard was written against. A canary, not a ceiling: a fifth owner needs no entry here and is covered by every
     * case below the moment it lands. What it catches is the discovery itself going quiet -- a renamed method, a moved directory -- and
     * leaving a guard that iterates over nothing and passes.
     */
    private const OWNED_WHEN_THIS_WAS_WRITTEN = [
        'digital_product_variations',
        'provider_fulfillments',
        'system_tax_setups',
        'taxes',
    ];

    /**
     * Files other than the owner that may declare an owned table, each with the reason.
     *
     * Only the per-table guards, which plant a narrow table on purpose to prove the owner WIDENS one rather than leaving it to shadow
     * the correct shape, and this guard, which does the same for every owner at once. A fixture cannot be added here to keep a copy of
     * a table: that is the defect all four owners were written to end.
     *
     * @var array<string, array<string, string>>
     */
    private const MAY_ALSO_DECLARE_IT = [
        'system_tax_setups' => [
            'tests/Unit/Architecture/OneFixtureDeclaresSystemTaxSetupsTest.php' => 'plants a three-column table, to prove the widening',
        ],
        'digital_product_variations' => [
            'tests/Unit/Architecture/OneFixtureDeclaresDigitalProductVariationsTest.php' => 'plants a two-column table, to prove the widening',
        ],
    ];

    /**
     * The columns an owner cannot add to a table that already stands, each with the reason it cannot.
     *
     * Both are NOT NULL with no default, which is what MySQL refuses to add to a table that may already hold rows. A table absent from
     * this list excludes nothing: a new owner that cannot widen a column states it here, beside the two that already do.
     *
     * @var array<string, list<string>>
     */
    private const NOT_ADDED_TO_A_TABLE_THAT_STANDS = [
        'taxes' => ['name'],
        'digital_product_variations' => ['product_id'],
    ];

    /**
     * The three columns {@see ColumnTypeFidelity::production()} cannot see, because `$table->id()` and `$table->timestamps()` name no
     * column for a scanner to read. They are production's all the same, in every one of these tables.
     */
    private const NAMED_BY_NO_DECLARATION = ['id', 'created_at', 'updated_at'];

    public function test_the_owners_are_found_and_each_one_names_a_single_table(): void
    {
        $owners = $this->owners();

        $tables = array_values(array_map(static fn (array $owner): string => $owner['table'], $owners));
        sort($tables);

        $this->assertSame(
            [],
            array_values(array_diff(self::OWNED_WHEN_THIS_WAS_WRITTEN, $tables)),
            "The discovery no longer finds an owner it was written against, so every case in this file is now asking its question of\n"
            . "fewer tables than it was. Found: " . implode(', ', $tables),
        );

        $withoutAnEntryPoint = [];
        foreach ($owners as $class => $owner) {
            if ($owner['entryPoint'] === null) {
                $withoutAnEntryPoint[] = $class;
            }
        }

        $this->assertSame(
            [],
            $withoutAnEntryPoint,
            'these classes declare a table and offer no way to build it, so no fixture can use them: ' . implode(', ', $withoutAnEntryPoint),
        );
    }

    public function test_no_other_file_under_tests_declares_an_owned_table(): void
    {
        $owners = $this->owners();
        $declaredElsewhere = [];

        foreach ($this->everyTestFile() as $path) {
            $relative = substr($path, strlen(base_path()) + 1);
            $source = (string) file_get_contents($path);

            foreach ($owners as $owner) {
                $table = $owner['table'];
                if ($relative === $owner['file'] || isset(self::MAY_ALSO_DECLARE_IT[$table][$relative]) || $relative === $this->ownFile()) {
                    continue;
                }

                if (preg_match('/Schema::create\(\s*[\'"]' . preg_quote($table, '/') . '[\'"]/', $source) === 1) {
                    $declaredElsewhere[] = $relative . ' declares ' . $table;
                }
            }
        }

        sort($declaredElsewhere);

        $this->assertSame(
            [],
            $declaredElsewhere,
            "These files declare a table that a class in tests/Support owns. Whichever declaration runs FIRST wins, so a second one is a\n"
            . "shape that may silently stand in for production's. Call the owner instead:\n  " . implode("\n  ", $declaredElsewhere),
        );
    }

    public function test_every_column_an_owner_declares_is_a_column_its_migration_declares(): void
    {
        $production = ColumnTypeFidelity::production();
        $invented = [];

        foreach ($this->owners() as $class => $owner) {
            foreach ($this->shapeOf($class, $owner['table']) as $column) {
                if (in_array($column, self::NAMED_BY_NO_DECLARATION, true)) {
                    continue;
                }

                if (!isset($production[$owner['table'] . '.' . $column])) {
                    $invented[] = $class . ' declares ' . $owner['table'] . '.' . $column;
                }
            }
        }

        sort($invented);

        $this->assertSame(
            [],
            $invented,
            "An owner declares a column no migration of this repository declares, so a test can write a row production could not hold,\n"
            . "or read a column the application never named:\n  " . implode("\n  ", $invented),
        );
    }

    public function test_a_narrow_table_built_first_ends_with_the_owners_whole_shape(): void
    {
        $shadowed = [];

        foreach ($this->owners() as $class => $owner) {
            $table = $owner['table'];
            $whole = $this->shapeOf($class, $table);

            Schema::dropIfExists($table);
            Schema::create($table, static function (Blueprint $narrow): void {
                $narrow->id();
            });
            $class::{$owner['entryPoint']}();

            $missing = array_values(array_diff($whole, Schema::getColumnListing($table)));
            sort($missing);

            $expected = self::NOT_ADDED_TO_A_TABLE_THAT_STANDS[$table] ?? [];
            sort($expected);

            if ($missing !== $expected) {
                $shadowed[] = $table . ': ' . ($missing === [] ? 'nothing is missing' : 'missing ' . implode(', ', $missing))
                    . ', where this guard states ' . ($expected === [] ? 'nothing' : implode(', ', $expected));
            }
        }

        $this->assertSame(
            [],
            $shadowed,
            "A fixture that got to one of these tables first is still shadowing the owner's shape, or the owner now widens a column this\n"
            . "guard says it cannot. Either the entry point or the reason in NOT_ADDED_TO_A_TABLE_THAT_STANDS has moved:\n  "
            . implode("\n  ", $shadowed),
        );
    }

    /** An owner nobody calls is a shape nothing uses, and the fixtures it was written for are declaring the table some other way. */
    public function test_every_owner_is_called_by_something(): void
    {
        $owners = $this->owners();
        $uncalled = [];

        foreach ($owners as $class => $owner) {
            $short = substr($class, strrpos($class, '\\') + 1);
            $call = $short . '::' . $owner['entryPoint'] . '(';

            $callers = 0;
            foreach ($this->everyTestFile() as $path) {
                $relative = substr($path, strlen(base_path()) + 1);
                if ($relative === $owner['file'] || $relative === $this->ownFile()) {
                    continue;
                }

                if (str_contains((string) file_get_contents($path), $call)) {
                    $callers++;
                }
            }

            if ($callers === 0) {
                $uncalled[] = $call;
            }
        }

        $this->assertSame([], $uncalled, 'nothing under tests/ calls these: ' . implode(', ', $uncalled));
    }

    /**
     * What a class's own `declare()` builds, read off a built table rather than off its source.
     *
     * @return list<string>
     */
    private function shapeOf(string $class, string $table): array
    {
        Schema::dropIfExists($table);
        Schema::create($table, static function (Blueprint $blueprint) use ($class): void {
            $class::declare($blueprint);
        });

        $columns = Schema::getColumnListing($table);
        sort($columns);

        return $columns;
    }

    /**
     * Every class under `tests/Support` that owns a table: one that states production's shape in `declare()` and offers a way to build
     * it. The table is the one its own `Schema::create` names, and a class that names two is no owner.
     *
     * @return array<class-string, array{table: string, file: string, entryPoint: string|null}>
     */
    private function owners(): array
    {
        $owners = [];

        foreach (glob(base_path('tests/Support/*.php')) ?: [] as $path) {
            $source = (string) file_get_contents($path);
            if (!str_contains($source, 'public static function declare(Blueprint $table)')) {
                continue;
            }

            preg_match_all('/Schema::create\(\s*[\'"]([a-z0-9_]+)[\'"]/', $source, $named);
            $tables = array_values(array_unique($named[1]));
            if (count($tables) !== 1) {
                continue;
            }

            $class = 'Tests\\Support\\' . basename($path, '.php');
            $entryPoint = null;
            foreach (['createOnceAndWiden', 'createFresh'] as $candidate) {
                if (method_exists($class, $candidate)) {
                    $entryPoint = $candidate;
                    break;
                }
            }

            $owners[$class] = [
                'table' => $tables[0],
                'file' => 'tests/Support/' . basename($path),
                'entryPoint' => $entryPoint,
            ];
        }

        return $owners;
    }

    private function ownFile(): string
    {
        return 'tests/Unit/Architecture/' . basename(__FILE__);
    }

    /** @return list<string> */
    private function everyTestFile(): array
    {
        $files = [];
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('tests')));
        foreach ($walk as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
