<?php

namespace Tests\Unit\Ci;

use Tests\TestCase;

/**
 * Every split result read past `[0]` -- `explode()`'s and `preg_split()`'s -- is either counted first or null-coalesced.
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
 * census reports one site where there were five and the two restock LISTS keep the refusal they always made. The fourth,
 * `CustomerRepository::getListWhereBetween`, went the same way when the admin customer panel's own six call sites collapsed onto that
 * reader, which is why the register below is empty: 24 sites with 4 unguarded on the morning of 2026-12-19, and by the evening 18 with
 * none -- 23 once `preg_split()`'s five joined them.
 *
 * This test is the thing that keeps it closed. `docs/gcc/tools/which_explode_indexes_are_guarded.php` reports every `explode()` or
 * `preg_split()` assignment in `app/` and `Modules/` whose variable is later indexed at 1 or higher inside the same function, and says
 * GUARDED when `count($var)` stands between the two, or when the read itself carries `??`. Those are the two things this tree actually
 * does. A site guarded a third way would be reported UNGUARDED and belongs in ACCOUNTED_FOR below with the reason reading the code gives;
 * a new unguarded site that is in neither fails this test.
 *
 * `preg_split()` joined the census the same day, because half a family watched is how the next one gets in. Its five sites were all
 * already guarded -- the two `DiskCollector` readers of `/proc/diskstats` and `/proc/self/mountinfo` by an explicit `count($fields) < 14`
 * and `< 3` with a `continue`, the other three by `??` on the read -- so it added nothing to fix and three more shapes to watch.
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
     * EMPTY, and that is the point: on 2026-12-19 the family closed outright. It held four unguarded sites that morning; three were real
     * 500s on their own routes and the fourth, `CustomerRepository::getListWhereBetween`, was unreachable with a short value only because
     * all three of its callers guarded it first. All four now read the value through {@see \App\Utils\DateRangeFilter}, so there is
     * nothing left to excuse. A row belongs here only when a site is reported unguarded AND reading the code shows it cannot be reached
     * with a value that has no second part -- with the reason, not merely the claim.
     *
     * @var list<array{file: string, line: int, why: string}>
     */
    private const ACCOUNTED_FOR = [];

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

        $accountedFor = array_map(
            static fn (array $row): string => $row['file'] . ':' . $row['line'],
            self::ACCOUNTED_FOR,
        );

        $this->assertSame(
            [],
            array_values(array_diff($accountedFor, $unguarded)),
            'a row here is written out as unguarded-but-safe and the census no longer reports it. If it was guarded, or the line moved, '
            . 'take the row out rather than leaving a reason standing for something that is not there.',
        );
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
