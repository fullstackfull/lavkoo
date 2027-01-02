<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\MoneyColumnPrecisionScanner;

/**
 * Every money column the shared test harness builds is at least as wide as the column the migrations give production.
 *
 * ## The mistake this exists to stop
 *
 * `users.wallet_balance` was declared at SIX precisions inside `tests/Support`: `decimal(16,2)`, `decimal(18,12)`,
 * `decimal(21,12)`, `decimal(40,20)`, and `integer()` with no fraction at all. Production has had two:
 * `2025_07_13_021823_modify_wallet_balance_column_in_users_table` makes it `decimal(18,12)` and
 * `2026_05_07_000001_update_all_decimal_columns_to_40_20` makes it `DECIMAL(40,20)`. `(16,2)` and `(21,12)` model no
 * state the platform has ever had.
 *
 * That is not a tidiness point. `BuildsPaymentRequestsTable` declared `payment_requests.payment_amount` as
 * `decimal(24,2)` where the migration gives `DECIMAL(40,20)`, so every test of a three-decimal currency measured a
 * column four fils narrower than production: 10.234 KWD came back 10.23, and requirement D2-10's gap text recorded the
 * harness's own truncation as a platform defect. A fixture narrower than production understates the platform exactly as
 * badly as one wider overstates it, and both are found the same way -- by reading the migrations instead of typing a
 * remembered shape.
 *
 * ## What it proves, and what it cannot
 *
 * It compares TEXT: what `tests/Support` declares against what `database/migrations` and the modules' migrations
 * declare. It says nothing about runtime behaviour, and on SQLite it describes nothing observable at all -- SQLite has
 * no decimal type and stores whatever it is given, so a column declared `(16,2)` there keeps all twenty decimals and no
 * SQLite assertion can see this guard's subject. These declarations bite on MySQL and MariaDB, which is where CI runs
 * half the suite and where the engine gate runs. `CartThreeDecimalPriceTest` is the behaviour half of the same claim:
 * it reads the engine's own `numeric_scale` and skips on SQLite.
 *
 * It reads the shared fixtures in `tests/Support`, not the tables a single test file builds inline. Those exist and
 * carry the same risk; they are the next tree to bring under this guard, not a thing it silently covers.
 *
 * It asks about DECIMALS only, and that is not the whole of what a fixture can get wrong about a column.
 * `HarnessColumnTypesMatchProductionTest` asks the rest -- kind and width, for every other type the scanner reads --
 * and was written after this guard failed to see `shops.setup_guide_app` built as a `longText` where the migration
 * creates a `json`, and `products.meta_title` built as a `text` where the migration creates a `string`. The two share
 * this scanner and divide the question: a decimal against a decimal is this file's, and everything else is that one's.
 *
 * ## The rule
 *
 * A harness declaration passes if it is at least as wide as the column production has NOW, in precision and in scale.
 * Narrower than that, it must be exactly a state the migrations show the column has had -- the pre-sweep state, say --
 * and the trait must say in a comment that modelling an earlier state is what it is doing. A `(16,2)` that was never
 * anybody's state fails, and so does a `(21,12)` that is the pre-sweep state of `payment_requests.payment_amount` but
 * never of `users.wallet_balance`. Which is which can only be known by parsing: no list typed here would survive the
 * next migration.
 *
 * Both directions of the comparison are read out of the migrations themselves: the `->change()` calls of the ordinary
 * ones, and the plain SQL strings of the 40,20 sweep, whose `down()` names the state each column had before it. A state
 * a migration can revert to is a state production has had.
 */
class HarnessMoneyColumnsMatchProductionTest extends TestCase
{
    /** Where the platform declares its own columns. The installation dump is not in this repository, so migrations are all there is. */
    private const MIGRATION_TREES = [
        'database/migrations',
        'Modules/AI/database/migrations',
        'Modules/Blog/database/migrations',
        'Modules/TaxModule/database/migrations',
    ];

