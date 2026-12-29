<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Which test directories run with the database connection in STRICT mode, and for every one that does not, the measured reason (M2-15).
 *
 * `CiEveryTestDirectoryRunsOnARealEngineTest` is this guard's twin: it asks whether a directory ever meets a real engine. That is not the
 * same question. `config/database.php` sets `strict => false`, which makes Laravel set `sql_mode='NO_ENGINE_SUBSTITUTION'` for the session
 * and so REMOVES `ONLY_FULL_GROUP_BY` even on a MySQL 8 server whose own global default includes it. So a directory can run green on MySQL 8
 * and MariaDB 11.4.2 all day and still hold statements a strict server refuses with error 1055. `DB_STRICT_TESTS=1`
 * ({@see \Tests\CreatesApplication}) is what turns that back on, and only the four strict-mode jobs set it.
 *
 * M2-15 asks for "a strict-mode run of the GCC groups", and the card recording that said the job "omits Storefront, Catalog, Staff scope and
 * platform tests". Read against the workflow, that had drifted in both directions: `tests/Feature/Catalog` and `tests/Feature/Catalogue` are
 * in the job now, and the real list of what is outside it is 24 directories, not four. More to the point, "omits" is not a reason. A gate's
 * coverage list is only worth having if each hole has a measured cause, because the three causes need three different answers: a directory
 * that is **ready** needs one line of YAML, a directory that is **blocked** needs code changed first, and a directory **nobody has run**
 * needs somebody to run it.
 *
 * So each is declared with one of those three states and the measurement behind it, and the declaration is enforced in both
 * directions: a directory that joins a strict job must come off this list, and a directory added to the tree must be put on it.
 *
 * **The five READY directories have now been APPENDED to the job** (`tests/Feature/Queue`, `tests/Feature/Reports`,
 * `tests/Feature/Retention`, `tests/Unit/Ci`, `tests/Unit/Storefront`), and not one declaration left says `ready:`.
 * Appended is the operative word: the comment above that YAML key records four merges each writing their own `run:`, with YAML keeping only
 * the last of a duplicated mapping key, which silently took eighteen directories out of strict mode. A directory joins this job by being
 * added to the ONE existing key, never by a second key, and `test_every_test_directory_is_in_a_strict_mode_job_or_says_why_not` is what
 * notices if a merge drops the union again -- it would report the lost directories as undeclared.
 *
 * **Three more were appended on 2026-11-30**, the ones whose reasons called them a likely quick win because their `tests/Feature` twin was
 * already in the job: `tests/Unit/OperationalCosts` (229 tests, 830 assertions, 9.0s), `tests/Unit/Payments` (45, 220, 3.8s) and
 * `tests/Unit/SalesChannels` (139, 747,869, 4.1s), green first time under `DB_STRICT_TESTS=1` on MariaDB 10.11.14. Seventeen seconds for
 * three directories, which is the same order as the 68 the five above added -- the point of measuring rather than guessing is that a
 * directory is cheap or expensive and the reason says which.
 *
 * **And four more in the same round**, including the two the list had the most to say about: `tests/Feature/Seeders` (14 tests, 1,913
 * assertions, 4.1s), which the reason called "the directory most likely to be refused by a strict server, which makes it worth measuring
 * and not worth guessing" -- it was not refused at all; `tests/Feature/Currency` (8, 14, 0.8s), whose reason warned that it measures which
 * row an UNORDERED query returns first, which is true and is a question about ENGINES rather than about `sql_mode`: strict mode does not
 * reorder rows, so a pass here is a pass; and the accounting pair, `tests/Unit/Accounting` (132, 252, 0.03s) and `tests/Feature/Accounting`
 * (233, 1,237, 5m19s -- the only one of the seven that costs real time, and the figure a reader needs before adding more to this job).
 *
 * **The one BLOCKED declaration is gone, and it is gone the way the register intended: by changing the code.** `tests/Feature/StaffScope`
 * read "14 failures in 50 tests ... every one error 1055"; twelve statements in nine files carried them, they are repaired, and
 * the directory measures **778 tests, 0 failures, 21,182 assertions, 8m41s** under `DB_STRICT_TESTS=1` on MariaDB 10.11.14. It has its own
 * job (`tests-strict-mode-staff-scope`) rather than a line appended to the serial run, which measured 82.3 of its 110 minutes in run 682 and
 * whose own comment says to split rather than raise the bound. What was repaired, what each repair does and does not move, and the one
 * figure whose correction is the owner's, are in docs/gcc/audits/2026-11-30-strict-sql-staff-scope.
 *
 * **`tests/Feature/PlatformAdmin` and `tests/Feature/Storefront` came off the list in the same round**, which leaves no declaration that
 * names a GCC group. The platform directory was 23 failures and 13 errors of 1,140 tests, from four statements that repeat a `CASE` in
 * their GROUP BY -- MariaDB matches a selected expression to a grouped one structurally and refuses as soon as the `WHEN` has an `AND`.
 * Storefront, the hole M2-15 names ("five of the six journey stages live there"), is 5,266 tests and 0 failures in 32m54s, and had **two** errors, neither
 * of them `ONLY_FULL_GROUP_BY`: both are tests that deliberately measure what a LENIENT server does with a value it cannot hold, where a
 * strict one refuses instead -- a 32-character gateway reference in `orders.transaction_ref` (varchar(30), error 1406) and a 2099 moment
 * in `theme_versions.publish_at` (a TIMESTAMP, error 1292). Both assert that third behaviour now, which is the measured blast radius of
 * hardening `config/database.php` at those two columns: an order REFUSED where one is silently shortened today, and a theme schedule
 * refused where one silently becomes due.
 *
 * It reads files only: no database. That used to be the reason its twin listed `tests/Unit/Ci` as SQLite-only, and putting this very
 * directory into the strict job made that entry stale by the twin's own rule ("an entry that is covered by a real-engine path ... is an
 * error"), so the entry came off in the same commit. The two guards are coupled through the workflow and have to be moved together.
 */
