<?php

namespace Tests\Unit\Architecture;

use Tests\Support\ColumnTypeFidelity;
use Tests\TestCase;

/**
 * A fixture that builds one of these tables must declare EVERY column production declares for it, not a subset.
 *
 * ## The red this was written for, measured rather than recalled
 *
 * Run 50221813340 on `7bc402d1` failed three jobs -- the strict-mode MariaDB shard and both checkout shards, on MySQL 8
 * and MariaDB 11.4.2 -- and all three on one test and one cause:
 * `PDOException: SQLSTATE[42S22]: Column not found: 1054 Unknown column 'order_id' in 'where clause'`, raised at
 * `app/Repositories/OrderDetailsRewardsRepository.php:29` from the admin order-status route's loyalty read
 * (`app/Http/Controllers/Admin/Order/OrderController.php:821`). Production declares `order_id` -- it is in
 * `2025_07_24_104352_create_order_details_rewards_table.php` and `OrderManager` always supplies it -- so the gap was a
 * FIXTURE: `BuildsStorefrontRefundWorld` dropped the table and rebuilt it with four of production's columns, and every
 * world built on that one, the refund payout world included, then answered that read a 500.
 *
 * ## Why no guard saw it, and why SQLite could not
 *
 * The three fixture guards read what a declaration SAYS -- `HarnessColumnTypesMatchProductionTest` its type,
 * `FixturesKeepProductionsNullabilityTest` its nullability, `InlineTablesDoNotDivergeFurtherFromProductionTest` the
 * same for a test file's own `Schema::create` -- and a column that is not declared at all has nothing for them to read.
 *
 * SQLite cannot see it either, and that is the part worth keeping. Measured with a throwaway probe under the refund
 * payout world: the table came back as `id,order_details_id,reward_type,reward_amount,created_at,updated_at`, and
 * `DB::table('order_details_rewards')->where(['order_id' => 1])->first()` then answered **null, with no error at all**.
 * SQLite reads a double-quoted identifier it cannot resolve as a STRING LITERAL, so Laravel's `"order_id" = 1` is the
 * comparison `'order_id' = 1`, which is simply false. The whole suite is green on SQLite with the column missing; only
 * a real engine says 1054. So the half of the suite that runs on SQLite is blind to this entire family, and a guard
 * that reads the source is the only thing that is not.
 *
 * ## Why a named list and not every table
 *
 * A census over `tests/Support` on 2026-12-18 measured **3,940 columns missing across 341 file-and-table pairs** --
 * `orders` alone misses 57 of them in each of five files. A fixture declaring a SUBSET is the norm and is usually
 * right: a world builds the columns its own tests need. So "every column of every table" would be 3,940 rows of noise
 * and would not have caught this any sooner. What makes this table different is that every reader of it filters by
 * `order_id` or `order_details_id` and reads `reward_delivered`, so a world that omits one hands a 500 to any path
 * that touches rewards -- which is what happened. The list below is therefore the tables whose readers name their
 * columns in a WHERE, and it grows by one each time an engine job finds the next.
 *
 * ## What counts as building the table
 *
 * Only a call that CREATES it. `Schema::table('order_details_rewards', ...)` adds a column to a table already built --
 * `VendorOrderEditProductsTest` adds `reward_details` for one test of its own -- and an addition is partial by
 * definition, so requiring the whole shape of one would be a false reading. The scanner reads both the same way on
 * purpose, because a money precision is wrong wherever it is written; this guard is the one caller that needs the
 * difference, so `MoneyColumnPrecisionScanner` now reports the naming call's verb and the filter below is the only
 * place it is read.
 */
class EveryFixtureOfTheRewardTableDeclaresItWholeTest extends TestCase
{
    /** The tables a fixture may not declare in part, and how many columns production declares for each. */
    private const TABLES = [
        'order_details_rewards' => 6,
    ];

    private const TREE = 'tests';

    public function test_production_still_declares_the_columns_this_guard_counts(): void
    {
        foreach (self::TABLES as $table => $expected) {
            $this->assertCount(
                $expected,
                $this->productionColumnsOf($table),
                sprintf(
                    'production declares %d columns for `%s` and this guard counts %d: a migration changed the table, so '
                    . 'the number here and the fixtures that match it both need reading',
                    count($this->productionColumnsOf($table)),
                    $table,
                    $expected,
                ),
            );
        }
    }

    public function test_every_fixture_that_builds_one_of_these_tables_builds_all_of_it(): void
    {
        $short = [];

        foreach ($this->fixtureDeclarations() as $file => $tables) {
            foreach ($tables as $table => $columns) {
                $missing = array_values(array_diff($this->productionColumnsOf($table), $columns));

                if ($missing !== []) {
                    $short[] = sprintf('%s declares `%s` without %s', $file, $table, implode(', ', $missing));
                }
            }
        }

        sort($short);

        $this->assertSame(
            [],
            $short,
            "a fixture builds one of these tables without a column production declares, and every reader of these tables\n"
            . "names its columns in a WHERE, so the missing one is a 500 on MySQL and MariaDB and SILENCE on SQLite.\n"
            . "Declare the column, or better, require the table's own migration the way BuildsStorefrontCouponWorld and\n"
            . "BuildsStorefrontRefundWorld now do:\n  - " . implode("\n  - ", $short),
        );
    }

    /**
     * Which of the named tables each fixture file declares, and the columns it gives each.
     *
     * @return array<string, array<string, list<string>>>
     */
    private function fixtureDeclarations(): array
    {
        $declarations = [];

        foreach (ColumnTypeFidelity::declarationsUnder(self::TREE) as $declaration) {
            if ($declaration['form'] !== 'blueprint' || $declaration['table'] === null || $declaration['column'] === null) {
                continue;
            }

            if (!array_key_exists($declaration['table'], self::TABLES)) {
                continue;
            }

            // `Schema::table(...)` adds to a table already built; only a create declares the shape this guard counts.
            if ($declaration['verb'] === 'table') {
                continue;
            }

            $declarations[$declaration['file']][$declaration['table']][] = $declaration['column'];
        }

        return $declarations;
    }

    /** @return list<string> */
    private function productionColumnsOf(string $table): array
    {
        $columns = [];

        foreach (array_keys(ColumnTypeFidelity::production()) as $key) {
            [$declared, $column] = explode('.', $key, 2);

            if ($declared === $table) {
                $columns[] = $column;
            }
        }

        return $columns;
    }
}