    /** The shared fixtures. A test file's own inline table is out of scope, as the docblock says. */
    private const HARNESS_TREE = 'tests/Support';

    /** Decimals that measure a place, how freely a machine writes, or a part out of a hundred, and not money. */
    private const NOT_AN_AMOUNT = [
        'address_cities.latitude', 'address_cities.longitude', 'ai_settings.temperature',
        'coupons.shop_share_percent', 'discount_agreements.shop_percent', 'order_discount_shares.shop_percent',
        'legal_entity_commission_invoices.tax_percent', 'profile_commission_lines.share_percent', 'profile_commission_rules.percent', 'profile_order_credits.share_percent',
        'wholesale_groups.percent', 'wholesale_order_lines.percent',
    ];

    /** What a trait writes in a comment to say that a narrower declaration models an earlier state on purpose. */
    private const EARLIER_STATE_MARKER = 'pre-sweep';

    /**
     * The floors the scan must clear before any claim it makes means anything.
     *
     * Floors and not exact counts: a new money column in a migration is ordinary work and must not fail a guard that is
     * about the harness. What must fail is a scan that has quietly stopped reading -- a renamed directory, a parser that
     * no longer recognises the form the migrations are written in -- which is what going UNDER these numbers means.
     */
    private const MONEY_COLUMNS_AT_LEAST = 164;
    /**
     * 506 before 2026-11-30, when 35 declarations across 29 fixtures stopped being decimals because production has
     * never declared their column one: see `test_no_fixture_builds_a_decimal_for_a_column_the_migrations_make_a_string`.
     */
    private const HARNESS_DECIMALS_AT_LEAST = 471;
    private const COMPARISONS_AT_LEAST = 419;

    /**
     * The money-carrying columns the migrations declare a STRING, which is the other half of this guard's subject.
     *
     * Each is a column an early migration turned into a `varchar` and no later migration turned back: the currency
     * rate (which `App\Services\Fulfillment\Readiness\Compatibility\ColumnExpectation::RATE` already documents as
     * TEXT in production), a product's discount and tax, and a withdrawal's amount. They are named here so that the
     * new guard fails when the scan stops finding them instead of passing on an empty set -- a guard that reads
     * nothing reports nothing wrong.
     */
    private const PRODUCTION_STRING_MONEY_COLUMNS = [
        'currencies.exchange_rate',
        'products.discount',
        'products.tax',
        'withdraw_requests.amount',
    ];

    /** The Blueprint types that make a column a string in the database, whatever is written through it. */
    private const STRING_TYPES = ['string', 'char', 'text'];

