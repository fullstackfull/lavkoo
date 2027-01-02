<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The cells of the strict-mode job are still the whole list the one cell used to run (M1-16, M2-15).
 *
 * ## The failure this ends
 *
 * `tests-strict-mode` ran 51 test paths in one phpunit, and in run 925 (`47734959031`, head `6f5f2129`) it reached its inner bound:
 * `TIMEOUT after 8400s in strict mode`, exit 124, no failure named. The workflow's own ceiling comment had already written down what to do
 * about that -- "split the path list into two matrix entries ... which halves the wall clock instead of buying more of it" -- so the list is
 * now two. Since 2026-12-24 it is three: the larger cell was stopped at its bound again, on a slow runner, so the sales channels left it.
 *
 * A split list is a list that can LOSE a directory, silently, in exactly the way the step's own comment records happening once before: four
 * merges each wrote their own `run:` key, YAML kept the last, and eighteen directories left strict mode without anything going red. The
 * union is the thing worth pinning, so it is pinned here against the list as it stood before the split rather than against itself -- a test
 * that compared the cells to their own union would pass on empty ones.
 *
 * ## What is checked
 *
 * That the cells are DISJOINT (a directory run twice is wall clock paid twice for one answer), that their union is exactly
 * {@see self::THE_LIST_BEFORE_THE_SPLIT}, and that every path named still exists in the tree -- because a path that has been renamed stops
 * being covered and phpunit says nothing about an argument that matches no file.
 *
 * ## What this cannot prove
 *
 * That either cell finishes inside its bound. That is a statement about a run, and
 * {@see CiNoJobIsCancelledByItsOwnCeilingTest} is where the readings are recorded against the bounds. If a cell comes in near 110 minutes
 * the remedy is to move a directory from one list to another, which this test then holds to the same union.
 */
