<?php

namespace Tests\Unit\Architecture;

use App\Services\Storefront\StorefrontVisibility;
use App\Traits\HasStorefrontVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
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
 * `inherited` was the honest bucket for the 71 tables this platform had before an owner scope was a question. It was pinned by name so that
 * it could only shrink, and on 2026-12-23 the last of them was answered: it is empty now, and stays so.
 *
 * The tables the platform's own dump brings have no migration here to read. They are found from the other side, by the models that point at
 * them and the queries that name them, and answered in a section of their own.
 *
 * A migration that passes a variable to `Schema::create` cannot be read statically. Such a file names its tables in the register's
 * `declares` map, and a declaration for a file that no longer needs one fails too -- an escape hatch that cannot rot into an exemption.
 *
 * A row shown in a SET of markets has no owner column to scan for: its owner is the mapping `storefront_entity_visibility`, and those
 * tables are recorded in a section of their own, held to the entity types the mapping knows and to the models it narrows (a:234).
 */
class TableOwnershipTest extends TestCase
{
    private const REGISTER = 'docs/gcc/table-ownership.json';

    /** Every scope a table may be given. `by` is required for all but these, which have no owner column to name. */
    private const SCOPES_WITHOUT_AN_OWNER_COLUMN = ['global', 'shared', 'unused', 'inherited', 'module_unscoped'];

    /** The section that records a table this programme gives an owner column to without creating it. */
    private const GIVEN = 'given_an_owner_by_this_programme';

    /** The section that records a table whose market is a SET, kept in the one mapping table and in no column of the row's own. */
    private const THROUGH_THE_MAPPING = 'owned_through_the_visibility_mapping';

    /** The section for the tables no migration of this tree creates and the application uses all the same. */
    private const INSTALLATION = 'tables_of_the_installation';

    /** What the dump of the installation creates and nothing in the application names. */
    private const ONLY_THE_INSTALLATION = 'tables_only_the_installation_names';

    /** Two lists name every model there is, used or not: whose changes are observed, and what each is called in the audit trail. */
    private const LISTS_OF_MODELS = ['ObserverServiceProvider.php', 'AuditTrail.php'];

    /** The scope of a table of that section: a set of storefronts, which no owner column can hold. */
    private const A_SET_OF_STOREFRONTS = 'storefronts';

    /** The one table that carries a market column BESIDE the mapping: a coupon's three figures are typed in one market's money. */
    private const ALSO_IN_ONE_MARKETS_MONEY = ['coupons'];

    /** The section that says which code narrows a read to the owner the register records. */
    private const ENFORCED = 'enforced_on_a_read';

    /** What the plan asks an owner scope of, in its own words (a:234). Pinned here, so a kind cannot leave the register unseen. */
    private const KINDS_ASKED_FOR = ['banners', 'coupons', 'flash deals', 'ledgers', 'shipping methods', 'theme versions'];

    /** The register's section for the owner columns a migration adds through a variable table name, which no scan can read. */
    private const VARIABLE_ADDS = 'adds_owner_columns_through_a_variable';

    /** The scopes whose owner is a market: a decision about the six countries, which has to carry its reason. */
    private const MARKET_SCOPES = ['country', 'storefront', 'legal_entity'];

    /**
     * The two scopes that say the owner is NOT DECIDED. A table in either of them is a question somebody still has to answer, so a
     * migration of this programme that gives it an owner column has ANSWERED that question and the register must stop saying otherwise.
     */
    private const UNDECIDED_SCOPES = ['inherited', 'module_unscoped'];

    /**
     * The columns that name a MARKET or a selling company, as opposed to a seller, a customer or a provider account. These are the
     * decisions `axis-m`:978 asks for a reason for, and the ones a second owner axis is recorded for below.
     */
    private const MARKET_COLUMNS = ['country', 'country_code', 'legal_entity_id', 'market', 'storefront', 'storefront_country'];

    /** Characters below which a `why` or a docblock is a label and not a reason. The shortest reason in the register today is 158. */
    private const A_REASON_NOT_A_WORD = 80;

    /**
     * The first migration of this programme, as `Tests\Unit\Architecture\MigrationsRunTwiceTest` defines it.
     *
     * `database/migrations` holds 431 files going back to 2016: the single-market platform's whole migration history is in the tree, and
     * it adds `seller_id` and `customer_id` to plenty of the dump's tables. Those are the dump's own ownership decisions, not this
     * programme's, and classifying them would reopen the boundary the card deliberately drew. So the scan below reads only the
     * migrations written on or after this prefix.
     */
    private const FIRST_OF_THIS_PROGRAMME = '2026_11_05_100000';

    /**
     * The columns the register's own `by` values use as a DIRECT owner key, as opposed to a path through a parent. A migration that adds
     * one of these to a table it does not create is making an ownership decision, and this file is where it has to be written down.
     */
    private const OWNER_COLUMNS = [
        'account_id',
        'channel',
        'country',
        'country_code',
        'customer_id',
        'customer_scope',
        'identity',
        'inventory_location_id',
        'legal_entity_id',
        'location_id',
        'market',
        'provider',
        'seller_id',
        'source',
        'storefront',
        'storefront_country',
    ];