    /**
     * The harness declarations the scan cannot resolve, one entry per file, with what is unreadable and why.
     *
     * Each is a declaration whose table, column or precision is decided when the code runs: a loop that builds eighteen
     * tables from one closure, a column name taken from a map, a precision read out of the migration. None can be
     * checked against a column, so each is named here instead, and the count is closed: a new unreadable declaration
     * fails this guard rather than disappearing into the gap between what the scan reads and what it judges.
     *
     * @var array<string, array{count: int, why: string}>
     */
    private const UNREADABLE = [
        'tests/Support/BuildsStaffReportWorld.php' => [
            'count' => 1,
            'why' => 'one loop gives `orders` and `refund_transactions` the currency and the rate a row was sold in; the rate is declared decimal(24,8), as both migrations write it',
        ],
        'tests/Support/SetsAnOperatingRule.php' => [
            'count' => 1,
            'why' => 'a small table is made from a list of names for a test that asks what a rule does; a column of money in it is decimal(24,4), and none of those tests adds money up',
        ],
        'tests/Support/BuildsDispatchWorld.php' => [
            'count' => 1,
            'why' => 'one closure adds whichever of `orders` and `order_details` money columns the test schema is missing, so neither the table nor the column is written down',
        ],
        'tests/Support/BuildsMarketAccountSchema.php' => [
            'count' => 4,
            'why' => '`createLedger($ledger)` builds the wallet and the loyalty ledger from one closure; both are declared decimal(40,20)',
        ],
        'tests/Support/BuildsPanelOrderEditTables.php' => [
            'count' => 2,
            'why' => 'the five `order_transactions` amounts are built in a loop, and `addColumnsThatAreMissing` takes its column name from a map of types',
        ],
        'tests/Support/BuildsPaymentRequestsTable.php' => [
            'count' => 1,
            'why' => 'the one fixture that already does this right: it spreads `paymentAmountScale()`, which reads the precision out of the migration',
        ],
        'tests/Support/GrantsSellerMarkets.php' => [
            'count' => 4,
            'why' => 'one closure creates seventeen tables of the digital catalogue, so a column it adds belongs to all of them; `payout_amount` and `exchange_rate` are declared by no migration at all. It was five while that closure also built `digital_product_variations`, whose price it declared decimal(24,8) -- its create migration\'s precision, and not production\'s since the 2026-05-07 sweep widened every money column to decimal(40,20). That table has an owner now ({@see \Tests\Support\DigitalProductVariationsTable}), which is the only way a shared closure stops being able to get one table\'s precision wrong.',
        ],
        'tests/Support/PublicAnswers/WholeShop.php' => [
            'count' => 1,
            'why' => 'it builds every table of the platform from `tests/Fixtures/whole-shop-structure.json`; each amount is declared decimal(40,20)',
        ],
        'tests/Support/Structure/TheInstallation.php' => [
            'count' => 1,
            'why' => 'it builds the tables of an installation from its own dump, and each amount has the precision the dump gives it',
        ],
        'tests/Support/BuildsOdooDocuments.php' => [
            'count' => 1,
            'why' => 'the tables come from whole-shop-structure.json, and an amount is declared decimal(30,12), wider than production',
        ],
    ];

    /** @var ?array<string, array{current: array{0: int, 1: int}, states: array<string, string>}> */
    private static ?array $production = null;

    /** @var ?array<string, array{type: string, at: string}> */
    private static ?array $productionStrings = null;

    /** @var ?list<array<string, mixed>> */
    private static ?array $harness = null;

    public function test_the_scan_reads_the_migrations_money_columns_and_the_harnesss_declarations(): void
    {
        $columns = $this->production();

        $decimals = array_filter(
            $this->harness(),
            fn (array $declaration) => $declaration['type'] === 'decimal' && $declaration['unresolved'] === [],
        );

        $compared = array_filter(
            $decimals,
            fn (array $declaration) => isset($columns[$declaration['table'] . '.' . $declaration['column']]),
        );

        $this->assertGreaterThanOrEqual(
            self::MONEY_COLUMNS_AT_LEAST,
            count($columns),
            sprintf('the scan found %d money columns in the migrations and this repository has at least %d: it has stopped reading them', count($columns), self::MONEY_COLUMNS_AT_LEAST),
        );

        $this->assertGreaterThanOrEqual(
            self::HARNESS_DECIMALS_AT_LEAST,
            count($decimals),
            sprintf('the scan read %d decimal declarations in %s and it holds at least %d: it has stopped reading them', count($decimals), self::HARNESS_TREE, self::HARNESS_DECIMALS_AT_LEAST),
        );

        // The number that matters: a declaration whose table and column no migration names cannot be compared with
        // anything, and most of those are dump-only or test-only tables. This is how many claims the next test makes.
        $this->assertGreaterThanOrEqual(
            self::COMPARISONS_AT_LEAST,
            count($compared),
            sprintf('%d harness declarations name a column the migrations declare, and at least %d do: the two trees have stopped meeting', count($compared), self::COMPARISONS_AT_LEAST),
        );
    }

