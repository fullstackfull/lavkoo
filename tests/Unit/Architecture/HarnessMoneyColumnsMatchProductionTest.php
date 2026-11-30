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
    private const HARNESS_DECIMALS_AT_LEAST = 506;
    private const COMPARISONS_AT_LEAST = 419;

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
            'why' => 'one closure creates eighteen tables of the digital catalogue, so a column it adds belongs to all of them; `payout_amount` and `exchange_rate` are declared by no migration at all',
        ],
    ];

    /** @var ?array<string, array{current: array{0: int, 1: int}, states: array<string, string>}> */
    private static ?array $production = null;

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
