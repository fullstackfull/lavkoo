<?php

namespace Tests\Feature\Catalog;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RuntimeException;
use RecursiveIteratorIterator;
use Tests\Support\SilentColumnReads;
use Tests\TestCase;

/**
 * `AColumnAFixtureNeverDeclaredIsSilentOnSqliteTest` proves the asymmetry and ends by saying that no local run can prove a
 * fixture declares the columns its code reads -- only the MySQL and MariaDB jobs can. This is the instrument that makes that
 * sentence false, and it was written after the same mistake cost two CI round trips in one day on this branch: run
 * 49053974875's `Catalog tests, MySQL 8` job reported eight errors, four `Unknown column 'tax_for'` on `taxables` and four
 * `Unknown column 'stock_limit'` on `sellers`, and neither column's absence changed a single local answer.
 *
 * `Tests\Support\SilentColumnReads` reads the statements a test ran and names the identifiers that resolve to nothing;
 * `Tests\Support\RefusesASilentColumnRead` gives the verdict in teardown. What is checked here is the detector itself -- the
 * reads it must name, and, in more cases than that, the ordinary SQL it must stay quiet about, because an instrument that
 * cries wolf on a join or a JSON path would be turned off within a day.
 */
class ASilentColumnReadIsRefusedLocallyTest extends TestCase
{
    private const WORLD = ['probe_table', 'declared', 'other_table', 'other_column'];

    public function test_a_read_of_a_column_no_table_declares_is_named(): void
    {
        $unknown = SilentColumnReads::unknownIdentifiers(
            ['select "not_declared" from "probe_table" limit 1'],
            self::WORLD,
        );

        $this->assertSame(['not_declared'], array_column($unknown, 'identifier'));
        $this->assertSame('select "not_declared" from "probe_table" limit 1', $unknown[0]['statement']);
    }

    public function test_a_where_on_a_column_no_table_declares_is_named(): void
    {
        $unknown = SilentColumnReads::unknownIdentifiers(
            ['select * from "probe_table" where "setup_by" = ? and "declared" = ?'],
            self::WORLD,
        );

        $this->assertSame(['setup_by'], array_column($unknown, 'identifier'));
    }