    public function test_it_reads_both_forms_the_migrations_declare_a_precision_in(): void
    {
        $columns = $this->production();

        $this->assertSame(
            ['18,12', '40,20'],
            array_keys($columns['users.wallet_balance']['states']),
            'users.wallet_balance has had exactly two states: the ->change() of 2025_07_13_021823 and the raw ALTER of the 40,20 sweep. Reading one and not the other is how a harness comes to model a shape production never had',
        );

        $this->assertSame([40, 20], $columns['users.wallet_balance']['current'], 'the sweep is the last word on users.wallet_balance, and its down() is not');

        $this->assertSame(
            ['21,12', '24,2', '40,20'],
            array_keys($columns['payment_requests.payment_amount']['states']),
            'payment_requests.payment_amount is the column whose harness copy was recorded as a platform defect; (21,12) IS one of its real states, which is why no list of good precisions can be typed by hand',
        );
    }

    /**
     * The shape itself, and not only whether a fixture copies it: an amount of eighteen digits with twelve of them behind the point ends at 999,999.99, which an order in
     * pounds passes, and without a strict mode the database writes 999,999.99 in place of the amount and says nothing.
     */
    public function test_no_amount_ends_below_ten_million(): void
    {
        $short = array_filter(
            $this->production(),
            static fn (array $column, string $name): bool => $column['current'][1] >= 2 && $column['current'][0] - $column['current'][1] < 7 && !in_array($name, self::NOT_AN_AMOUNT, true),
            ARRAY_FILTER_USE_BOTH,
        );

        $this->assertSame([], array_map(static fn (array $column): string => implode(',', $column['current']), $short));
    }

    public function test_no_money_column_the_harness_builds_is_narrower_than_the_column_production_has(): void
    {
        $columns = $this->production();
        $narrower = [];

        foreach ($this->harness() as $declaration) {
            if ($declaration['unresolved'] !== [] || $declaration['type'] !== 'decimal') {
                continue;
            }

            $column = $columns[$declaration['table'] . '.' . $declaration['column']] ?? null;
            $verdict = $column === null ? null : $this->verdictOn(
                declaration: $declaration,
                column: $column,
                theTraitSaysSo: $this->namesTheEarlierState(code: (string) file_get_contents($this->root() . '/' . $declaration['file'])),
            );

            if ($verdict !== null) {
                $narrower[] = $verdict;
            }
        }

        $this->assertSame(
            [],
            $narrower,
            "A fixture declares a money column narrower than the column the migrations give production, so a test of it measures a column that does not exist. Widen it to what production has, or -- if the suite is about an earlier state -- declare that state exactly and say so in a comment naming the pre-sweep state:\n - " . implode("\n - ", $narrower),
        );
    }

    public function test_every_money_column_the_harness_builds_is_declared_decimal(): void
    {
        $columns = $this->production();
        $wrongType = [];

        foreach ($this->harness() as $declaration) {
            if ($declaration['type'] === 'decimal' || $declaration['column'] === null || $declaration['table'] === null) {
                continue;
            }

            $column = $columns[$declaration['table'] . '.' . $declaration['column']] ?? null;
            if ($column === null) {
                continue;
            }

            $wrongType[] = sprintf(
                '%s:%d declares %s.%s as %s(); production declares it decimal(%d,%d) (%s)',
                $declaration['file'],
                $declaration['line'],
                $declaration['table'],
                $declaration['column'],
                $declaration['type'],
                $column['current'][0],
                $column['current'][1],
                $column['states'][implode(',', $column['current'])],
            );
        }

        $this->assertSame(
            [],
            $wrongType,
            "A fixture builds a money column as something other than a decimal. An integer keeps no fraction and a float keeps an approximation of one, so money written through it is not the money the platform stores:\n - " . implode("\n - ", $wrongType),
        );
    }