class CiStrictModeCoverageIsDeclaredTest extends TestCase
{
    private const WORKFLOW = '.github/workflows/ci.yml';

    private const SUITES = ['tests/Feature', 'tests/Unit'];

    /** Measured here, green under strict mode, and waiting only for a line in the workflow. The counts are the proof. */
    private const READY = 'ready: ';

    /** Measured here and NOT green under strict mode. Code has to change before the directory can join the job. */
    private const BLOCKED = 'blocked: ';

    /** Not run under strict mode by anybody yet. The honest third state, and the one that must not be mistaken for either of the others. */
    private const NOT_MEASURED = 'not measured: ';

    /**
     * Every test directory outside the two strict-mode jobs, with the reason.
     *
     * Where a reason gives counts, they were measured on MariaDB 10.11.14 in a worktree on 2026-11-26 with
     * `DB_STRICT_TESTS=1 ... phpunit -c phpunit.mysql.xml <the directory's files>`. The pilot runs 11.4.2, which this container cannot be
     * given, so a green reading here is evidence that the SQL is acceptable to a strict MariaDB and not a substitute for the job itself.
     *
     * @var array<string, string>
     */
    private const NOT_IN_A_STRICT_MODE_JOB = [
        'tests/Feature/Concurrency' => self::NOT_MEASURED . 'it takes row locks and runs its own concurrent runner, so it is the one directory where a second engine setting could change what it measures rather than only whether it passes',
        'tests/Feature/DeepLink' => self::NOT_MEASURED . 'it reads no table at all and is listed SQLITE_ONLY by the real-engine guard, so strict mode cannot reach anything in it',
        'tests/Feature/Installation' => self::NOT_MEASURED . 'the pages of the installer are drawn before there is a database, and its test proves exactly that: the connection it is given leads nowhere, so strict mode has nothing to act on',
        'tests/Feature/Localization' => self::NOT_MEASURED . 'not run under strict mode here; it writes language files and needs the translate guards, which makes it a poor first candidate',
        'tests/Feature/MyFatoorah' => self::NOT_MEASURED . 'the gateway directory has its own real-engine group and was not read under strict mode here',
        'tests/Feature/Notifications' => self::NOT_MEASURED . 'not run under strict mode here; it belongs to the notification axis',
        'tests/Feature/Security' => self::BLOCKED . 'MEASURED 2026-11-30: 4,480 tests, 46 failures and 3 errors, and 4,480 tests with SIX failures after two repairs (18,018 assertions, 19m59s) (a fixture that declared `order_edit_histories.u_id` an integer where the migration says `uuid`, and the OTP resend writing a zero date into a nullable timestamp). The six that remain are one defect and it is the OWNER\'s: the mobile API accepts any `guest_id` a caller names and `carts.customer_id` is an integer, so `guest-1` is stored as owner 0 and two callers share a cart. Reproducer tests/Feature/Cart/AGuestIdThatIsNotANumberTest; three options costed in docs/gcc/tracker/owner-decisions.md item 13. This directory joins a strict job when that is decided. **TWO CLASSES OF IT DO RUN IN STRICT MODE from 2026-12-02**, by name rather than by directory, in the staff-scope job: `SellerAppCouponOwnershipTest` and `VendorPanelCouponOwnershipTest`, 86 tests / 364 assertions, green, no skips, 28s on MariaDB 10.11.14 -- I2-05 asks for exactly those two on a strict server and the rest of the directory cannot go while the guest_id question is open. Named files do not make their directory covered for this guard, which is why this entry is still true',
        'tests/Unit/Money' => self::NOT_MEASURED . 'it opens no connection at all -- DecimalAmountTest extends PHPUnit\'s own TestCase and compares decimal text -- so a strict connection setting cannot reach anything in it; listed SQLITE_ONLY by the real-engine guard for the same reason',
        'tests/Unit/Deploy' => self::NOT_MEASURED . 'deployment tooling on the file system; it needs strace and root, which only the SQLite job provides, so it is SQLITE_ONLY by its twin guard and strict mode has nothing to act on',
        'tests/Unit/MyFatoorah' => self::NOT_MEASURED . 'not run under strict mode here; the gateway unit tests were not read',
    ];