class CiStrictModeSplitRunsEveryDirectoryTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    /**
     * The 51 paths the single strict-mode cell ran, read off the `run:` key at `6f5f2129` -- the head whose run timed out and forced the
     * split. The order is that key's order. Nothing may leave this list without leaving it here too, with the reason.
     *
     * @var list<string>
     */
    private const THE_LIST_BEFORE_THE_SPLIT = [
        'tests/Feature/StrictModeTest.php',
        'tests/Feature/SalesChannels',
        'tests/Feature/OperationalCosts',
        'tests/Unit/Fulfillment',
        'tests/Feature/Fulfillment',
        'tests/Feature/SellerV3',
        'tests/Feature/Money',
        'tests/Feature/Customer',
        'tests/Feature/Marketing',
        'tests/Feature/Loyalty',
        'tests/Feature/Api',
        'tests/Feature/Auth',
        'tests/Feature/Blog',
        'tests/Feature/Cart',
        'tests/Feature/Checkout',
        'tests/Feature/Coupon',
        'tests/Feature/Inventory',
        'tests/Feature/Marketplace',
        'tests/Feature/Monitoring',
        'tests/Feature/Payment',
        'tests/Feature/Payments',
        'tests/Feature/Permissions',
        'tests/Feature/Pos',
        'tests/Feature/Referral',
        'tests/Feature/Refund',
        'tests/Feature/Web',
        'tests/Unit/Architecture',
        'tests/Unit/Customer',
        'tests/Unit/Http',
        'tests/Unit/Marketplace',
        'tests/Unit/PlatformAdmin',
        'tests/Unit/Security',
        'tests/Unit/Utils',
        'tests/Unit/Wallet',
        'tests/Feature/Catalog',
        'tests/Feature/Catalogue',
        'tests/Feature/Theme',
        'tests/Feature/Queue',
        'tests/Feature/Reports',
        'tests/Feature/Retention',
        'tests/Unit/Ci',
        'tests/Unit/Storefront',
        'tests/Unit/OperationalCosts',
        'tests/Unit/Payments',
        'tests/Unit/SalesChannels',
        'tests/Feature/Seeders',
        'tests/Feature/Currency',
        'tests/Unit/Accounting',
        'tests/Feature/Accounting',
        'tests/Feature/CustomerApi',
        'tests/Unit/Localization',
    ];

    /**
     * Directories the cells have gained SINCE the split, each one a deliberate addition rather than a drift. The union is pinned against
     * this list and the one above together, so a directory still cannot arrive in strict mode -- or leave it -- without being written down
     * here with its reason.
     *
     *   - `tests/Unit/Loyalty`: the points half of the one-writer census (E-03), added 2026-12-07 beside `tests/Unit/Wallet`, which the
     *     list above already carries. Both read source text and touch no database, so strict mode costs them nothing and their being run
     *     at all is the point.
     *   - `tests/Feature/Shipping`: what a customer pays for delivery, bounded at its ten writers, added 2026-12-09. It is here and not
     *     only in the lenient job because it writes and reads back two DECIMAL(40,20) money columns and INSERTs a `shipping_types` row,
     *     and strict mode is what refuses an INSERT that leaves a NOT NULL column with no default -- the failure SQLite hides. MEASURED
     *     on MariaDB 10.11.14 with DB_STRICT_TESTS=1 before it was named here: 35 tests, 51 assertions, green, 4.2s.
     *
     * @var list<string>
     */
    private const ADDED_SINCE_THE_SPLIT = [
        'tests/Feature/Banner',
        'tests/Unit/Catalog',
        'tests/Unit/Loyalty',
        'tests/Feature/Shipping',
        'tests/Unit/Theme',
        'tests/Feature/AdminPanel',
        'tests/Feature/DiscountShares',
        'tests/Feature/Performance',
        'tests/Feature/SellerCenter',
        'tests/Feature/Settings',
        'tests/Feature/TestWorld',
        'tests/Unit/Address',
        'tests/Unit/Ai',
        'tests/Unit/DiscountShares',
        'tests/Unit/TestWorld',
        'tests/Feature/Console',
        'tests/Feature/Vendor',
        'tests/Unit/Commerce',
        'tests/Unit/DeliveryMan',
        'tests/Feature/Dashboard',
        'tests/Unit/Reports',
        'tests/Feature/AI',
        'tests/Feature/Analytics',
        'tests/Feature/Deals',
        'tests/Feature/Support',
        'tests/Unit/Analytics',
        'tests/Feature/Profiles',
        'tests/Feature/CourierCash',
        'tests/Feature/Media',
        'tests/Feature/Orders',
        'tests/Feature/SellersSupervised',
        'tests/Feature/DirectSupply',
        'tests/Feature/Geography',
        'tests/Feature/Odoo',
        'tests/Feature/PaymentEngine',
        'tests/Feature/Wholesale',
        'tests/Unit/Odoo',
    ];

    public function test_the_job_declares_four_cells_and_each_names_the_part_it_runs(): void
    {
        $cells = $this->cells();

        $this->assertCount(
            4,
            $cells,
            'the strict-mode job is split in four; a fifth cell is welcome but it has to be declared here, or this test is measuring a '
            . 'shape the workflow no longer has',
        );

        foreach ($cells as $group => $paths) {
            $this->assertNotEmpty($paths, 'the cell "' . $group . '" names no test path, so it runs the whole suite or nothing at all');
        }
    }

    public function test_no_directory_is_in_two_cells(): void
    {
        $timesNamed = array_count_values(array_merge(...array_values($this->cells())));

        $this->assertSame(
            [],
            array_keys(array_filter($timesNamed, static fn (int $times): bool => $times > 1)),
            'a directory in two cells is wall clock paid twice for one answer, and the point of the split is wall clock',
        );
    }

    public function test_the_cells_together_are_the_list_the_one_cell_ran_and_what_has_been_added_since(): void
    {
        $together = array_merge(...array_values($this->cells()));

        sort($together);
        $expected = [...self::THE_LIST_BEFORE_THE_SPLIT, ...self::ADDED_SINCE_THE_SPLIT];
        sort($expected);

        $this->assertSame(
            $expected,
            $together,
            "The split has changed WHAT runs in strict mode, not only how it is divided. Lost from the cells:\n  "
            . implode("\n  ", array_diff($expected, $together))
            . "\nAdded to them without being recorded in ADDED_SINCE_THE_SPLIT:\n  "
            . implode("\n  ", array_diff($together, $expected)),
        );
    }

    public function test_nothing_is_recorded_as_added_that_the_one_cell_already_ran(): void
    {
        $this->assertSame(
            [],
            array_values(array_intersect(self::ADDED_SINCE_THE_SPLIT, self::THE_LIST_BEFORE_THE_SPLIT)),
            'a directory the single cell already ran is not an addition, and listing it as one hides whether it is still there',
        );
    }

    public function test_every_path_a_cell_names_is_a_path_that_exists(): void
    {
        $gone = [];

        foreach ($this->cells() as $group => $paths) {
            foreach ($paths as $path) {
                if (!file_exists($this->repositoryRoot() . '/' . $path)) {
                    $gone[] = $group . ': ' . $path;
                }
            }
        }

        $this->assertSame(
            [],
            $gone,
            "phpunit says nothing about an argument that matches no file, so a renamed directory stops being covered silently:\n  "
            . implode("\n  ", $gone),
        );
    }

    /**
     * The cells of the strict-mode job, as the workflow declares them: the `group` of each matrix entry against the test paths of its
     * `paths`.
     *
     * Read as text rather than through a YAML parser for the reason its sibling guards give: the thing being checked is what a reader of
     * this file sees, and a parser would quietly accept a second `paths` key that YAML resolves to the last one.
     *
     * @return array<string, list<string>>
     */
    private function cells(): array
    {
        $lines = file($this->repositoryRoot() . '/' . self::WORKFLOW, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines, 'the CI workflow could not be read');

        $inTheJob = false;
        $group = null;
        $readingPathsIndentedPast = null;
        $cells = [];

        foreach ($lines as $line) {
            if (preg_match('/^  ([A-Za-z0-9_-]+):\s*$/', $line, $found) === 1) {
                $inTheJob = $found[1] === 'tests-strict-mode';
                $group = null;
                $readingPathsIndentedPast = null;
                continue;
            }

            if (!$inTheJob || ltrim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }

            if (preg_match('/^(\s*)- group:\s*(.+?)\s*$/', $line, $found) === 1) {
                $group = $found[2];
                $cells[$group] = [];
                $readingPathsIndentedPast = null;
                continue;
            }

            // The paths of a cell are a block scalar: its lines are the ones indented PAST the `paths:` key that opened it, which is
            // what ends the reading at the next key of the matrix entry rather than at a guess about how far the list wraps. Read this
            // way and not with a YAML parser for the reason the sibling guards give: what is checked is what a reader of the file sees,
            // and comment lines in this job discuss the very directories the lists name.
            if (preg_match('/^(\s*)paths:\s*>-\s*$/', $line, $found) === 1) {
                $readingPathsIndentedPast = strlen($found[1]);
                continue;
            }

            if ($group === null || $readingPathsIndentedPast === null) {
                continue;
            }

            if (strlen($line) - strlen(ltrim($line)) <= $readingPathsIndentedPast) {
                $readingPathsIndentedPast = null;

                continue;
            }

            foreach (preg_split('/\s+/', trim($line)) ?: [] as $token) {
                if (preg_match('#^tests/[A-Za-z0-9_./-]+$#', $token) === 1) {
                    $cells[$group][] = rtrim($token, '/');
                }
            }
        }

        $this->assertNotSame([], $cells, 'the strict-mode job declares no matrix cell, so the split this test is about is not there');

        return $cells;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