    /**
     * A fixture must not build a decimal for a column the migrations make a string, which is the error this guard
     * missed for as long as it only read production's decimals.
     *
     * `test_no_money_column_the_harness_builds_is_narrower_than_the_column_production_has` compares a harness decimal
     * with a production decimal, and `..._is_declared_decimal` catches a harness integer or float on a production
     * decimal. Neither can see a harness decimal whose column production declares a `varchar`, because such a column
     * is not in the decimal map at all -- so 35 declarations in 29 fixtures sat on four columns unnoticed:
     * `currencies.exchange_rate` (`2021_06_03_104531_ex_rate_update`), `products.discount`
     * (`2021_06_04_195853_product_dis_tax`), `products.tax` (`2025_08_23_235027_modify_tax_related_column_in_products_table`)
     * and `withdraw_requests.amount` (`2021_06_03_222413_amount_withdraw_req`).
     *
     * It is the same mistake as the narrow decimal and it loses money the same way round. A `varchar` keeps every
     * digit it is given; `decimal(16,2)` keeps two. A fixture that declares the narrow decimal makes a 2.775 KWD
     * product tax read back 2.78 and a 10.234 KWD flat discount read back 10.23, where production returns both whole
     * -- so a three-decimal test measures a truncation production does not have, which is how
     * `payment_requests.payment_amount` came to be recorded as a platform defect. It also hides the opposite risk: a
     * `varchar` sorts and takes MAX lexicographically on MySQL and MariaDB, so '9' outranks '10', and a fixture that
     * declares a decimal can never show it.
     *
     * The direction is one-way on purpose: declaring the string production has is always right, and a decimal is
     * always wrong, so no exception list is needed.
     */
    public function test_no_fixture_builds_a_decimal_for_a_column_the_migrations_make_a_string(): void
    {
        $strings = $this->productionStrings();

        $this->assertSame(
            self::PRODUCTION_STRING_MONEY_COLUMNS,
            array_values(array_intersect(self::PRODUCTION_STRING_MONEY_COLUMNS, array_keys($strings))),
            'the migrations turn these four money columns into a varchar and the scan no longer reads one of them, so this guard would pass on an empty set',
        );

        $decimalsOnAString = [];
        foreach ($this->harness() as $declaration) {
            if ($declaration['type'] !== 'decimal' || $declaration['unresolved'] !== []) {
                continue;
            }

            $column = $strings[$declaration['table'] . '.' . $declaration['column']] ?? null;
            if ($column === null) {
                continue;
            }

            $decimalsOnAString[] = sprintf(
                '%s:%d declares %s.%s decimal(%d,%d); the migrations make it %s() at %s',
                $declaration['file'],
                $declaration['line'],
                $declaration['table'],
                $declaration['column'],
                $declaration['precision'],
                $declaration['scale'],
                $column['type'],
                $column['at'],
            );
        }

        $this->assertSame(
            [],
            $decimalsOnAString,
            "A fixture builds a decimal for a column production keeps as a string, so a test of it measures a rounding production does not do. Declare the string the migration declares:\n - " . implode("\n - ", $decimalsOnAString),
        );
    }

    public function test_the_declarations_the_scan_cannot_read_are_named_one_by_one(): void
    {
        $unreadable = [];
        foreach ($this->harness() as $declaration) {
            if ($declaration['type'] === 'decimal' && $declaration['unresolved'] !== []) {
                $unreadable[$declaration['file']][] = $declaration['line'] . ': ' . implode(' and ', $declaration['unresolved']);
            }
        }

        $unaccounted = [];
        foreach ($unreadable as $file => $lines) {
            $expected = self::UNREADABLE[$file]['count'] ?? null;
            if ($expected === null) {
                $unaccounted[] = sprintf('%s has %d declaration(s) the scan cannot read (%s) and UNREADABLE does not name it', $file, count($lines), implode('; ', $lines));
            } elseif ($expected !== count($lines)) {
                $unaccounted[] = sprintf('%s has %d declaration(s) the scan cannot read (%s), UNREADABLE says %d', $file, count($lines), implode('; ', $lines), $expected);
            }
        }

        foreach (self::UNREADABLE as $file => $entry) {
            if (!isset($unreadable[$file])) {
                $unaccounted[] = sprintf('%s is listed as having %d unreadable declaration(s) and has none: delete the entry', $file, $entry['count']);
            }
            $this->assertNotSame('', trim($entry['why']), $file . ' is listed without saying why its declaration cannot be read');
        }

        $this->assertSame(
            [],
            $unaccounted,
            "The declarations this guard reads but cannot judge must be named, so that the gap between the two is visible. Add the entry with why the declaration cannot be read -- or write the table and column out so that it can be:\n - " . implode("\n - ", $unaccounted),
        );
    }