    public function test_a_column_some_table_in_the_world_declares_is_accepted(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select "other_column" from "probe_table" inner join "other_table" on "probe_table"."declared" = "other_table"."other_column"'],
            self::WORLD,
        ));
    }

    public function test_a_table_a_statement_names_is_not_read_as_a_column(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select count(*) as aggregate from "other_table"'],
            self::WORLD,
        ));
    }

    public function test_a_name_the_statement_introduces_itself_is_not_a_missing_column(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select "declared" as "the_label", (select 1) as "exists" from "probe_table" order by "the_label" asc'],
            self::WORLD,
        ));
    }

    public function test_a_quoted_word_inside_a_json_path_is_part_of_the_path(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select json_extract("declared", \'$."size"\') from "probe_table"'],
            self::WORLD,
        ));
    }

    public function test_the_names_a_run_declares_are_taken_from_its_own_ddl(): void
    {
        $statements = [
            'create table "built_here" ("id" integer not null primary key autoincrement, "stock_limit" integer not null default \'0\')',
            'alter table "built_here" add column "app_language" varchar not null default \'en\'',
            'select "stock_limit", "app_language" from "built_here" where "id" = ?',
        ];

        $declared = SilentColumnReads::namesDeclaredBy($statements);

        $this->assertContains('stock_limit', $declared);
        $this->assertContains('app_language', $declared);
        $this->assertSame([], SilentColumnReads::unknownIdentifiers($statements, $declared));
    }

    public function test_a_statement_that_declares_its_names_is_never_read_for_missing_ones(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['create index "probe_table_declared_index" on "probe_table" ("declared")'],
            self::WORLD,
        ));
    }

    /**
     * Both of these were measured, not imagined: turning the verdict on for every test and running
     * tests/Feature/Refund, tests/Feature/Wallet, tests/Feature/Coupon and tests/Feature/Money -- 1,178 tests -- failed 159 of
     * them, and every one was one of these two statements. Neither is a missing column, and an instrument that reports them is
     * an instrument nobody keeps on.
     */
    public function test_a_schema_read_of_a_foreign_key_list_is_not_four_missing_columns(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select group_concat("from") as columns, \'main\' as foreign_schema, "table" as foreign_table, group_concat("to") as foreign_columns, on_update, on_delete from (select * from pragma_foreign_key_list(\'orders\', \'main\') order by id desc, seq) group by id, "table", on_update, on_delete'],
            self::WORLD,
        ));
    }

    public function test_the_implicit_key_sqlite_gives_every_table_is_not_a_missing_column(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['update "probe_table" set "declared" = ? where "rowid" in (select "probe_table"."rowid" from "probe_table" where ("declared" = ?) limit 1)'],
            self::WORLD,
        ));
    }

    public function test_sqlite_s_own_catalogue_is_not_a_fixture_s_business(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select "name", "sql" from "sqlite_master" where "type" = ?'],
            ['type'],
        ));
    }

    /**
     * The next two were measured the same way, one directory on: turning the verdict on for every test and running
     * tests/Feature/Address -- 1,347 tests -- failed 60 of them, and all 60 were one of these two statements. Neither is a
     * missing column, and the suites were right.
     *
     * This one is the address overview's snapshot read, verbatim. It declares `loaded_at` as an alias with no quotes --
     * a raw expression, written by hand rather than built by the grammar -- and reads it back QUOTED in the ORDER BY, so
     * the detector saw the quoted half and nothing had introduced it. 18 tests of four admin suites reported it.
     */
    public function test_an_alias_declared_unquoted_and_read_quoted_is_not_a_missing_column(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select source, COUNT(*) as city_rows, MAX(source_updated_at) as snapshot_at, MAX(created_at) as loaded_at from "address_cities" where ("source" is null or "source" != ?) group by "source" order by "loaded_at" desc limit 1'],
            ['address_cities', 'source', 'source_updated_at', 'created_at'],
        ));
    }

    /**
     * And this one is the provider-city sync's UPSERT, shortened to one row because the row count is not what matters:
     * `excluded` is SQLite's name for the row the insert would have written, provided by the engine for the length of the
     * statement and declared by no fixture. 42 tests reported it.
     */
    public function test_the_row_an_upsert_would_have_inserted_is_not_a_missing_table(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['insert into "provider_cities" ("external_id", "name_ar", "provider") values (?, ?, ?) on conflict ("provider", "external_id") do update set "name_ar" = "excluded"."name_ar"'],
            ['provider_cities', 'external_id', 'name_ar', 'provider'],
        ));
    }

    /**
     * The third shape of the same family, measured the same way one scale on: the first whole-suite run with the verdict
     * on reported 594 lines, and 39 of them across five tests of tests/Feature/StaffScope were these two statements. SQL
     * lets an alias be declared by JUXTAPOSITION, with no `as` at all, and the money reports do it -- `YEAR(created_at)
     * year` declares `year` bare and the GROUP BY reads it back quoted, so only the quoted half was seen.
     */
    public function test_an_alias_declared_by_juxtaposition_is_not_a_missing_column(): void
    {
        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select IFNULL(sum(admin_commission),0) as sums, YEAR(created_at) year, MONTH(created_at) month from "order_transactions" where ("seller_is" = ? and "status" = ?) and "created_at" between ? and ? group by "year", "month"'],
            ['order_transactions', 'admin_commission', 'created_at', 'seller_is', 'status'],
        ));

        $this->assertSame([], SilentColumnReads::unknownIdentifiers(
            ['select IFNULL(sum(order_amount),0) as sums, YEAR(created_at) year, MONTH(created_at) month,DAY(created_at) day,DAYNAME(created_at) day_of_week from "orders" where ("seller_is" = ? and "payment_status" = ?) and "created_at" between ? and ? group by "year", "month", "day", "day_of_week"'],
            ['orders', 'order_amount', 'created_at', 'seller_is', 'payment_status'],
        ));
    }

    /**
     * Its two teeth. A name this reader collects counts as DECLARED, so a word through the door wrongly would HIDE a
     * missing column rather than invent one -- which is why every word SQL spells itself with is dropped, and why a
     * quoted read of one is still reported even when the same word sits where an alias would: `order by field("status",
     * ?) desc, "desc"` is the shape that would otherwise teach the detector that a column named `desc` exists. And a real
     * missing column inside a juxtaposed-alias statement is still named.
     */
    public function test_the_juxtaposition_reader_collects_no_keyword_and_hides_no_missing_column(): void
    {
        $this->assertSame(['desc'], array_column(SilentColumnReads::unknownIdentifiers(
            ['select "id" from "orders" order by field("status", ?) desc, "desc"'],
            ['orders', 'id', 'status'],
        ), 'identifier'));

        $this->assertSame(['never_declared'], array_column(SilentColumnReads::unknownIdentifiers(
            ['select YEAR(created_at) year, "never_declared" from "orders" group by "year"'],
            ['orders', 'created_at'],
        ), 'identifier'));
    }

    /**
     * And the instrument's own footing, which the same run measured as its three ERRORS. The verdict asks the world what
     * it declares with `Schema::getTables()` and `Schema::getColumnListing()`, and those are real queries: every
     * `DB::listen` the test armed fires on them. A test may arm one that THROWS -- three cases of
     * `LegacyCommissionSlotTest` do, to prove their own code answers a connection that went away rather than reporting a
     * zero -- and the throw came back out of the detector's bookkeeping inside `beforeApplicationDestroyed`, turning a
     * passing test into an error. This case arms the same kind of listener on the shape only a schema read has, after a
     * statement for the verdict to judge, so without the fix it is an ERROR and with it the verdict is reached.
     */
    public function test_a_listener_the_test_armed_never_fires_on_the_detectors_own_schema_read(): void
    {
        $this->assertSame([['one' => 1]], array_map('get_object_vars', DB::select('select 1 as one')));

        DB::listen(function ($query): void {
            $sql = strtolower((string) $query->sql);
            foreach (['sqlite_master', 'pragma', 'table_info', 'table_list'] as $shapeOnlyASchemaReadHas) {
                if (str_contains($sql, $shapeOnlyASchemaReadHas)) {
                    throw new RuntimeException('the detector must not run a listener the test armed: ' . $query->sql);
                }
            }
        });
    }

    /**
     * The teeth of both narrowings, in one case each: an identifier that is NOT the alias and NOT the upsert's row is still
     * named in the same statement, so neither allowance is a hole the next missing column slips through.
     */
    public function test_neither_narrowing_blinds_the_detector_to_a_real_missing_column(): void
    {
        $this->assertSame(['never_declared'], array_column(SilentColumnReads::unknownIdentifiers(
            ['select MAX("never_declared") as loaded_at from "address_cities" order by "loaded_at" desc'],
            ['address_cities'],
        ), 'identifier'));

        $this->assertSame(['never_declared'], array_column(SilentColumnReads::unknownIdentifiers(
            ['insert into "provider_cities" ("provider") values (?) on conflict ("provider") do update set "name_ar" = "excluded"."never_declared"'],
            ['provider_cities', 'provider', 'name_ar'],
        ), 'identifier'));
    }

    /**
     * The engine's half, asserted on whichever engine is running, so the instrument is measured against the behaviour it
     * exists for rather than against a statement a session typed. On SQLite the read answers the column's own NAME and the
     * detector is the only thing that objects; on MySQL and MariaDB the engine refuses the statement itself -- and refuses it
     * before Laravel logs it, which is why the detector is not the thing being asked there.
     */
    public function test_the_engine_either_answers_the_name_or_refuses_the_read(): void
    {
        $this->readsAMissingColumnOnPurpose('this case exists to show the engine answering a missing column with its own name');

        Schema::dropIfExists('probe_table');
        Schema::create('probe_table', function ($definition): void {
            $definition->id();
            $definition->string('declared')->nullable();
        });
        DB::table('probe_table')->insert(['id' => 1, 'declared' => 'a value']);

        $statements = [];
        DB::listen(function ($query) use (&$statements): void {
            $statements[] = (string) $query->sql;
        });

        try {
            $answer = DB::table('probe_table')->where('id', 1)->value('not_declared');
        } catch (QueryException $refusal) {
            $this->assertStringContainsStringIgnoringCase('not_declared', $refusal->getMessage());

            return;
        }

        $this->assertSame('not_declared', $answer, 'SQLite reads an identifier that resolves to nothing as a string literal.');

        $unknown = SilentColumnReads::unknownIdentifiers($statements, Schema::getColumnListing('probe_table'));
        $this->assertContains('not_declared', array_column($unknown, 'identifier'));
    }

    /**
     * The two reads this instrument was built for, as the statements they actually were. `sellers.stock_limit` is quoted from
     * the run itself; removing that one line from `CallsSellerProductApi` and running
     * `AnEmptiedVariationAttributeDoesNotCollapseASellerFormTest` reports exactly this identifier and this statement, which is
     * what makes the instrument a replacement for the CI round trip rather than a description of one.
     */
    public function test_the_two_reads_that_cost_a_ci_round_are_named(): void
    {
        $sellerWithoutTheColumn = ['sellers', 'id', 'status', 'auth_token', 'deleted_at'];
        $taxablesWithoutTheColumn = ['taxables', 'id', 'taxable_type', 'taxable_id', 'system_tax_setup_id', 'tax_id'];

        $this->assertSame(['stock_limit'], array_column(SilentColumnReads::unknownIdentifiers(
            ['select "stock_limit" from "sellers" where "id" = ? and "sellers"."deleted_at" is null limit 1'],
            $sellerWithoutTheColumn,
        ), 'identifier'));

        $this->assertSame(['tax_for'], array_column(SilentColumnReads::unknownIdentifiers(
            ['select * from "taxables" where "taxables"."taxable_id" = ? and "tax_for" = ?'],
            $taxablesWithoutTheColumn,
        ), 'identifier'));
    }

    /**
     * The verdict is asked for by the base class, for every test in the suite, and not by whichever fixture remembered to.
     *
     * It began as one call in `CallsSellerProductApi`, the fixture whose missing columns cost the two CI rounds. That left
     * roughly 13,700 tests unmeasured, and the two false-positive families which made a global verdict unsafe -- the
     * catalogue reads and the `rowid` of a limited UPDATE -- are closed and pinned as cases above.
     */
    public function test_every_test_asks_for_the_verdict(): void
    {
        $source = (string) file_get_contents(base_path('tests/TestCase.php'));

        $this->assertStringContainsString('use RefusesASilentColumnRead;', $source);
        $this->assertStringContainsString('$this->refuseASilentColumnRead();', $source);
        $this->assertTrue(
            (bool) config('gcc.tests.silent_column_reads_are_failures'),
            'gcc.tests.silent_column_reads_are_failures ships ON: it is the gate, not a question of who is blamed for '
            . 'something that happens either way. Turning it off is a session reading a fallback branch on purpose.',
        );
    }

    /**
     * Who reads a missing column on purpose, by name.
     *
     * A hatch nobody counts is an off switch. The list is asserted whole, so a test that needs the hatch declares itself in
     * the commit that adds it, and a fixture that excuses a hundred tests at once cannot appear quietly.
     */
    public function test_the_tests_that_read_a_missing_column_on_purpose_are_these(): void
    {
        $users = [];
        $tree = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('tests')));
        foreach ($tree as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            if (str_contains($source, '$this->' . 'readsAMissingColumnOnPurpose(')) {
                $users[] = str_replace(base_path() . '/', '', $file->getPathname());
            }
        }
        sort($users);

        $this->assertSame([
            'tests/Feature/Catalog/AColumnAFixtureNeverDeclaredIsSilentOnSqliteTest.php',
            'tests/Feature/Catalog/ASilentColumnReadIsRefusedLocallyTest.php',
            'tests/Feature/Security/ARiderFinishesAnOrderWithTheCustomersCodeTest.php',
            'tests/Feature/Security/ARiderReachesOnlyTheOrdersAssignedToThemTest.php',
            // It asks every address there is, and `whereJsonContains()` reads "json_each"."value" on SQLite, which no table declares.
            'tests/Feature/Security/NothingPrivateReachesAPublicAnswerTest.php',
            'tests/Feature/Security/TheCostOfReceivedGoodsReachesNoCustomerTest.php',
            'tests/Feature/Security/WhatIsNotThereIsSaidAndNotFailedTest.php',
            'tests/Feature/Settings/TheListsOfTheShopStandInTheOrderOfTheOperatorTest.php',
            'tests/Feature/Settings/WhatTheShopShowsAndOffersFollowsItsSettingsTest.php',
            'tests/Feature/Storefront/AReviewIsItsWritersToCorrectTest.php',
            'tests/Feature/Storefront/WhatTheInstalledAppsAskIsAnsweredTest.php',
        ], $users);
    }
}