    /**
     * The Blueprint methods that CREATE a column, so that an index over one, a `default()` for one or a `dropIndex` naming one is not
     * read as a column being added. Without this list the scan reported `orders`, `shops`, `reviews` and `withdraw_requests` on the
     * strength of `->index('seller_id', 'idx_orders_seller_id_payment_status')` and `->dropIndex('idx_orders_customer_id_status')`.
     */
    private const COLUMN_METHODS = [
        'bigInteger', 'binary', 'boolean', 'char', 'date', 'dateTime', 'decimal', 'double', 'enum', 'float', 'foreignId', 'integer',
        'json', 'longText', 'mediumInteger', 'mediumText', 'smallInteger', 'string', 'text', 'timestamp', 'tinyInteger', 'ulid',
        'unsignedBigInteger', 'unsignedDecimal', 'unsignedInteger', 'unsignedSmallInteger', 'unsignedTinyInteger', 'uuid',
    ];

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
     * Every table this programme gives an owner column to is recorded, whether or not a migration of this repository created it.
     *
     * ## The gap this closes
     *
     * The register's promise was "every table a migration of this repository CREATES". The platform's core tables are not created by any
     * migration -- they arrive in `installation/backup/database.sql`, which is not in the tree -- so the register said nothing about them,
     * and A1-10's card recorded that as the remaining work: a per-table ownership judgment on 107 model tables that this repository holds
     * no schema for.
     *
     * Measured table by table, that was true of 101 of them and NOT true of six. `products`, `orders`, `coupons`, `themes`,
     * `shipping_methods` and `redirects` are given `storefront_country` by a migration of THIS programme. Their ownership is not an open
     * judgment at all: it is decided, it is in this repository's own migrations, and `StorefrontCatalog`, `OrderStorefrontSnapshot`,
     * `CouponCountry`, `StorefrontShippingMethods` and the theme and redirect readers act on it. The only reason they were unrecorded is
     * that the register's boundary is "created here", and the card had noticed exactly one of the six (`shipping_methods`) as an example
     * of the problem rather than as a set to be closed.
     *
     * So the six most consequential market-ownership decisions the programme has taken were absent from the machine-readable record of
     * A1-10. They are recorded now, in a section of their own, because they still must not enter `tables`: that list is checked against
     * the creates, and an entry there would fail -- correctly.
     *
     * ## Why this cannot drift
     *
     * The scan is the authority, not the list. A seventh table given an owner column by this programme fails here until it is recorded,
     * and a recorded table whose column is taken away fails too. Neither direction is a judgment call, so neither can be answered by
     * editing this file.
     */
    public function test_every_table_this_programme_gives_an_owner_column_is_recorded(): void
    {
        $scanned = $this->ownerColumnsGivenToTablesNoMigrationCreates();
        $recorded = $this->register()[self::GIVEN];

        $this->assertNotEmpty($scanned, 'the scan read nothing, so this guard would pass by proving nothing');

        $scannedNames = array_keys($scanned);
        $recordedNames = array_keys($recorded);
        sort($scannedNames);
        sort($recordedNames);

        $this->assertSame(
            [],
            array_values(array_diff($scannedNames, $recordedNames)),
            'A migration of this programme gives these tables an owner column and ' . self::REGISTER . ' does not record them under `'
            . self::GIVEN . "`. Name the scope, the column and the migration:\n  " . implode("\n  ", array_map(
                static fn (string $table): string => $table . ' -> ' . implode(', ', array_keys($scanned[$table])),
                array_values(array_diff($scannedNames, $recordedNames)),
            )),
        );
        $this->assertSame(
            [],
            array_values(array_diff($recordedNames, $scannedNames)),
            'These tables are recorded as having been given an owner column by this programme and no migration of it adds one. Remove '
            . 'the entry, or name the migration that does.',
        );
    }

    /**
     * Each recorded axis names a column a migration of this programme really adds to that table, names the migration that adds it, and
     * carries a declared scope -- and every column the scan finds is accounted for by an axis.
     *
     * The list above only has to hold the right table NAMES; this is what stops an entry from naming a column the table has not got,
     * crediting the wrong migration, or recording the market and quietly dropping the company. `orders` and `products` are given TWO
     * owner columns by this programme -- the market and the selling company -- which is why an entry here is a list of axes rather than
     * one scope: a row can be owned on two.
     */
    public function test_every_recorded_axis_names_the_column_the_scope_and_the_migration(): void
    {
        $register = $this->register();
        $scopes = array_keys($register['scopes']);
        $scanned = $this->ownerColumnsGivenToTablesNoMigrationCreates();

        $wrong = [];
        foreach ($register[self::GIVEN] as $table => $entry) {
            $columns = $scanned[$table] ?? [];
            $accounted = [];

            foreach ($entry['owners'] ?? [] as $axis) {
                $column = trim((string) ($axis['by'] ?? ''));
                $scope = $axis['scope'] ?? null;
                $migration = trim((string) ($axis['added_by'] ?? ''));

                if (!in_array($scope, $scopes, true)) {
                    $wrong[] = "{$table}: scope '{$scope}' is not one of " . implode(', ', $scopes);
                    continue;
                }
                if (in_array($scope, self::SCOPES_WITHOUT_AN_OWNER_COLUMN, true)) {
                    $wrong[] = "{$table}: scope '{$scope}' names no owner column, so it cannot describe a column this programme adds";
                    continue;
                }
                if (!array_key_exists($column, $columns)) {
                    $wrong[] = "{$table}: `by` names `{$column}`, which no migration of this programme adds to it; it adds "
                        . (count($columns) === 0 ? 'nothing' : implode(', ', array_keys($columns)));
                    continue;
                }
                if ($migration !== $columns[$column]) {
                    $wrong[] = "{$table}: `added_by` names {$migration}; the migration that adds `{$column}` is {$columns[$column]}";
                    continue;
                }
                $accounted[] = $column;
            }

            foreach (array_diff(array_keys($columns), $accounted) as $unaccounted) {
                $wrong[] = "{$table}: a migration of this programme adds `{$unaccounted}` and no axis records it";
            }
        }

        // An owner that is a row of the mapping names the mapping's own column, its entity type and the migration that creates it.
        $mapping = $this->tablesCreatedByMigrations()[StorefrontVisibility::TABLE] ?? null;
        foreach ($register[self::THROUGH_THE_MAPPING] as $table => $axis) {
            $entityType = $this->entityTypeNamedBy($axis);

            if (($axis['scope'] ?? null) !== self::A_SET_OF_STOREFRONTS || !in_array(self::A_SET_OF_STOREFRONTS, $scopes, true)) {
                $wrong[] = "{$table}: its market is a set kept in the mapping, so its scope is `" . self::A_SET_OF_STOREFRONTS . '`';
            }
            if ($entityType === null) {
                $wrong[] = "{$table}: `by` does not name the column of the mapping and the entity type whose rows own it";
            }
            if ($mapping === null || ($axis['added_by'] ?? null) !== $mapping) {
                $wrong[] = "{$table}: `added_by` names " . ($axis['added_by'] ?? 'nothing') . '; the migration that creates the mapping is ' . $mapping;
            }
            if (mb_strlen(trim((string) ($axis['why'] ?? ''))) < self::A_REASON_NOT_A_WORD) {
                $wrong[] = "{$table}: gives no reason a reader could use for keeping its market in the mapping";
            }
        }

        $this->assertSame([], $wrong);
    }