    public function test_a_declaration_narrower_than_production_passes_only_as_an_exact_earlier_state_the_trait_owns(): void
    {
        $column = ['current' => [40, 20], 'states' => ['18,12' => 'the-change-migration.php:15', '40,20' => 'the-sweep.php:95']];
        $at = fn (int $precision, int $scale, bool $implicit = false) => [
            'file' => 'fixture.php', 'line' => 1, 'table' => 'users', 'column' => 'wallet_balance',
            'precision' => $precision, 'scale' => $scale, 'implicit' => $implicit,
        ];

        $this->assertNull($this->verdictOn(declaration: $at(40, 20), column: $column, theTraitSaysSo: false), 'the state production is in now is always sound');
        $this->assertNull($this->verdictOn(declaration: $at(40, 30), column: $column, theTraitSaysSo: false), 'wider than production cannot truncate what production keeps');
        $this->assertNull($this->verdictOn(declaration: $at(18, 12), column: $column, theTraitSaysSo: true), 'an exact earlier state is allowed to a trait that says that is what it models');

        $this->assertStringContainsString(
            'no comment in the file says modelling an earlier state is deliberate',
            (string) $this->verdictOn(declaration: $at(18, 12), column: $column, theTraitSaysSo: false),
            'the same earlier state is refused to a trait that does not say so, because otherwise every drifted fixture reads as a deliberate one',
        );

        $this->assertStringContainsString(
            'narrower than every state this column has had',
            (string) $this->verdictOn(declaration: $at(16, 2), column: $column, theTraitSaysSo: true),
            'two decimals is narrower than anything this column has ever been, and no comment makes that a state production has had',
        );

        $this->assertStringContainsString(
            'matches no state this column has had',
            (string) $this->verdictOn(declaration: $at(21, 12), column: $column, theTraitSaysSo: true),
            '(21,12) is a real state of payment_requests.payment_amount and of no column here: twelve decimals is not enough to make it one',
        );

        $this->assertStringContainsString(
            'declares users.wallet_balance decimal(16,2); production has decimal(40,20) at the-sweep.php:95',
            (string) $this->verdictOn(declaration: $at(16, 2), column: $column, theTraitSaysSo: false),
            'a failure must name the declaration, what production has and the migration that says so, or the reader has to find all three again',
        );

        $this->assertStringContainsString(
            'decimal(8,2) by naming no precision at all',
            (string) $this->verdictOn(declaration: $at(8, 2, implicit: true), column: $column, theTraitSaysSo: false),
            "a declaration that names no precision reads as decimal(8,2) and a reader who greps the file for 8 will not find it, so the failure says where the number came from",
        );
    }

    public function test_a_trait_declares_that_it_models_an_earlier_state_in_a_comment_and_not_in_code(): void
    {
        $this->assertTrue($this->namesTheEarlierState(code: '<?php // the pre-sweep state, on purpose: this suite is about it' . "\n"));
        $this->assertTrue($this->namesTheEarlierState(code: '<?php /** Models the PRE-SWEEP column. */' . "\n"));
        $this->assertFalse(
            $this->namesTheEarlierState(code: '<?php $note = "pre-sweep";' . "\n"),
            'a string is not a trait saying anything: the marker is read from comments only, the same discipline the Saudi literal scanner uses in reverse',
        );
    }

