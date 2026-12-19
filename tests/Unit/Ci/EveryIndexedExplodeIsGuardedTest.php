<?php

namespace Tests\Unit\Ci;

use Tests\TestCase;

/**
 * Every `explode()` whose result is read past `[0]` is either counted first or null-coalesced.
 *
 * `explode(' - ', $value)` returns at least one element always and two only when the separator was there, so `$parts[1]` of a value a
 * person can type is `Undefined array key 1` -- an `ErrorException` under `HandleExceptions::handleError`, and so a 500 rather than a
 * refusal. The family is invisible on the screens that have it: each of these filters is fed by a date picker that always sends both
 * days, so every real click works and only a hand-typed or copied URL shows the hole.
 *
 * Measured on 2026-12-19, through the routes themselves, before anything was written. Three screens had no guard at all -- both restock
 * exports and the blog admin list -- and each answered one of two different exceptions depending on the value:
 *
 *     ?restock_date=1            InvalidFormatException: Not enough data available to satisfy format   -- at the [0] parse
 *     ?restock_date=01/15/2026   Undefined array key 1                                                 -- at the [1] parse
 *
 * All three now read the value through `App\Utils\DateRangeFilter::fromMDY()`, which counts the parts before it indexes them, so the
 * census reports one site where there were five and the two restock LISTS keep the refusal they always made.
 *
 * This test is the thing that keeps it closed. `docs/gcc/tools/which_explode_indexes_are_guarded.php` reports every assignment in `app/`
 * and `Modules/` whose variable is later indexed at 1 or higher inside the same function, and says GUARDED when `count($var)` stands
 * between the two, or when the read itself carries `??`. Those are the two things this tree actually does. A site guarded a third way
 * would be reported UNGUARDED and belongs in ACCOUNTED_FOR below with the reason reading the code gives; a new unguarded site that is in
 * neither fails this test.
 *
 * Function-bounded on purpose. A first run used a fixed line window and reported `Admin\Product\ProductController` line 1384 twice, once
 * under each of the two methods whose local `$dates` it could not tell apart.
 */
class EveryIndexedExplodeIsGuardedTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/which_explode_indexes_are_guarded.php';

    /**
     * The sites the census reports unguarded that reading the code says are not defects.
     *
     * @var list<array{file: string, line: int, why: string}>
     */
    private const ACCOUNTED_FOR = [
        [
            'file' => 'app/Repositories/CustomerRepository.php',
            'line' => 112,
            'why' => 'the repository splits `$filters[\'order_date\']` itself, and every caller that can put a date in that key has '
                . 'already parsed it: `Admin\Customer\CustomerController::index` refuses an unreadable range with the '
                . '`Invalid_date_range_format` toast before the call (line 99), `::exportList` passes the key only when its own '
                . '`getDateRangeInMDY()` returned two days and re-joins those two (line 406, with the comment that says so), and '
                . '`DashboardController` sets no `order_date` at all. Reached with a bad value it would be the same 500 as the three '
                . 'screens above, so this row is defence the callers already provide and not a guard the method has. Collapsing it onto '
                . 'DateRangeFilter, and with it the five duplicated `createFromFormat` pairs in that controller, is worth doing and is '
                . 'not done here: it would change six call sites that no test drives for their dates.',
        ],
    ];

    public function test_the_census_tool_is_in_the_tree(): void
    {
        $this->assertFileExists(base_path(self::TOOL), 'the census this test reads is part of the repository, not a session\'s scratchpad');
    }

    public function test_every_unguarded_indexed_explode_is_accounted_for(): void
    {
        $reported = $this->census();

        $unguarded = array_values(array_filter($reported, static fn (array $site): bool => !$site['guarded']));
        $accountedFor = array_map(
            static fn (array $row): string => $row['file'] . ':' . $row['line'],
            self::ACCOUNTED_FOR,
        );

        $unexplained = array_values(array_diff(
            array_map(static fn (array $site): string => $site['file'] . ':' . $site['line'], $unguarded),
            $accountedFor,
        ));

        $this->assertSame(
            [],
            $unexplained,
            "An explode() result is read past [0] with nothing asking how many parts came back:\n  "
            . implode("\n  ", $unexplained)
            . "\n\nEither count the parts first, read the index with ??, or read the value through App\\Utils\\DateRangeFilter when it is "
            . 'a date range. If it cannot be reached with a short value, add it to ACCOUNTED_FOR with the reason.',
        );
    }

    public function test_no_accounted_for_row_has_quietly_been_fixed(): void
    {
        $unguarded = array_map(
            static fn (array $site): string => $site['file'] . ':' . $site['line'],
            array_values(array_filter($this->census(), static fn (array $site): bool => !$site['guarded'])),
        );

        foreach (self::ACCOUNTED_FOR as $row) {
            $this->assertContains(
                $row['file'] . ':' . $row['line'],
                $unguarded,
                $row['file'] . ':' . $row['line'] . ' is written out here as unguarded-but-safe and the census no longer reports it. '
                . 'If it was guarded, or the line moved, take the row out rather than leaving a reason for something that is not there.',
            );
        }
    }

    /**
     * The one reader every date filter goes through must itself count before it indexes, or the family reopens behind it.
     */
    public function test_the_shared_date_reader_is_one_of_the_guarded_sites(): void
    {
        $guarded = array_map(
            static fn (array $site): string => $site['file'],
            array_values(array_filter($this->census(), static fn (array $site): bool => $site['guarded'])),
        );

        $this->assertContains('app/Utils/DateRangeFilter.php', $guarded);
    }

    /** @return list<array{file: string, line: int, variable: string, guarded: bool, reads: list<array{line: int, index: int, source: string}>}> */
    private function census(): array
    {
        $output = [];
        $status = 0;
        exec(sprintf('cd %s && php %s --json 2>&1', escapeshellarg(base_path()), escapeshellarg(self::TOOL)), $output, $status);

        $this->assertSame(0, $status, "the census did not run:\n" . implode("\n", $output));

        $decoded = json_decode(implode("\n", $output), true);
        $this->assertIsArray($decoded, "the census did not answer JSON:\n" . implode("\n", $output));

        return $decoded;
    }
}