    /**
     * A table whose market is a SET is recorded, and the record is what the code does (a:234).
     *
     * ## The gap this closes
     *
     * The scans above look for an owner COLUMN. A banner, a flash deal, a brand or a category has none and is not meant to have one: a central
     * campaign may select several markets (GCC-17), one column cannot hold several, and the mapping `storefront_entity_visibility` is where
     * the choice is kept. So `banners` and `flash_deals` had an owner that every read asks about and no entry anywhere in this register,
     * and "which market does a banner belong to" was a question the register answered with silence.
     *
     * ## Why this cannot drift
     *
     * Two scans are the authority, one from each side: the entity types the mapping knows, and the models whose every read is narrowed by
     * it. A tenth entity type, or an eleventh model, fails here until it is recorded; an entry for a type or a model that is gone fails too.
     */
    public function test_every_table_whose_market_is_kept_in_the_mapping_is_recorded_with_the_model_that_reads_it(): void
    {
        $recorded = [];
        foreach ($this->register()[self::THROUGH_THE_MAPPING] as $table => $entry) {
            $recorded[(string) $this->entityTypeNamedBy($entry)] = [
                'table' => $table,
                'model' => $entry['read_through'] ?? null,
                'a row means' => $entry['a_row_means'] ?? null,
            ];
        }

        $narrowed = [];
        foreach ($this->modelsNarrowedByTheMapping() as $model) {
            $entityType = $model::STOREFRONT_ENTITY_TYPE;
            $narrowed[$entityType] = [
                'table' => $this->tableOf($model),
                'model' => $model,
                'a row means' => StorefrontVisibility::modeOf($entityType),
            ];
        }

        $types = StorefrontVisibility::entityTypes();
        sort($types);
        ksort($recorded);
        ksort($narrowed);

        $this->assertNotEmpty($narrowed, 'the scan found no model the mapping narrows, so this guard would pass by proving nothing');
        $this->assertSame($types, array_keys($narrowed), 'an entity type of the mapping is read by no model, or a model names a type the mapping has not got');
        $this->assertSame($narrowed, $recorded, 'The tables, models and meanings recorded under `' . self::THROUGH_THE_MAPPING . '` are not the ones the code has.');
    }

    /**
     * One fact, one owner: a table whose market is a set of the mapping gains no market column beside it.
     *
     * The option refused for a:234 was exactly that, a `storefront_country` on each table. It cannot hold two markets, and a second place
     * for the same fact is a second answer. A coupon is the exception, for a reason of its own: its column says which market's MONEY its
     * figures are typed in, which is one market whatever the mapping says about where it is shown.
     */
    public function test_a_table_whose_market_is_kept_in_the_mapping_gains_no_market_column_beside_it(): void
    {
        $given = $this->ownerColumnsGivenToTablesNoMigrationCreates() + $this->ownerColumnsGivenToTablesMigrationsCreate();

        $twice = [];
        foreach (array_keys($this->register()[self::THROUGH_THE_MAPPING]) as $table) {
            if (array_intersect(array_keys($given[$table] ?? []), self::MARKET_COLUMNS) !== []) {
                $twice[] = $table;
            }
        }

        $this->assertSame(self::ALSO_IN_ONE_MARKETS_MONEY, $twice, 'A table has its market in the mapping AND in a column of its own.');
    }

    /**
     * For each of the six kinds the plan asks an owner of, the register says which code narrows a read to it (a:234).
     *
     * An owner that is written and never read keeps nobody's rows apart, so the entry names a METHOD: it has to exist, something in the
     * application has to call it, and the table it speaks for has to have an owner recorded above -- its own, the mapping's, or the parent's
     * for a theme version, which belongs to its theme. That the method really keeps two markets apart is not a thing a scan can show: it is
     * driven, table by table, by `EveryPromotionLedgerAndThemeIsReadInItsOwnMarketTest`, which refuses a table recorded here and not driven.
     */
    public function test_the_six_kinds_the_plan_asks_an_owner_of_name_the_code_that_enforces_it_on_a_read(): void
    {
        $register = $this->register();
        $kinds = array_keys($register[self::ENFORCED]);
        sort($kinds);

        $this->assertSame(self::KINDS_ASKED_FOR, $kinds, 'the plan asks an owner scope of these six kinds, by name');

        $wrong = [];
        foreach ($register[self::ENFORCED] as $kind => $tables) {
            $this->assertNotEmpty($tables, "`{$kind}` names no table");

            foreach ($tables as $table => $readers) {
                $owner = $readers['derived_through'] ?? $table;
                unset($readers['derived_through']);

                if (!$this->hasARecordedMarketOrCompany((string) $owner, $register)) {
                    $wrong[] = "{$table}: no section of the register names a market or a company as the owner of `{$owner}`";
                }
                if ($readers === []) {
                    $wrong[] = "{$table}: names nobody who reads it";
                }
                foreach ($readers as $reader => $method) {
                    [$class, $name] = array_pad(explode('::', (string) $method, 2), 2, '');

                    if (!class_exists($class) || !method_exists($class, $name)) {
                        $wrong[] = "{$table}: what narrows the read of the {$reader} is {$method}, and it is not in the tree";
                    } elseif (!$this->isReached($class, $name)) {
                        $wrong[] = "{$table}: {$method} narrows the read of the {$reader} and nothing in the application calls it";
                    }
                }
            }
        }

        $this->assertSame([], $wrong, "An owner is recorded and not enforced on a read:\n  " . implode("\n  ", $wrong));
    }