    public function test_the_scanner_reads_every_form_these_trees_declare_a_column_in(): void
    {
        $fixture = <<<'PHP'
        <?php
        return new class {
            private const TABLE = 'shipping_rule_drafts';
            private const DIGITS = 14;

            public function up(): void
            {
                // A comment naming decimal('ignored', 99, 9) and ALTER TABLE `x` MODIFY COLUMN `y` DECIMAL(99,9) proves nothing.
                Schema::create('orders', function (Blueprint $table) {
                    $table->decimal('order_amount', 18, 12)->default(0);
                });
                Schema::table(table: 'users', callback: static function (Blueprint $table): void {
                    $table->decimal('wallet_balance')->change();
                    $table->integer('loyalty_point')->default(0);
                });
                Schema::create(self::TABLE, fn (Blueprint $table) => $table->decimal('cost', 21, 12));
                $this->createTableOnce('carts', function ($table): void {
                    $table->decimal('price', self::DIGITS, 3);
                    $table->decimal($column, 16, 2);
                    $table->decimal('tax', ...self::scale());
                });
                DB::statement("ALTER TABLE `users` MODIFY COLUMN `wallet_balance` DECIMAL(40,20) NULL DEFAULT NULL");
            }

            public function down(): void
            {
                Schema::table('users', function (Blueprint $table): void {
                    $table->decimal('wallet_balance', 18, 12)->change();
                });
            }
        };
        PHP;

        $read = array_map(
            fn (array $declaration) => sprintf(
                '%s %s.%s %s(%s,%s)%s',
                $declaration['method'] ?? '?',
                $declaration['table'] ?? '?',
                $declaration['column'] ?? '?',
                $declaration['type'],
                $declaration['precision'] ?? '?',
                $declaration['scale'] ?? '?',
                $declaration['implicit'] ? ' implicit' : '',
            ),
            (new MoneyColumnPrecisionScanner())->declarationsIn($fixture, 'fixture.php'),
        );

        $this->assertSame(
            [
                'up orders.order_amount decimal(18,12)',
                'up users.wallet_balance decimal(8,2) implicit',
                'up users.loyalty_point integer(?,?)',
                'up shipping_rule_drafts.cost decimal(21,12)',
                'up carts.price decimal(14,3)',
                'up carts.? decimal(16,2)',
                'up carts.tax decimal(?,?)',
                'up users.wallet_balance decimal(40,20)',
                'down users.wallet_balance decimal(18,12)',
            ],
            $read,
            'the scanner must read a plain Blueprint call, a named-argument static closure, an arrow function, a helper that takes the table name, a self:: constant, Laravel\'s implicit decimal(8,2), a non-decimal type, raw sweep SQL and the state down() reverts to -- and must read neither the comment nor a precision only running the code would give',
        );
    }

    /**
     * One line naming what is wrong with a declaration, or null when nothing is.
     *
     * @param array{current: array{0: int, 1: int}, states: array<string, string>} $column
     */
    private function verdictOn(array $declaration, array $column, bool $theTraitSaysSo): ?string
    {
        [$precision, $scale] = $column['current'];

        if ($declaration['precision'] >= $precision && $declaration['scale'] >= $scale) {
            return null;
        }

        $declared = $declaration['precision'] . ',' . $declaration['scale'];
        $isAStateItHasHad = isset($column['states'][$declared]);
        $narrowestScale = min(array_map(fn (string $state) => (int) explode(',', $state)[1], array_keys($column['states'])));

        if ($isAStateItHasHad && $theTraitSaysSo) {
            return null;
        }

        $why = match (true) {
            $isAStateItHasHad => sprintf('that IS the state of %s, and no comment in the file says modelling an earlier state is deliberate', $column['states'][$declared]),
            $declaration['scale'] < $narrowestScale => sprintf('narrower than every state this column has had (%s)', implode(', ', array_keys($column['states']))),
            default => sprintf('matches no state this column has had (%s)', implode(', ', array_keys($column['states']))),
        };

        return sprintf(
            '%s:%d declares %s.%s decimal(%s)%s; production has decimal(%d,%d) at %s -- %s',
            $declaration['file'],
            $declaration['line'],
            $declaration['table'],
            $declaration['column'],
            $declared,
            $declaration['implicit'] ? ' by naming no precision at all' : '',
            $precision,
            $scale,
            $column['states'][$precision . ',' . $scale],
            $why,
        );
    }