    /**
     * What the staff scope directory was BLOCKED by, and what each of those statements has to say now.
     *
     * The entry read: "three of its report files are 14 failures in 50 tests under strict mode on MariaDB 10.11.14, every one error 1055
     * on `order_transactions.created_at` or its siblings". **Twelve statements in nine files** carried it, and the whole-directory run
     * found two shapes the three report files never reached: a select naming date parts its GROUP BY does not (6 statements, error 1055), a
     * `select *` over a GROUP BY (2, error 1055), a correlated subquery under a grouping that does not name the row it correlates on
     * (1, error 1055), a single-row aggregate sorted by `created_at` (2, error **1140**), and an import writing `''` into integer columns
     * (1, error **1366** -- not a GROUP BY problem at all, STRICT_TRANS_TABLES). Repaired and measured in
     * docs/gcc/audits/2026-11-30-strict-sql-staff-scope, where every figure that does and does not move is written down;
     * `test_the_directory_that_was_blocked_is_in_a_job_and_its_statements_are_repaired` keeps the repairs in place, because the only thing
     * worse than a blocked directory is one that was unblocked and quietly broke again.
     *
     * `tests/Feature/PlatformAdmin` came off the list in the same pass, and its NOT MEASURED reason was right about where to look: "the
     * platform overview reads the same money reports the staff scope does, so it is a likely second instance of the 1055". It was a
     * DIFFERENT instance -- four statements that repeat a `CASE` in their GROUP BY, which MariaDB matches structurally and refuses as soon
     * as the `WHEN` has an `AND` -- and 23 failures and 13 errors of 1,140 tests. Both directories are in one job, 1,922 tests.

     *
     * @var array<string, array{must_say: string, must_not_say: string}>
     */
    private const STATEMENTS_THAT_BLOCKED_THE_STAFF_SCOPE = [
        'app/Repositories/OrderTransactionRepository.php' => [
            // It selected YEAR, MONTH, DAY and DAYNAME whatever it grouped by. Now each grouping selects its own parts and no others.
            'must_say' => "'day_of_week' => 'DAYNAME(created_at) day_of_week'",
            'must_not_say' => 'YEAR(created_at) year, MONTH(created_at) month,DAY(created_at) day,DAYNAME(created_at) day_of_week',
        ],
        'app/Repositories/OrderRepository.php' => [
            // The one statement whose arbitrary value could not simply be dropped: the chart of a month reads `day`.
            //
            // **The round-8 repair of this statement was SUPERSEDED on 2026-11-30, not reverted, and this pin follows it.** That repair
            // made the select `MIN(DAY(created_at)) day` while the grouping stayed `year, month, day_of_week`: legal, deterministic,
            // and still one row per weekday rather than per date. The owner then took option 8A of
            // `docs/gcc/OPEN-FINANCIAL-DECISIONS.md` -- group by the day as well -- which gives each date its own takings AND makes
            // `DAY(created_at)` a grouped expression, so the aggregate is no longer needed for legality. The invariant this test
            // protects is unchanged and is the only one that matters to a strict server: EVERY DATE PART THE SELECT NAMES IS IN THE
            // GROUP BY. So the grouping is what is pinned now, and what must not come back is the grouping that left `day` out of it,
            // which is the shape error 1055 refused.
            //
            // Two regressions are possible here and they are fenced in two places, because this register holds ONE forbidden shape
            // per file. The one that belongs here is the strict-server one: the grouping that leaves `day` out, which is what 1055
            // refused. The other -- re-adding `MIN(DAY(created_at)) day`, which is legal but puts a whole weekday's takings back
            // under one date -- is forbidden by `MoneyReportsGroupOnlyWhatTheySelectTest`, where a reporting regression belongs.
            'must_say' => "->groupby('year', 'month', 'day', 'day_of_week')",
            'must_not_say' => "->groupby('year', 'month', 'day_of_week')",
        ],
        'app/Http/Controllers/Admin/TransactionReportController.php' => [
            'must_say' => "selectRaw('order_id, sum(qty*price) as order_details_sum_price",
            'must_not_say' => 'selectRaw("*, sum(qty*price)',
        ],
        'app/Http/Controllers/Vendor/TransactionReportController.php' => [
            'must_say' => "selectRaw('order_id, sum(qty*price) as order_details_sum_price",
            'must_not_say' => 'selectRaw("*, sum(qty*price)',
        ],
        'app/Http/Controllers/Admin/VendorProductSaleReportController.php' => [
            'must_say' => 'the export\'s view (file-exports/vendor-report)',
            'must_not_say' => "withSum('details', 'tax')",
        ],
        'app/Http/Controllers/Admin/ReportController.php' => [
            // Four statements, one per sum of the vendor earning report, each grouped by its owner's id.
            'must_say' => "orderByRaw('max(created_at) desc')",
            'must_not_say' => 'as discount_amount, seller_id, YEAR(created_at)',
        ],
        // And what the platform admin directory was NOT MEASURED for, found by measuring it: three statements of the platform summary and
        // one of the settlement report group by an expression MariaDB's matcher cannot match to the one they select. They group by the name
        // the select gives instead -- see tests/Feature/PlatformAdmin/MarketFiguresGroupByOutputNamesTest for the premise that makes that safe.
        'app/Services/PlatformAdmin/PlatformMarketFigures.php' => [
            'must_say' => "->groupBy('market', 'entity_id', 'currency')",
            'must_not_say' => '->groupBy(DB::raw($currency))',
        ],
        'app/Services/PlatformAdmin/PlatformSettlementFigures.php' => [
            'must_say' => "->groupBy('legal_entity_id', 'settled_currency')",
            'must_not_say' => "->groupBy('legal_entity_id', DB::raw(\$currency))",
        ],
        'app/Services/ProductService.php' => [
            'must_say' => "'sub_category_id' => (int) \$collection['sub_category_id'],",
            'must_not_say' => "'sub_category_id' => \$collection['sub_category_id'],",
        ],
    ];