    /**
     * A recorded table is one no migration creates -- otherwise it belongs in `tables`, where the create scan can check it.
     *
     * Two registers for one table would be two places to read and one to forget, and the day a migration starts creating one of these
     * six, this says so instead of leaving the entry in a section that no longer describes it.
     */
    public function test_a_recorded_table_is_one_no_migration_creates(): void
    {
        $register = $this->register();
        $created = array_keys($this->tablesCreatedByMigrations());
        $recorded = array_keys($register[self::GIVEN]);

        $this->assertSame(
            [],
            array_values(array_intersect($recorded, $created)),
            'A migration now CREATES these tables, so they belong in `tables` where the create scan checks them, not in `' . self::GIVEN . '`.',
        );
        $this->assertSame(
            [],
            array_values(array_intersect($recorded, array_keys($register['tables']))),
            'These tables are in both sections. One table, one entry.',
        );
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
     * A table left in `inherited` says which question is open about it.
     *
     * The bucket started as 71 bare names, which is a record of nothing: a reader choosing the next table to classify could not tell the
     * ones that are hard from the ones nobody had looked at, and in fact eight of them were not undecided at all -- this programme had
     * already given them an owner column, which the two cases above now catch.
     *
     * What is left after round 19 is thirteen, and each is hard for a reason that can be written in a sentence: a bonus amount with no
     * currency, a list whose rows name countries that are DESTINATIONS and not markets, a row with two plausible parents, a settings table
     * whose per-market answer is an operator's decision nobody has taken. So the reason is required, at the same length as a market scope's,
     * and a name added back to this bucket cannot be a name alone.
     */
    public function test_a_table_left_undecided_says_which_question_is_open(): void
    {
        $silent = [];

        foreach ($this->register()['tables'] as $table => $entry) {
            if (($entry['scope'] ?? null) !== 'inherited') {
                continue;
            }

            $why = trim((string) ($entry['why'] ?? ''));
            if (mb_strlen($why) < self::A_REASON_NOT_A_WORD) {
                $silent[] = "{$table}: " . ($why === '' ? 'no `why` at all' : 'a `why` of ' . mb_strlen($why) . ' characters');
            }
        }

        $this->assertSame([], $silent, "A table is recorded as having no owner scope decided and does not say what makes it hard:\n  "
            . implode("\n  ", $silent));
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

    /** Both buckets of undecided tables were emptied on 2026-12-23. A table is given an owner now, or a reason to have none; it is not put off. */
    public function test_no_table_is_left_undecided(): void
    {
        $register = $this->register();

        $this->assertSame([], $register['inherited_frozen_at']);
        $this->assertSame([], $register['module_unscoped_frozen_at']);
    }

    /**
     * Every table the application touches has an answer, whoever creates it (a:230).
     *
     * The platform's first schema arrives from `installation/backup/database.sql`, which is not in version control here, so the scan of the migrations is
     * silent about it. For a year this file stated that boundary and stopped there. The application itself names those tables, though -- a model
     * points at one, a query is built on one -- and that is what is read here: a table nobody creates in this tree and somebody uses in it is
     * recorded in `tables_of_the_installation`, with its scope, what carries it and why.
     *
     * A shop that keeps that dump in its tree answers for every table of it as well, whether the code names the table or not: the two that nothing
     * names are in `tables_only_the_installation_names`.
     */
    public function test_every_table_a_model_or_a_query_names_has_a_recorded_owner(): void
    {
        $used = $this->tablesTheApplicationNames();

        $this->assertSame(
            [],
            array_values(array_diff(['users', 'shops', 'orders', 'blogs', 'monitoring_traces', 'analytics_daily', 'support_tickets'], array_keys($used))),
            'the scan of the models and the queries no longer finds tables that are certainly used, so its silence proves nothing',
        );
        $dump = $this->basePath() . '/installation/backup/database.sql';
        $installed = is_file($dump) ? $this->tablesCreatedIn((string) file_get_contents($dump)) : [];

        $this->assertSame([], $this->withoutAnAnswer($used + $installed, $this->register()), 'Give each a scope, what carries it and a reason, in the section that speaks for it.');
    }

    /** The reader of a dump finds each table it creates, and a table without an answer is caught whether or not the code names it. */
    public function test_a_table_that_only_the_dump_names_needs_an_answer_too(): void
    {
        $installed = $this->tablesCreatedIn("CREATE TABLE `sellers` (\n  `id` bigint\n);\nCREATE TABLE IF NOT EXISTS `personal_access_tokens` (`id` int);\n-- CREATE TABLE `a_remark` (\nCREATE TABLE `nobody_answers_for_it` (`id` int);\n");

        $this->assertSame(['nobody_answers_for_it', 'personal_access_tokens', 'sellers'], array_keys($installed));
        $this->assertSame(['nobody_answers_for_it' => 'no entry; named by the dump of the installation'], $this->withoutAnAnswer($installed, $this->register()));
    }

    /** The tables nothing but the installation names have a reason each, and no other section and no code speaks for them. */
    public function test_the_tables_only_the_installation_names_are_named_by_nothing_else(): void
    {
        $register = $this->register();
        $only = $register[self::ONLY_THE_INSTALLATION];

        $this->assertNotSame([], $only);
        $this->assertSame([], array_values(array_filter(array_keys($only), fn (string $table): bool => mb_strlen(trim($only[$table]['why'] ?? '')) < self::A_REASON_NOT_A_WORD)));
        $this->assertSame([], array_intersect_key($only, $this->tablesTheApplicationNames()), 'the code names it now: give it a scope among the tables of the installation');
        $this->assertSame([], array_intersect_key($only, $register['tables'] + $register[self::GIVEN] + $register[self::THROUGH_THE_MAPPING] + $register[self::INSTALLATION]['tables']));
    }

    /** The two ways to be without an answer are both caught: no entry, and an entry that gives no reason. */
    public function test_a_table_without_an_entry_and_an_entry_without_a_reason_are_both_caught(): void
    {
        $register = $this->register();
        $used = $this->tablesTheApplicationNames();

        unset($register[self::INSTALLATION]['tables']['sellers']);
        $register[self::INSTALLATION]['tables']['reviews']['why'] = 'per product';

        $this->assertSame(['reviews', 'sellers'], array_keys($this->withoutAnAnswer($used, $register)));
    }

    /** An entry of the installation's tables is about a table that is really there, is in no other section, and says what an entry has to say. */
    public function test_the_entries_of_the_installations_tables_are_whole(): void
    {
        $register = $this->register();
        $section = $register[self::INSTALLATION];
        $created = $this->tablesCreatedByMigrations();
        $used = $this->tablesTheApplicationNames();
        $wrong = [];

        foreach ($section['tables'] as $table => $entry) {
            $scope = $entry['scope'] ?? null;
            $by = trim((string) ($entry['by'] ?? ''));

            if (!array_key_exists($scope, $register['scopes']) || in_array($scope, self::UNDECIDED_SCOPES, true)) {
                $wrong[] = "{$table}: scope '{$scope}' is not an answer";
            }
            if (in_array($scope, self::SCOPES_WITHOUT_AN_OWNER_COLUMN, true) === ($by !== '')) {
                $wrong[] = "{$table}: scope '{$scope}' and `by` '{$by}' do not go together";
            }
            if (preg_match('/\bcountry_id\b/', $by) === 1) {
                $wrong[] = "{$table}: a blanket `country_id` carries nothing here (DECISIONS guardrail 3)";
            }
            if (!array_key_exists($table, $used)) {
                $wrong[] = "{$table}: no model points at it and no query names it";
            }
            foreach (['tables' => $created, self::GIVEN => $register[self::GIVEN], self::THROUGH_THE_MAPPING => $register[self::THROUGH_THE_MAPPING]] as $other => $names) {
                if (array_key_exists($table, $names)) {
                    $wrong[] = "{$table}: `{$other}` speaks for it already";
                }
            }
        }

        $this->assertSame([], $wrong);

        $everywhere = $register['tables'] + $register[self::GIVEN] + $section['tables'];
        $this->assertSame([], array_values(array_diff($section['waits_for_the_finance_review'], array_keys($everywhere))), 'the finance reviewer is sent to a table with no entry');
    }

    /** A table filed `unused` has a model left over and nothing that uses it. The day a class does, its owner has to be named. */
    public function test_a_table_filed_as_unused_is_used_by_nothing(): void
    {
        $unused = array_filter($this->register()[self::INSTALLATION]['tables'], static fn (array $entry): bool => $entry['scope'] === 'unused');
        $this->assertNotEmpty($unused);

        $used = $this->tablesTheApplicationNames();
        $models = [];
        foreach (array_keys($unused) as $table) {
            $this->assertCount(1, $used[$table], "`{$table}` is filed as unused and a query names it: " . implode(', ', $used[$table]));
            $models[class_basename($used[$table][0])] = $table;
        }

        $found = [];
        foreach ($this->applicationFiles() as $file) {
            if (in_array(basename($file), self::LISTS_OF_MODELS, true)) {
                continue;
            }
            $source = (string) file_get_contents($file);
            foreach ($models as $model => $table) {
                if (basename($file) !== $model . '.php' && preg_match('/\\\\Models\\\\' . $model . ';|(?<![\\\\\w])' . $model . '(?:::|\()/', $source) === 1) {
                    $found[] = "{$table}: " . basename($file) . " names {$model}";
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * @param array<string, list<string>> $used
     * @param array<string, mixed> $register
     * @return array<string, string> the tables with no answer, and what is missing
     */
    private function withoutAnAnswer(array $used, array $register): array
    {
        $missing = [];

        foreach (array_keys($used) as $table) {
            if (isset($register['tables'][$table]) || isset($register[self::GIVEN][$table]) || isset($register[self::THROUGH_THE_MAPPING][$table]) || isset($register[self::ONLY_THE_INSTALLATION][$table])) {
                continue;
            }
            $entry = $register[self::INSTALLATION]['tables'][$table] ?? null;

            if ($entry === null) {
                $missing[$table] = 'no entry; named by ' . implode(', ', array_slice($used[$table], 0, 3));
            } elseif (mb_strlen(trim((string) ($entry['why'] ?? ''))) < self::A_REASON_NOT_A_WORD) {
                $missing[$table] = 'an entry without a reason';
            }
        }
        ksort($missing);

        return $missing;
    }

    /** @return array<string, list<string>> table => who names it, in the order of the names */
    private function tablesCreatedIn(string $dump): array
    {
        preg_match_all('/^CREATE TABLE (?:IF NOT EXISTS )?`([a-z0-9_]+)`/mi', $dump, $created);
        $tables = array_fill_keys($created[1], ['the dump of the installation']);
        ksort($tables);

        return $tables;
    }

    /** @return array<string, list<string>> table => the models that point at it and the files whose queries name it */
    private function tablesTheApplicationNames(): array
    {
        $tables = [];

        foreach ($this->applicationFiles() as $file) {
            $source = (string) file_get_contents($file);

            foreach ($this->tablesQueriedIn($source) as $table) {
                $tables[$table][] = basename($file);
            }

            $model = $this->modelIn($source);
            if ($model !== null) {
                $table = $this->tableOf($model);
                $tables[$table] = [$model, ...($tables[$table] ?? [])];
            }
        }
        ksort($tables);

        return $tables;
    }

    /** @return list<string> the tables this file names to the query builder, by a literal or by a constant of its own */
    private function tablesQueriedIn(string $source): array
    {
        preg_match_all('/(?:DB::|->)table\(\s*(?:table:\s*)?(\'[a-z0-9_]+(?: as \w+)?\'|(?:self|static)::[A-Z_0-9]+)\s*[,)]/', $source, $written);
        $names = array_map(fn (string $name): ?string => $this->nameInSource((string) preg_replace('/ as \w+/', '', $name), $source), $written[1]);

        return array_values(array_unique(array_filter($names)));
    }

    /** @return class-string<Model>|null the model a file declares, if it declares one that points at a table */
    private function modelIn(string $source): ?string
    {
        if (!str_contains($source, 'extends') || preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1
            || preg_match('/^(?:final\s+)?class\s+(\w+)\s+extends/m', $source, $name) !== 1) {
            return null;
        }
        $class = trim($namespace[1]) . '\\' . $name[1];
        if (preg_match('/^(?:App\\\\(?:Models|User)|Modules\\\\)/', $class) !== 1 || !class_exists($class)) {
            return null;
        }
        $reflection = new ReflectionClass($class);

        return $reflection->isSubclassOf(Model::class) && !$reflection->isAbstract() ? $class : null;
    }

    /** @return list<string> every PHP file of the application and its modules that is not a migration */
    private function applicationFiles(): array
    {
        $files = [];
        foreach (['app', 'Modules'] as $root) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->basePath() . '/' . $root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && !str_contains($file->getPathname(), '/migrations/')) {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);

        return $files;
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

    /**
     * What is per market today is per market DELIBERATELY (`axis-m`:978): every table whose owner is a market, a storefront or a selling
     * company says in the register why that is the right owner for it.
     *
     * The scope alone does not say that. `country` on a table is a decision somebody took, and the one thing a reader cannot recover from
     * the schema six months later is the reason -- which is exactly what DECISIONS guardrail 3 is about, since the lazy `country_id` on
     * everything would pass a scope check and fail this one. So the reason is a field, it is required for these three scopes, and it is
     * long enough to be a sentence rather than a word.
     *
     * The reasons must also be DISTINCT. A reason copied from the table above it reads as a decision and is none, and a copy is the way
     * this requirement would rot: thirteen of these were written in one pass, and nothing but this assertion stops the fourteenth being
     * the thirteenth again.
     */
    public function test_every_table_owned_by_a_market_says_why_it_is_per_market(): void
    {
        $silent = [];
        $reasons = [];

        foreach ($this->register()['tables'] as $table => $entry) {
            if (!in_array($entry['scope'] ?? null, self::MARKET_SCOPES, true)) {
                continue;
            }

            $why = trim((string) ($entry['why'] ?? ''));
            if (mb_strlen($why) < self::A_REASON_NOT_A_WORD) {
                $silent[] = "{$table}: scope '{$entry['scope']}' with "
                    . ($why === '' ? 'no `why` at all' : 'a `why` of ' . mb_strlen($why) . ' characters');

                continue;
            }
            $reasons[$why][] = $table;
        }

        $this->assertSame([], $silent, 'a table is owned by a market and does not say why that is its owner');

        $copied = array_values(array_filter($reasons, static fn (array $tables): bool => count($tables) > 1));
        $this->assertSame([], array_map(static fn (array $tables): string => implode(' and ', $tables) . ' share one reason', $copied));
    }

    /**
     * The other half of the same rule: a market column this programme adds to a table the dump created says why in the register AND is
     * explained in the migration that adds it.
     *
     * Two places, because they answer two different readers. The register is read by somebody asking what the schema's owner scopes are;
     * the migration is read by somebody deploying it, who sees the column being added to a live table and wants to know what it is for
     * before they run it. A docblock is the only thing in that file that can tell them.
     */
    public function test_every_market_column_this_programme_adds_says_why_in_the_register_and_in_its_own_migration(): void
    {
        $silent = [];

        foreach ($this->register()[self::GIVEN] as $table => $entry) {
            foreach ($entry['owners'] ?? [] as $axis) {
                if (!in_array($axis['scope'] ?? null, self::MARKET_SCOPES, true)) {
                    continue;
                }

                $column = (string) ($axis['by'] ?? '');
                $why = trim((string) ($axis['why'] ?? ''));
                if (mb_strlen($why) < self::A_REASON_NOT_A_WORD) {
                    $silent[] = "{$table}.{$column}: "
                        . ($why === '' ? 'no `why` at all' : 'a `why` of ' . mb_strlen($why) . ' characters');
                }

                $migration = $this->migrationNamed((string) ($axis['added_by'] ?? ''));
                if ($migration === null) {
                    $silent[] = "{$table}.{$column}: `added_by` names {$axis['added_by']}, which is not a migration of this repository";

                    continue;
                }
                if (mb_strlen($this->docblockOf($migration)) < self::A_REASON_NOT_A_WORD) {
                    $silent[] = "{$table}.{$column}: " . basename($migration) . ' adds a market column and carries no docblock saying why';
                }
            }
        }

        $this->assertSame([], $silent, 'a market column is added and the reason is nowhere a reader would look');
    }

    /**
     * A table whose scope says nobody has decided its owner is not a table this programme has given an owner column to.
     *
     * ## The gap this closes
     *
     * Two scans above read owner columns, and BOTH of them skip this case. `ownerColumnsGivenToTablesNoMigrationCreates()` exists for the
     * dump's tables and begins by throwing away every table a migration of this repository creates. The scope check reads the register and
     * never reads a migration at all. So a table created HERE, filed `inherited` -- "scope NOT decided, deciding it is A1-10's remaining
     * work" -- could be given `storefront_country` by a migration of this programme, acted on by a service, and the register would go on
     * calling its owner an open question. Nothing could fail.
     *
     * Measured 2026-12-09, that was true of FOUR tables, every one of them a market decision this programme took and documented in its own
     * migration: `category_shipping_costs` (`2026_12_22_100100`, H1-14), `email_templates` (`2027_01_11_100000`, I1-03),
     * `notification_messages` (`2027_01_10_100000`, I1-03) and `robots_meta_contents` (`2027_02_09_100000`, A1-V2). A1-10's own fifth
     * criterion already said the first of them carried a market, so the card and the machine-readable register disagreed, and the register
     * was the one being read by the guard.
     *
     * ## Why this cannot drift
     *
     * The scan is the authority. A fifth table given an owner column while its scope says undecided fails here, and the only way to pass is
     * to name the owner the migration gave it -- which is the work, not a classification.
     */
    public function test_no_table_whose_owner_is_undecided_is_given_an_owner_column_by_this_programme(): void
    {
        $given = $this->ownerColumnsGivenToTablesMigrationsCreate();
        $this->assertNotEmpty($given, 'the scan read nothing, so this guard would pass by proving nothing');

        $undecided = [];
        foreach ($given as $table => $columns) {
            $scope = (string) ($this->register()['tables'][$table]['scope'] ?? '');
            if (!in_array($scope, self::UNDECIDED_SCOPES, true)) {
                continue;
            }

            $undecided[] = "{$table}: scope '{$scope}' says the owner is not decided, and " . implode(', ', array_map(
                static fn (string $column, string $migration): string => $migration . ' gives it `' . $column . '`',
                array_keys($columns),
                array_values($columns),
            ));
        }

        $this->assertSame(
            [],
            $undecided,
            'These tables are filed as having no owner scope decided, and a migration of this programme decided it. Give each the scope '
            . "its column carries, with the `why` the migration's own docblock states, and take it out of the frozen bucket:\n  "
            . implode("\n  ", $undecided),
        );
    }

    /**
     * A market or company column added to a table this repository CREATES is named in its `by`, or recorded as a second owner axis.
     *
     * The register gives a created table ONE scope and one `by`, which was enough while a table had one owner. It is not: a sales-channel
     * account is identified by its account id AND belongs to a market AND keeps one company's books, and a stock pool is identified by its
     * shelf AND belongs to a market. The dump's tables have carried several axes since round 18, one entry each; a created table could not,
     * so five of this programme's own market and company decisions were in the schema, read by code, and nowhere in the register:
     * `inventory_pools`, `odoo_posting_queue`, `sales_channel_accounts` (both axes), `storefront_legal_acceptances` and
     * `payment_routing_rules`.
     *
     * `also_owned_by` is where they go, in the same shape and with the same demands as the dump's section: the scope, the column, the
     * migration that adds it and a reason long enough to be a sentence. It is checked in both directions, so an axis cannot be written for a
     * column no migration adds, and a column cannot be added without an axis.
     */
    public function test_every_market_column_added_to_a_table_this_repository_creates_is_named_or_recorded(): void
    {
        $given = $this->ownerColumnsGivenToTablesMigrationsCreate();
        $this->assertNotEmpty($given, 'the scan read nothing, so this guard would pass by proving nothing');

        $wrong = [];

        foreach ($this->register()['tables'] as $table => $entry) {
            $by = (string) ($entry['by'] ?? '');
            $columns = $given[$table] ?? [];

            foreach ($entry['also_owned_by'] ?? [] as $axis) {
                $column = (string) ($axis['by'] ?? '');
                if (!array_key_exists($column, $columns)) {
                    $wrong[] = "{$table}: `also_owned_by` names `{$column}` and no migration of this programme adds it to this table";
                }
            }

            foreach ($columns as $column => $migration) {
                if (!in_array($column, self::MARKET_COLUMNS, true)
                    || preg_match('/\b' . preg_quote($column, '/') . '\b/', $by) === 1) {
                    continue;
                }

                $axes = array_values(array_filter(
                    $entry['also_owned_by'] ?? [],
                    static fn (array $axis): bool => ($axis['by'] ?? null) === $column,
                ));

                if ($axes === []) {
                    $wrong[] = "{$table}: {$migration} gives it `{$column}`, which its `by` does not name and `also_owned_by` does not "
                        . 'record';

                    continue;
                }

                $axis = $axes[0];
                if (!in_array($axis['scope'] ?? null, self::MARKET_SCOPES, true)) {
                    $wrong[] = "{$table}.{$column}: the axis names scope '" . (string) ($axis['scope'] ?? '') . "', which is not one a "
                        . 'market column can carry';
                }
                if (($axis['added_by'] ?? null) !== $migration) {
                    $wrong[] = "{$table}.{$column}: the axis credits " . (string) ($axis['added_by'] ?? '(nothing)')
                        . "; the migration that adds the column is {$migration}";
                }
                if (mb_strlen(trim((string) ($axis['why'] ?? ''))) < self::A_REASON_NOT_A_WORD) {
                    $wrong[] = "{$table}.{$column}: the axis gives no reason a reader could use";
                }
            }
        }

        $this->assertSame([], $wrong, "A market or company column is in the schema and not in the register:\n  " . implode("\n  ", $wrong));
    }

    /**
     * A migration that adds an owner column through a VARIABLE table name says which columns it adds, and to which tables.
     *
     * ## The gap this closes
     *
     * `declares` exists because `Schema::create($name, ...)` cannot be read statically. The same is true of `Schema::table($name, ...)`, and
     * nothing said so: the scan below reads a block whose table it cannot name, finds nothing, and moves on. So the scans that are supposed
     * to catch an ownership decision taken without a record were blind to every decision taken in a LOOP over a list of tables -- which is
     * how this programme writes a migration that treats two tables alike.
     *
     * Measured 2026-12-09, four migrations do exactly that, and between them they add EIGHT owner columns to six tables:
     * `2026_12_03_100000` gives `refund_requests` and `refund_transactions` both `storefront_country` and `legal_entity_id`;
     * `2026_12_05_100000` and `2026_12_05_120000` each give `wallet_transactions` and `loyalty_point_transactions` `storefront_country`;
     * `2026_12_23_100000` gives `integration_settings` and `provider_cities` `country`. The first four tables were all filed `inherited` --
     * owner not decided -- and A1-10's fifth criterion said in prose that the register filed the two ledgers as `storefront`. It did not.
     *
     * ## Why this cannot drift
     *
     * The declaration is not an exemption. A migration that adds an owner column through a variable and does not declare it fails here; a
     * declaration kept for a migration that no longer adds one fails too, exactly as `declares` does for creates; and the declared columns
     * are fed to the two cases above, so a declared table whose scope says its owner is undecided fails there.
     */
    public function test_a_migration_that_adds_an_owner_column_through_a_variable_declares_what_it_adds(): void
    {
        $scanned = $this->migrationsThatAddAnOwnerColumnThroughAVariable();
        $declared = array_keys($this->register()[self::VARIABLE_ADDS]);
        sort($scanned);
        sort($declared);

        $this->assertSame(
            $scanned,
            $declared,
            'Every migration that adds an owner column through a variable table name must be in `' . self::VARIABLE_ADDS . '`, and no '
            . 'other. A missing one leaves an ownership decision invisible to both scans; a stale one claims a decision nobody takes.',
        );

        $wrong = [];
        $tables = $this->register()['tables'];
        foreach ($this->register()[self::VARIABLE_ADDS] as $migration => $columnsByTable) {
            foreach ($columnsByTable as $table => $columns) {
                if (!array_key_exists($table, $tables)) {
                    $wrong[] = "{$migration}: declares `{$table}`, which this register does not classify";
                }
                foreach ($columns as $column) {
                    if (!in_array($column, self::OWNER_COLUMNS, true)) {
                        $wrong[] = "{$migration}: declares `{$table}.{$column}`, which is not an owner column";
                    }
                }
            }
        }

        $this->assertSame([], $wrong, implode("\n", $wrong));
    }

    /**
     * The migrations of this programme whose `Schema::table` names its table with something this file cannot read, and which write an owner
     * column inside that block.
     *
     * @return list<string>
     */
    private function migrationsThatAddAnOwnerColumnThroughAVariable(): array
    {
        $methods = implode('|', self::COLUMN_METHODS);
        $found = [];

        foreach ($this->migrationFiles() as $file) {
            $base = basename($file);
            if (strcmp(substr($base, 0, 17), self::FIRST_OF_THIS_PROGRAMME) < 0) {
                continue;
            }

            $source = (string) file_get_contents($file);
            preg_match_all('/Schema::table\(\s*(?:table:\s*)?([^,]+),(.*?)(?=Schema::(?:create|table)\(|createTableOnce\(|$)/s', $source, $blocks, PREG_SET_ORDER);

            foreach ($blocks as $block) {
                if ($this->nameInSource(trim($block[1]), $source) !== null) {
                    continue;
                }

                preg_match_all('/->(?:' . $methods . ')\(\s*(?:column:\s*)?([^,)]+)[,)]/', $block[2], $columns);
                foreach ($columns[1] as $written) {
                    $column = $this->nameInSource(trim($written), $source);
                    if ($column !== null && in_array($column, self::OWNER_COLUMNS, true)) {
                        $found[$base] = true;

                        break;
                    }
                }
            }
        }

        return array_keys($found);
    }

    /**
     * The owner columns a migration of this programme adds to a table this repository's own migrations CREATE.
     *
     * The sibling scan reads the other side of the same question -- the tables no migration creates -- and this one is deliberately
     * `Schema::table` only: a column written inside a `Schema::create` block is part of the table's own definition and is already covered by
     * the scope of its entry.
     *
     * @return array<string, array<string, string>> table => column => the migration that adds it
     */
    private function ownerColumnsGivenToTablesMigrationsCreate(): array
    {
        $created = $this->tablesCreatedByMigrations();
        $methods = implode('|', self::COLUMN_METHODS);
        $given = [];

        foreach ($this->migrationFiles() as $file) {
            $base = basename($file);
            if (strcmp(substr($base, 0, 17), self::FIRST_OF_THIS_PROGRAMME) < 0) {
                continue;
            }

            $source = (string) file_get_contents($file);
            preg_match_all('/Schema::table\(\s*(?:table:\s*)?([^,]+),(.*?)(?=Schema::(?:create|table)\(|createTableOnce\(|$)/s', $source, $blocks, PREG_SET_ORDER);

            foreach ($blocks as $block) {
                $table = $this->nameInSource(trim($block[1]), $source);
                if ($table === null || !array_key_exists($table, $created)) {
                    continue;
                }

                preg_match_all('/->(?:' . $methods . ')\(\s*(?:column:\s*)?([^,)]+)[,)]/', $block[2], $columns);
                foreach ($columns[1] as $written) {
                    $column = $this->nameInSource(trim($written), $source);
                    if ($column !== null && in_array($column, self::OWNER_COLUMNS, true)) {
                        $given[$table][$column] ??= $base;
                    }
                }
            }
        }

        // What a variable table name hid: the migration declares it, and from here on it is read exactly like a column the scan could see.
        foreach ($this->register()[self::VARIABLE_ADDS] as $migration => $columnsByTable) {
            foreach ($columnsByTable as $table => $columns) {
                if (!array_key_exists($table, $created)) {
                    continue;
                }

                foreach ($columns as $column) {
                    $given[$table][$column] ??= $migration;
                }
            }
        }

        ksort($given);

        return $given;
    }

    /** The entity type whose rows of the mapping own a table, as its `by` writes it, or null when `by` does not name the mapping. */
    private function entityTypeNamedBy(array $entry): ?string
    {
        $pattern = '/^' . preg_quote(StorefrontVisibility::TABLE, '/') . "\.storefront_country where entity_type = '([a-z_]+)'$/";

        return preg_match($pattern, (string) ($entry['by'] ?? ''), $found) === 1 ? $found[1] : null;
    }

    /** @return list<class-string> every model whose reads the mapping narrows, found by the trait and not by a list */
    private function modelsNarrowedByTheMapping(): array
    {
        $models = [];
        foreach (glob($this->basePath() . '/app/Models/*.php') ?: [] as $file) {
            $model = 'App\\Models\\' . basename($file, '.php');
            if (class_exists($model) && in_array(HasStorefrontVisibility::class, class_uses($model) ?: [], true)) {
                $models[] = $model;
            }
        }

        return $models;
    }

    /** The table a model reads, by the framework's own rule and without booting the model. */
    private function tableOf(string $model): string
    {
        $class = new ReflectionClass($model);

        $plain = $class->isSubclassOf(Pivot::class) ? Str::singular($class->getShortName()) : Str::pluralStudly($class->getShortName());

        return $class->getDefaultProperties()['table'] ?? Str::snake($plain);
    }

    /** Whether one of the register's sections gives the table a market or a selling company of its own. */
    private function hasARecordedMarketOrCompany(string $table, array $register): bool
    {
        $scopes = [
            $register['tables'][$table]['scope'] ?? null,
            ...array_column($register['tables'][$table]['also_owned_by'] ?? [], 'scope'),
            ...array_column($register[self::GIVEN][$table]['owners'] ?? [], 'scope'),
            $register[self::THROUGH_THE_MAPPING][$table]['scope'] ?? null,
        ];

        return array_intersect(array_filter($scopes), [...self::MARKET_SCOPES, self::A_SET_OF_STOREFRONTS]) !== [];
    }

    /**
     * Whether a file of the application other than the class's own calls the method: `->name(` or `::name(` where the class is named, or --
     * for a query scope, which the framework calls -- a model that adds it.
     */
    private function isReached(string $class, string $method): bool
    {
        $short = (new ReflectionClass($class))->getShortName();
        $call = is_subclass_of($class, Scope::class)
            ? '/addGlobalScope\(new ' . $short . '\(/'
            : '/(?:->|::)' . preg_quote($method, '/') . '\(/';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->basePath() . '/app')) as $file) {
            if ($file->getExtension() !== 'php' || $file->getBasename('.php') === $short) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            if (str_contains($source, $short) && preg_match($call, $source) === 1) {
                return true;
            }
        }

        return false;
    }

    /** The path of the migration with this file name, or null when no migration of this repository has it. */
    private function migrationNamed(string $name): ?string
    {
        foreach ($this->migrationFiles() as $path) {
            if (basename($path) === $name) {
                return $path;
            }
        }

        return null;
    }

    /** The first docblock of a file, without its delimiters; the empty string when it has none. */
    private function docblockOf(string $path): string
    {
        return preg_match('#/\*\*(.*?)\*/#s', (string) file_get_contents($path), $found) === 1 ? trim($found[1]) : '';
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

    /**
     * Every owner column a migration of THIS programme adds to a table no migration of this repository creates.
     *
     * Reads the source, like every other scan here, so the answer comes from the file that makes the decision. Three things it has to get
     * right, each learned from getting it wrong first:
     *
     *   - the table name may be a `self::CONST`, which is this programme's house style (`2026_11_26_100000` names `orders` that way), so
     *     an unresolved name is skipped rather than guessed at;
     *   - the COLUMN name may be a constant too, and `storefront_country` usually is, so the same resolution runs on it -- a literal-only
     *     scan found none of the six;
     *   - a block runs to the NEXT `create` or `table` and not to the next `Schema::`: a guard written inside the closure
     *     (`if (!Schema::hasColumn(...))`) ended it before the column, which is how the market of `support_tickets` went unrecorded;
     *   - only a method that CREATES a column counts (see COLUMN_METHODS), or an index over `seller_id` reads as an ownership decision.
     *
     * @return array<string, array<string, string>> table => column => the migration that adds it
     */
    private function ownerColumnsGivenToTablesNoMigrationCreates(): array
    {
        $created = $this->tablesCreatedByMigrations();
        $methods = implode('|', self::COLUMN_METHODS);
        $given = [];

        foreach ($this->migrationFiles() as $file) {
            $base = basename($file);
            if (strcmp(substr($base, 0, 17), self::FIRST_OF_THIS_PROGRAMME) < 0) {
                continue;
            }

            $source = (string) file_get_contents($file);
            preg_match_all('/(?:Schema::(?:create|table)|createTableOnce)\(\s*(?:table:\s*)?([^,]+),(.*?)(?=Schema::(?:create|table)\(|createTableOnce\(|$)/s', $source, $blocks, PREG_SET_ORDER);

            foreach ($blocks as $block) {
                $table = $this->nameInSource(trim($block[1]), $source);
                if ($table === null || array_key_exists($table, $created)) {
                    continue;
                }

                preg_match_all('/->(?:' . $methods . ')\(\s*(?:column:\s*)?([^,)]+)[,)]/', $block[2], $columns);
                foreach ($columns[1] as $written) {
                    $column = $this->nameInSource(trim($written), $source);
                    if ($column !== null && in_array($column, self::OWNER_COLUMNS, true)) {
                        $given[$table][$column] ??= $base;
                    }
                }
            }
        }

        ksort($given);

        return $given;
    }

    /** A quoted name, or a `self::CONST` this file assigns one to; null when the source does not say. */
    private function nameInSource(string $written, string $source): ?string
    {
        if (preg_match("/^'([a-z0-9_]+)'$/", $written, $literal) === 1) {
            return $literal[1];
        }
        if (preg_match('/^(?:self|static)::([A-Z_0-9]+)$/', $written, $constant) === 1
            && preg_match("/const\s+{$constant[1]}\s*=\s*'([a-z0-9_]+)'/", $source, $value) === 1) {
            return $value[1];
        }

        return null;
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

        foreach (['tables', 'scopes', 'declares', self::VARIABLE_ADDS, 'inherited_frozen_at', self::THROUGH_THE_MAPPING, self::ENFORCED] as $key) {
            $this->assertArrayHasKey($key, $register, self::REGISTER . " must hold a '{$key}' key");
        }

        return $register;
    }

    private function basePath(): string
    {
        return dirname(__DIR__, 3);
    }
}