    /** Whether a trait says in a comment that it models the state production had before the 40,20 sweep. */
    private function namesTheEarlierState(string $code): bool
    {
        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) && stripos($token[1], self::EARLIER_STATE_MARKER) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the migrations declare each money column to be: every state it has had, and the one it has now.
     *
     * The state it has now is the last one a migration moves it TO, read in migration order, so the `down()` of the
     * sweep counts as a state the column has had without counting as the state it is in.
     *
     * @return array<string, array{current: array{0: int, 1: int}, states: array<string, string>}>
     */
    private function production(): array
    {
        if (self::$production !== null) {
            return self::$production;
        }

        $declarations = [];
        foreach (self::MIGRATION_TREES as $tree) {
            foreach ($this->declarationsUnder($tree) as $declaration) {
                if ($declaration['type'] === 'decimal' && $declaration['unresolved'] === []) {
                    $declarations[$declaration['table'] . '.' . $declaration['column']][] = $declaration;
                }
            }
        }

        $columns = [];
        foreach ($declarations as $key => $rows) {
            $forward = array_values(array_filter($rows, fn (array $row) => $row['method'] !== 'down'));
            if ($forward === []) {
                continue;
            }

            usort($forward, fn (array $a, array $b) => [basename($a['file']), $a['line']] <=> [basename($b['file']), $b['line']]);
            $now = end($forward);

            $states = [];
            foreach ($rows as $row) {
                $states[$row['precision'] . ',' . $row['scale']] ??= $row['file'] . ':' . $row['line'];
            }

            $columns[$key] = ['current' => [$now['precision'], $now['scale']], 'states' => $states];
        }

        return self::$production = $columns;
    }

    /**
     * The columns whose last forward migration declares them a string, with the declaration that did it.
     *
     * Read the same way `production()` reads a precision: forward declarations only, in migration order, so the
     * `down()` of a later migration never counts as the state the column is in. A column a migration moves from a
     * string to a decimal therefore leaves this map and appears in `production()` instead.
     *
     * @return array<string, array{type: string, at: string}>
     */
    private function productionStrings(): array
    {
        if (self::$productionStrings !== null) {
            return self::$productionStrings;
        }

        $forward = [];
        foreach (self::MIGRATION_TREES as $tree) {
            foreach ($this->declarationsUnder($tree) as $declaration) {
                if ($declaration['table'] === null || $declaration['column'] === null || $declaration['method'] === 'down') {
                    continue;
                }

                $forward[$declaration['table'] . '.' . $declaration['column']][] = $declaration;
            }
        }

        $strings = [];
        foreach ($forward as $key => $rows) {
            usort($rows, fn (array $a, array $b) => [basename($a['file']), $a['line']] <=> [basename($b['file']), $b['line']]);
            $now = end($rows);

            if (in_array($now['type'], self::STRING_TYPES, true)) {
                $strings[$key] = ['type' => $now['type'], 'at' => $now['file'] . ':' . $now['line']];
            }
        }

        return self::$productionStrings = $strings;
    }

    /** @return list<array<string, mixed>> */
    private function harness(): array
    {
        return self::$harness ??= array_values(array_filter(
            $this->declarationsUnder(self::HARNESS_TREE),
            fn (array $declaration) => $declaration['form'] === 'blueprint',
        ));
    }

    /** @return list<array<string, mixed>> */
    private function declarationsUnder(string $tree): array
    {
        $root = $this->root();
        $directory = $root . '/' . $tree;
        $this->assertDirectoryExists($directory, $tree . ' is not there any more, so this guard is reading nothing');

        $scanner = new MoneyColumnPrecisionScanner();
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        $declarations = [];
        foreach ($files as $file) {
            $relative = str_replace($root . '/', '', str_replace('\\', '/', $file));
            foreach ($scanner->declarationsIn((string) file_get_contents($file), $relative) as $declaration) {
                $declarations[] = $declaration;
            }
        }

        return $declarations;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