    /**
     * The two single-row aggregates of the wallet and loyalty report screens, which were sorted by `created_at` with no GROUP BY.
     *
     * That is error 1140 and not 1055 -- "mixing of GROUP columns with no GROUP columns is illegal if there is no GROUP BY clause" -- and
     * it is checked by reading the statement rather than the file, because `latest()` is right everywhere else in both repositories.
     *
     * @var list<string>
     */
    private const SINGLE_ROW_AGGREGATES = [
        'app/Repositories/WalletTransactionRepository.php',
        'app/Repositories/LoyaltyPointTransactionRepository.php',
    ];

    public function test_every_test_directory_is_in_a_strict_mode_job_or_says_why_not(): void
    {
        $covered = $this->strictModePaths();
        $this->assertNotEmpty($covered, 'no strict-mode path was found in the workflow, so this guard proved nothing');

        $undeclared = [];

        foreach (self::SUITES as $suite) {
            foreach ($this->childrenOf(path: $suite) as $directory) {
                if (!$this->isCovered(path: $directory, covered: $covered) && !isset(self::NOT_IN_A_STRICT_MODE_JOB[$directory])) {
                    $undeclared[] = $directory;
                }
            }
        }

        sort($undeclared);

        $this->assertSame(
            [],
            $undeclared,
            "These test directories run in no strict-mode job and this register does not say why:\n  " . implode("\n  ", $undeclared)
            . "\n\nAdd the directory to the strict-mode job in " . self::WORKFLOW . ', or declare it in NOT_IN_A_STRICT_MODE_JOB with a measured reason.',
        );
    }

    /** The other direction: a declaration for a directory that has since joined a strict job, or that no longer exists, is stale. */
    public function test_no_declaration_names_a_directory_that_is_covered_or_gone(): void
    {
        $covered = $this->strictModePaths();
        $stale = [];

        foreach (array_keys(self::NOT_IN_A_STRICT_MODE_JOB) as $directory) {
            if ($this->isCovered(path: $directory, covered: $covered)) {
                $stale[] = $directory . ' (now runs in a strict-mode job: take it off this list)';
            } elseif (!is_dir($this->repositoryRoot() . '/' . $directory)) {
                $stale[] = $directory . ' (no longer in the tree)';
            }
        }

        $this->assertSame([], $stale, "Stale entries in NOT_IN_A_STRICT_MODE_JOB:\n  " . implode("\n  ", $stale));
    }

    public function test_every_reason_names_one_of_the_three_states_and_is_a_sentence(): void
    {
        foreach (self::NOT_IN_A_STRICT_MODE_JOB as $directory => $reason) {
            $this->assertTrue(
                str_starts_with($reason, self::READY) || str_starts_with($reason, self::BLOCKED) || str_starts_with($reason, self::NOT_MEASURED),
                "{$directory} must say whether it is ready, blocked or not measured: those three need three different answers",
            );
            $this->assertGreaterThan(80, strlen($reason), "{$directory} needs a reason somebody can act on, not a label");
        }
    }

    /**
     * The directory that WAS blocked is in a strict-mode job, and the eight statements that blocked it are still repaired.
     *
     * The existing characterisation of the first family ({@see \Tests\Feature\Reports\ReportGroupingMatchesWhatItSelectsTest}) describes a
     * DIFFERENT shape -- `group by DATE_FORMAT(created_at, '%M')` with `order by created_at` -- across eleven call sites. These are the
     * second family and its two neighbours, repaired and measured in docs/gcc/audits/2026-11-30-strict-sql-staff-scope: the figures that
     * do and do not change are written down there, and one that would change is an open question for the owner rather than a repair.
     *
     * The behavioural proof is the job this test asserts the directory is in, plus
     * {@see \Tests\Feature\Reports\MoneyReportsGroupOnlyWhatTheySelectTest} for the two repositories' own figures. What this adds is that
     * a revert of any one of the eight is loud.
     */
    public function test_the_directory_that_was_blocked_is_in_a_job_and_its_statements_are_repaired(): void
    {
        $this->assertTrue(
            $this->isCovered(path: 'tests/Feature/StaffScope', covered: $this->strictModePaths()),
            'tests/Feature/StaffScope was measured strict-clean (778 tests, 0 failures, MariaDB 10.11.14) and belongs in a strict-mode job',
        );

        $wrong = [];

        foreach (self::STATEMENTS_THAT_BLOCKED_THE_STAFF_SCOPE as $file => $shape) {
            $source = (string) file_get_contents($this->repositoryRoot() . '/' . $file);

            if (!str_contains($source, $shape['must_say'])) {
                $wrong[] = $file . ' no longer says "' . $shape['must_say'] . '"';
            }

            if (str_contains($source, $shape['must_not_say'])) {
                $wrong[] = $file . ' says "' . $shape['must_not_say'] . '" again, which a strict server refuses';
            }
        }

        $this->assertSame(
            [],
            $wrong,
            "A statement a strict server refuses is back, and the staff scope job will be red rather than this test:\n  "
            . implode("\n  ", $wrong),
        );

        // And the premise of the whole register, so this does not pass merely because the strings survived: the application's own
        // connection is still lenient and the test connection is the strict one. If that is ever hardened, every reading here changes.
        $this->assertStringContainsString(
            "'strict' => false",
            (string) file_get_contents($this->repositoryRoot() . '/config/database.php'),
            'the register assumes the application connection is lenient and the test connection is the strict one; both halves have to stay true',
        );
    }

    /** The two aggregates with no GROUP BY: a sort of them is error 1140, and `latest()` is right everywhere else in both files. */
    public function test_the_single_row_aggregates_of_the_wallet_and_loyalty_reports_are_not_sorted(): void
    {
        foreach (self::SINGLE_ROW_AGGREGATES as $file) {
            $source = (string) file_get_contents($this->repositoryRoot() . '/' . $file);
            $start = strpos($source, "selectRaw('sum(credit) as total_credit, sum(debit) as total_debit')");

            $this->assertNotFalse($start, $file . ' no longer holds the single-row aggregate this test is about');

            $end = strpos($source, ';', $start);
            $statement = substr($source, $start, (int) $end - $start);

            $this->assertStringNotContainsString(
                'latest(',
                $statement,
                $file . ' sorts an aggregate with no GROUP BY by a column that group does not name: error 1140 on a strict server, '
                . 'and the wallet or loyalty report screen is a 500',
            );
        }
    }

    /** If the strict-mode jobs stopped setting DB_STRICT_TESTS, every reading in this register would be a reading of an ordinary run. */
    public function test_every_strict_mode_job_really_puts_the_connection_in_strict_mode(): void
    {
        $workflow = (string) file_get_contents($this->repositoryRoot() . '/' . self::WORKFLOW);

        $this->assertSame(
            5,
            substr_count($workflow, "DB_STRICT_TESTS: '1'"),
            'five jobs put the test connection in strict mode (the serial run, the wallet run, the staff scope and platform run, the '
            . 'storefront run and the migration apply-and-rollback run); one more or one fewer changes what this register covers, so it '
            . 'is declared here',
        );

        $this->assertStringContainsString(
            "database.connections.mysql.strict', true",
            (string) file_get_contents($this->repositoryRoot() . '/tests/CreatesApplication.php'),
            'DB_STRICT_TESTS is only a name until CreatesApplication acts on it',
        );
    }

    /** @return list<string> the test paths given to a job that sets DB_STRICT_TESTS */
    private function strictModePaths(): array
    {
        $lines = file($this->repositoryRoot() . '/' . self::WORKFLOW, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines, 'the CI workflow could not be read');

        $paths = [];

        foreach ($this->jobBlocks(lines: $lines) as $block) {
            $code = array_filter($block, static fn (string $line): bool => !str_starts_with(ltrim($line), '#'));

            if (!str_contains(implode("\n", $code), "DB_STRICT_TESTS: '1'")) {
                continue;
            }

            foreach ($code as $line) {
                foreach (preg_split('/\s+/', trim($line)) ?: [] as $token) {
                    if (preg_match('#^tests/[A-Za-z0-9_./-]+$#', $token) === 1) {
                        $paths[] = rtrim($token, '/');
                    }
                }
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * The lines of each job, by name, split at the two-space keys under `jobs:` — the same reading its twin guard does, because a job's
     * `env:` and its `run:` are only in the same job by virtue of this block.
     *
     * @param  list<string>  $lines
     * @return array<string, list<string>>
     */
    private function jobBlocks(array $lines): array
    {
        $blocks = [];
        $current = null;
        $inJobs = false;

        foreach ($lines as $line) {
            if (preg_match('/^jobs:\s*$/', $line) === 1) {
                $inJobs = true;

                continue;
            }

            if (!$inJobs) {
                continue;
            }

            if (preg_match('/^  ([A-Za-z0-9_-]+):\s*$/', $line, $found) === 1) {
                $current = $found[1];
                $blocks[$current] = [];

                continue;
            }

            if ($current !== null) {
                $blocks[$current][] = $line;
            }
        }

        return $blocks;
    }

    /** @param list<string> $covered */
    private function isCovered(string $path, array $covered): bool
    {
        foreach ($covered as $one) {
            if ($one === $path || str_starts_with($path . '/', $one . '/')) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the directories directly under this suite, which is the granularity the workflow's paths are written at */
    private function childrenOf(string $path): array
    {
        $children = [];

        foreach (scandir($this->repositoryRoot() . '/' . $path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_dir($this->repositoryRoot() . '/' . $path . '/' . $entry)) {
                $children[] = $path . '/' . $entry;
            }
        }

        return $children;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
