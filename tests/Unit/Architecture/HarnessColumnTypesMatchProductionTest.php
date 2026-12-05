<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\MoneyColumnPrecisionScanner;

/**
 * Every column the shared test harness builds has production's own type, or is named here with the reason it has not.
 *
 * ## Why this exists beside the money guard rather than inside it
 *
 * `HarnessMoneyColumnsMatchProductionTest` asks one question of one kind of column: is a decimal at least as wide as
 * the decimal production has? It was written because `payment_requests.payment_amount` was declared `decimal(24,2)`
 * where the migration gives `DECIMAL(40,20)`, so every three-decimal-currency test measured a column four fils
 * narrower than production and the harness's own truncation was recorded as a platform defect.
 *
 * The same mistake has since been made twice in types that guard could not see:
 *
 * - `shops.setup_guide_app` was built `longText` by one test file where `2025_05_19_125200` creates a `json`;
 * - `products.meta_title` and `meta_description` were built `text` by another where `2021_08_07_190655` creates
 *   `string`s -- and that file also declared them on the shared table itself, so two tests disagreed about one column.
 *
 * Both were found by hand, late, by someone widening a fixture for an unrelated reason. Neither is a money column.
 * The guard that would have caught them at the commit that made them is this one.
 *
 * ## The rule
 *
 * For every column BOTH trees declare, in a form the scanner can resolve:
 *
 * 1. a fixture must not be NARROWER than production -- the `payment_amount` mistake in another type, where the test
 *    understates the platform and a truncation is read as a defect;
 * 2. a fixture must not be of a different KIND -- an integer where production has a varchar, a text where production
 *    has a `json`, which is where a `===`, a strict `in_array` or MySQL's own JSON validation parts company with it;
 * 3. a fixture WIDER than production is a finding too, because the test then accepts what production refuses -- a
 *    129th approval on a `tinyInteger` counter, a product with more categories than `string(255)` holds.
 *
 * What is NOT a finding is a decimal's precision, which the money guard owns and judges by its own rule.
 *
 * ## What it proves, and what it cannot
 *
 * It compares TEXT: what `tests/Support` declares against what `database/migrations` and the modules' migrations
 * declare. On SQLite almost none of it is observable -- SQLite stores what it is given whatever the column says -- so
 * these declarations bite on MySQL and MariaDB, which is where CI runs half the suite.
 *
 * It reads the shared fixtures in `tests/Support`, not the tables a single test file builds inline. Those exist and
 * carry the same risk; `products.meta_title` above was one of them.
 *
 * Date, time and enum columns are still unread, because the scanner does not recognise those Blueprint methods. That
 * is a real gap and a stated one: a fixture declaring `dateTime` where production declares `timestamp` is invisible
 * to this guard, and closing it is its own increment.
 *
 * ## The inventory, and why it is a work list rather than an apology
 *
 * 65 columns diverge today, across 193 declarations. They are named below, grouped by the exact shape of the
 * divergence, each group carrying the reason it is what it is and what it risks. The inventory is closed in BOTH
 * directions: a divergence that is not named fails, and a named divergence that no longer exists fails as well. So an
 * entry cannot be left behind once its column is fixed, and the list can only shrink.
 */
class HarnessColumnTypesMatchProductionTest extends TestCase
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

    /**
     * What each Blueprint type is, and how much it holds, as MySQL implements it.
     *
     * `json` is its own kind rather than a long text, because MySQL validates what is written to a `json` column and
     * refuses what does not parse, and because the `->` path operators only work on one. A fixture that builds a
     * `json` column as a text takes values production rejects.
     *
     * The width of a string is its DECLARED length, which this map cannot see, so every `string` and `char` counts as
     * Laravel's default 255. A `string('x', 191)` against a production `string('x', 255)` therefore reads as equal.
     * That is a deliberate floor: catching the length would need the scanner to carry it, which is a change to the
     * money guard's own reading and belongs in its own increment.
     */
    private const KIND = [
        'boolean' => 'whole', 'tinyInteger' => 'whole', 'unsignedTinyInteger' => 'whole',
        'smallInteger' => 'whole', 'unsignedSmallInteger' => 'whole',
        'mediumInteger' => 'whole', 'unsignedMediumInteger' => 'whole',
        'integer' => 'whole', 'unsignedInteger' => 'whole',
        'bigInteger' => 'whole', 'unsignedBigInteger' => 'whole',
        'char' => 'text', 'string' => 'text', 'tinyText' => 'text', 'text' => 'text',
        'mediumText' => 'text', 'longText' => 'text',
        'json' => 'json', 'jsonb' => 'json',
        'decimal' => 'fraction', 'float' => 'fraction', 'double' => 'fraction',
    ];

    /** How many bytes a whole number holds, and how many characters a text column does. */
    private const WIDTH = [
        'boolean' => 1, 'tinyInteger' => 1, 'unsignedTinyInteger' => 1,
        'smallInteger' => 2, 'unsignedSmallInteger' => 2,
        'mediumInteger' => 3, 'unsignedMediumInteger' => 3,
        'integer' => 4, 'unsignedInteger' => 4,
        'bigInteger' => 8, 'unsignedBigInteger' => 8,
        'char' => 255, 'string' => 255, 'tinyText' => 255, 'text' => 65535,
        'mediumText' => 16777215, 'longText' => 4294967295,
        'json' => 4294967295, 'jsonb' => 4294967295,
    ];

    /**
     * The floors the scan must clear before any claim it makes means anything.
     *
     * Floors and not exact counts: a new column in a migration or a fixture is ordinary work. What must fail is a scan
     * that has quietly STOPPED reading -- a renamed directory, a Blueprint form the scanner no longer recognises --
     * which is what going under these numbers means.
     */
    private const PRODUCTION_COLUMNS_AT_LEAST = 1850;
    private const HARNESS_DECLARATIONS_AT_LEAST = 3880;
    private const COMPARISONS_AT_LEAST = 2150;

    /**
     * How many divergences there are, which must only ever fall.
     *
     * The three floors above say the scan has not stopped reading. This one says the opposite thing about the
     * inventory: 193 declarations over 65 columns disagree with production today, and adding a 194th is a thing to
     * notice even when it is correctly named below. It is a CEILING, so closing a column passes and must then be
     * lowered in the same commit, which `test_every_named_divergence_is_still_one` already forces.
     */
    private const DIVERGENCES_AT_MOST = 193;

    /**
     * Every divergence that exists today, grouped by its exact shape, with the reason it is what it is.
     *
     * @var array<string, array{why: string, production: string, harness: string, columns: list<string>}>
     */
    private const NAMED_DIVERGENCES = [
        'string declared boolean' => [
            'why' => '`2022_10_29_182930` gives `orders.is_pause` a `string(20)` whose default is the integer `0`, and '
                . '`App\\Models\\Order` casts it to boolean. Seven fixtures declare the CAST rather than the column. The cast '
                . 'makes both read back `bool`, so nothing observable differs today -- but a value written by hand as '
                . '`\'paused\'` becomes `1` here and stays `\'paused\'` there. ',
            'production' => 'string',
            'harness' => 'boolean',
            'columns' => [
                'orders.is_pause',
            ],
        ],
        'integer declared decimal' => [
            'why' => '`2025_06_26_233404` gives `sellers.stock_limit` an `integer`. One fixture declares a decimal, so a test '
                . 'can hold two and a half items of stock. ',
            'production' => 'integer',
            'harness' => 'decimal',
            'columns' => [
                'sellers.stock_limit',
            ],
        ],
        'boolean declared integer' => [
            'why' => 'a flag production stores in one byte, declared four bytes wide. Inert in both directions that matter: '
                . 'these are written 0 and 1 everywhere, and every value a `boolean` column holds an `integer` holds too. ',
            'production' => 'boolean',
            'harness' => 'integer',
            'columns' => [
                'admins.status',
                'products.multiply_qty',
                'products.request_status',
                'stock_clearance_products.is_active',
                'stock_clearance_setups.is_active',
            ],
        ],
        'tinyInteger declared integer' => [
            'why' => 'a counter production caps at 127, declared four bytes wide. This is the direction that lets a test pass '
                . 'where production would refuse -- a 128th approval, a 200th login attempt -- so it is a finding and not '
                . 'merely untidy. ',
            'production' => 'tinyInteger',
            'harness' => 'integer',
            'columns' => [
                'orders.edited_status',
                'refund_requests.approved_count',
                'refund_requests.denied_count',
                'users.login_hit_count',
            ],
        ],
        'json declared longText' => [
            'why' => 'MySQL VALIDATES what goes into a `json` column and refuses what does not parse; a text column takes '
                . 'anything. A fixture built as text lets a test write `\'not json\'` into a column production rejects, and '
                . '`->where(\'payment_info->method\', ...)` is a `json` operation these fixtures cannot answer. ',
            'production' => 'json',
            'harness' => 'longText',
            'columns' => [
                'audit_logs.after',
                'audit_logs.before',
                'audit_logs.context',
                'offline_payments.payment_info',
                'order_details_rewards.reward_details',
            ],
        ],
        'text declared longText' => [
            'why' => 'production caps these at 64 KB and the fixture takes 4 GB. An address snapshot or a colour list over 64 KB '
                . 'passes here and is truncated there. ',
            'production' => 'text',
            'harness' => 'longText',
            'columns' => [
                'offline_payment_methods.method_informations',
                'orders.billing_address_data',
                'orders.shipping_address_data',
                'products.colors',
            ],
        ],
        'boolean declared string' => [
            'why' => '`2022_02_11_225355` gives `orders.checked` a `boolean`. One fixture declares a string, so `\'yes\'` is '
                . 'storable where production stores `1`. ',
            'production' => 'boolean',
            'harness' => 'string',
            'columns' => [
                'orders.checked',
            ],
        ],
        'unsignedBigInteger declared string' => [
            'why' => 'a foreign key production stores as an eight-byte integer, declared a varchar. A join still works on MySQL '
                . 'through coercion, which is why it has gone unnoticed, and the coercion is exactly what a strict comparison '
                . 'does not do. ',
            'production' => 'unsignedBigInteger',
            'harness' => 'string',
            'columns' => [
                'refund_statuses.change_by_id',
                'refund_transactions.refund_id',
            ],
        ],
        'json declared text' => [
            'why' => 'the same JSON validation gap as the `longText` group above, written at a smaller size. ',
            'production' => 'json',
            'harness' => 'text',
            'columns' => [
                'email_templates.hide_field',
                'email_templates.pages',
                'email_templates.social_media',
                'offline_payments.payment_info',
                'reviews.attachment',
                'withdraw_requests.withdrawal_method_fields',
            ],
        ],
        'string declared text' => [
            'why' => 'production caps these at 255 and the fixture takes 64 KB. `products.category_ids` is the one that matters '
                . 'most: `2025_08_06_230845` narrowed it to `string(255)` ON PURPOSE, so a fixture that ignores that lets a '
                . 'test build a product with more categories than production can store. ',
            'production' => 'string',
            'harness' => 'text',
            'columns' => [
                'carts.shop_info',
                'delivery_men.identity_image',
                'order_details.digital_file_after_sell',
                'order_expected_delivery_histories.cause',
                'order_status_histories.cause',
                'orders.cause',
                'product_seos.description',
                'products.category_ids',
                'products.meta_description',
                'seo_meta_info.description',
            ],
        ],
        'tinyText declared text' => [
            'why' => 'the same shape at a smaller size: 255 against 64 KB, on the two tax-setup id lists. ',
            'production' => 'tinyText',
            'harness' => 'text',
            'columns' => [
                'system_tax_setups.tax_ids',
                'tax_additional_setups.tax_ids',
            ],
        ],
        'integer declared unsignedBigInteger' => [
            'why' => 'foreign keys production declares a four-byte `integer` and the fixtures an eight-byte '
                . '`unsignedBigInteger`. Inert: an id a test creates never approaches 2^31, and the extra range cannot make a '
                . 'test pass that production would fail. ',
            'production' => 'integer',
            'harness' => 'unsignedBigInteger',
            'columns' => [
                'digital_product_authors.author_id',
                'digital_product_authors.product_id',
                'digital_product_publishing_houses.product_id',
                'digital_product_publishing_houses.publishing_house_id',
                'digital_product_variations.product_id',
                'offline_payments.order_id',
                'order_taxes.order_id',
                'product_seos.product_id',
                'restock_product_customers.customer_id',
                'restock_product_customers.restock_product_id',
                'restock_products.product_id',
                'review_replies.added_by_id',
                'review_replies.review_id',
                'stock_clearance_products.product_id',
                'stock_clearance_products.setup_id',
                'stock_clearance_products.shop_id',
                'stock_clearance_products.user_id',
                'stock_clearance_setups.shop_id',
                'stock_clearance_setups.user_id',
                'users.referred_by',
            ],
        ],
        'string declared unsignedBigInteger' => [
            'why' => 'THE KIND FLIP WITH CONSEQUENCES. `2023_04_30_165642` declares the three product category columns `string`, '
                . 'and `2024_05_30_101603` declares `storages.data_id` a `string(100)`. Seventeen fixtures build `data_id` as '
                . 'an integer. A read comes back `5` here and `\'5\'` there -- so a `===`, a strict `in_array`, and the leaf '
                . 'type of a recorded API answer all differ between the test world and production. ',
            'production' => 'string',
            'harness' => 'unsignedBigInteger',
            'columns' => [
                'products.category_id',
                'products.sub_category_id',
                'products.sub_sub_category_id',
                'storages.data_id',
            ],
        ],
        'unsignedInteger declared unsignedBigInteger' => [
            'why' => 'four bytes against eight, on one category id. Inert for the same reason as the integer foreign-key group. ',
            'production' => 'unsignedInteger',
            'harness' => 'unsignedBigInteger',
            'columns' => [
                'category_shipping_costs.category_id',
            ],
        ],
    ];

    /** @var list<array{key: string, harness: string, production: string, at: string, declared: string}>|null */
    private static ?array $divergences = null;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $production = null;

    /** @var list<array<string, mixed>>|null */
    private static ?array $harness = null;

    public function test_the_scan_reads_both_trees_before_it_claims_anything_about_them(): void
    {
        $this->assertGreaterThanOrEqual(self::PRODUCTION_COLUMNS_AT_LEAST, count($this->production()),
            'the migration scan has stopped reading: it resolves fewer columns than it did when this guard was written');
        $this->assertGreaterThanOrEqual(self::HARNESS_DECLARATIONS_AT_LEAST, count($this->harness()),
            'the fixture scan has stopped reading ' . self::HARNESS_TREE);

        $compared = 0;
        foreach ($this->harness() as $declaration) {
            if ($declaration['unresolved'] === [] && isset($this->production()[$declaration['table'] . '.' . $declaration['column']])) {
                $compared++;
            }
        }
        $this->assertGreaterThanOrEqual(self::COMPARISONS_AT_LEAST, $compared,
            'fewer fixture columns can be matched to a migration than before: the two scans have stopped meeting');
    
        $this->assertLessThanOrEqual(self::DIVERGENCES_AT_MOST, count($this->divergences()),
            'the fixtures disagree with production about more columns than when this guard was written. A new one is '
            . 'named in the failure of one of the three cases below; lower DIVERGENCES_AT_MOST only when one is closed');
    }

    public function test_no_fixture_declares_a_column_of_a_kind_production_does_not_give_it(): void
    {
        $this->assertDivergencesOfThisSortAreAllNamed(
            fn (array $row): bool => self::KIND[$row['harness']] !== self::KIND[$row['production']],
            'builds a column of a different kind than the one production has',
        );
    }

    public function test_no_fixture_declares_a_column_narrower_than_the_one_production_gives_it(): void
    {
        $this->assertDivergencesOfThisSortAreAllNamed(
            fn (array $row): bool => self::KIND[$row['harness']] === self::KIND[$row['production']]
                && self::WIDTH[$row['harness']] < self::WIDTH[$row['production']],
            'builds a column narrower than production, so a value production keeps is truncated in the test',
        );
    }

    public function test_no_fixture_declares_a_column_wider_than_the_one_production_gives_it(): void
    {
        $this->assertDivergencesOfThisSortAreAllNamed(
            fn (array $row): bool => self::KIND[$row['harness']] === self::KIND[$row['production']]
                && self::WIDTH[$row['harness']] > self::WIDTH[$row['production']],
            'builds a column wider than production, so the test accepts a value production refuses',
        );
    }

    /**
     * An entry that is no longer a divergence must go, which is what keeps the list above a work list.
     *
     * Without this, fixing a column would leave its name behind, the inventory would only ever grow, and in a year it
     * would be a list of columns nobody can tell apart from the ones still wrong.
     */
    public function test_every_named_divergence_is_still_one(): void
    {
        $live = [];
        foreach ($this->divergences() as $row) {
            $live[$row['production'] . ' declared ' . $row['harness']][$row['key']] = true;
        }

        $stale = [];
        foreach (self::NAMED_DIVERGENCES as $shape => $entry) {
            foreach ($entry['columns'] as $column) {
                if (!isset($live[$shape][$column])) {
                    $stale[] = $column . ' under "' . $shape . '"';
                }
            }
        }

        $this->assertSame([], $stale,
            "these are named as divergences and are not ones any more. Take them out of NAMED_DIVERGENCES:\n  - "
            . implode("\n  - ", $stale));
    }

    public function test_every_named_divergence_says_why_it_is_there(): void
    {
        foreach (self::NAMED_DIVERGENCES as $shape => $entry) {
            $this->assertNotSame('', trim($entry['why']), $shape . ' is named with no reason');
            $this->assertGreaterThan(80, strlen($entry['why']),
                $shape . "'s reason is a label rather than a reason: say what the difference is and what it risks");
            $this->assertNotSame([], $entry['columns'], $shape . ' names no column');
            $this->assertSame(array_values(array_unique($entry['columns'])), $entry['columns'],
                $shape . ' repeats a column');
            $sorted = $entry['columns'];
            sort($sorted);
            $this->assertSame($sorted, $entry['columns'], $shape . ' is not in column order, which makes it hard to diff');
        }
    }

    /**
     * The comparison itself, driven over a pair of trees written for the purpose.
     *
     * Without this the whole guard could be passing because it reads nothing: an empty divergence list satisfies every
     * case above. Here a fixture and a migration are written to disagree in each of the three ways, and the guard's
     * own verdict function must say so.
     */
    #[DataProvider('disagreementsTheRuleMustSee')]
    public function test_the_rule_sees_each_sort_of_disagreement(string $harness, string $production, string $expected): void
    {
        $this->assertSame($expected, $this->sortOfDisagreement(harness: $harness, production: $production));
    }

    /** @return array<string, array{string, string, string}> */
    public static function disagreementsTheRuleMustSee(): array
    {
        return [
            'a text where production has a json' => ['text', 'json', 'kind'],
            'an integer where production has a varchar' => ['unsignedBigInteger', 'string', 'kind'],
            'a varchar where production has a text' => ['string', 'text', 'narrower'],
            'a tinyInteger where production has an integer' => ['unsignedTinyInteger', 'integer', 'narrower'],
            'a text where production has a varchar' => ['text', 'string', 'wider'],
            'an integer where production has a tinyInteger' => ['integer', 'tinyInteger', 'wider'],
            'the same type' => ['string', 'string', 'none'],
            'a boolean where production has a tinyInteger' => ['boolean', 'tinyInteger', 'none'],
            'a decimal where production has a float' => ['decimal', 'float', 'none'],
        ];
    }

    private function sortOfDisagreement(string $harness, string $production): string
    {
        if (self::KIND[$harness] !== self::KIND[$production]) {
            return 'kind';
        }
        if (self::KIND[$harness] === 'fraction' || self::WIDTH[$harness] === self::WIDTH[$production]) {
            return 'none';
        }

        return self::WIDTH[$harness] < self::WIDTH[$production] ? 'narrower' : 'wider';
    }

    /** @param callable(array<string, string>): bool $isOfThisSort */
    private function assertDivergencesOfThisSortAreAllNamed(callable $isOfThisSort, string $what): void
    {
        $unnamed = [];
        foreach ($this->divergences() as $row) {
            if (!$isOfThisSort($row)) {
                continue;
            }

            $shape = $row['production'] . ' declared ' . $row['harness'];
            if (in_array($row['key'], self::NAMED_DIVERGENCES[$shape]['columns'] ?? [], true)) {
                continue;
            }

            $unnamed[] = sprintf('%s %s: production gives it %s, %s declares %s -- `%s`',
                $row['at'], $row['key'], $row['production'], basename($row['at']), $row['harness'], $row['declared']);
        }

        $this->assertSame([], $unnamed,
            "a fixture {$what}. Give the column production's own type, or, if it cannot have it yet, add it to "
            . "NAMED_DIVERGENCES under \"<production> declared <harness>\" with the reason:\n  - " . implode("\n  - ", $unnamed));
    }

    /**
     * Every column both trees declare, where they disagree about its type.
     *
     * A decimal against a decimal is skipped whatever its precision: that is the money guard's subject and it judges
     * it by a rule of its own, which this one would contradict.
     *
     * @return list<array{key: string, harness: string, production: string, at: string, declared: string}>
     */
    private function divergences(): array
    {
        if (self::$divergences !== null) {
            return self::$divergences;
        }

        $divergences = [];
        foreach ($this->harness() as $declaration) {
            if ($declaration['unresolved'] !== []) {
                continue;
            }

            $key = $declaration['table'] . '.' . $declaration['column'];
            $production = $this->production()[$key] ?? null;
            if ($production === null || !isset(self::KIND[$declaration['type']], self::KIND[$production['type']])) {
                continue;
            }
            if (self::KIND[$declaration['type']] === 'fraction' && self::KIND[$production['type']] === 'fraction') {
                continue;
            }
            if ($this->sortOfDisagreement(harness: $declaration['type'], production: $production['type']) === 'none') {
                continue;
            }

            $divergences[] = [
                'key' => $key,
                'harness' => $declaration['type'],
                'production' => $production['type'],
                'at' => $declaration['file'] . ':' . $declaration['line'],
                'declared' => $production['file'] . ':' . $production['line'],
            ];
        }

        return self::$divergences = $divergences;
    }

    /**
     * What each column IS in production: its last forward declaration, in migration order.
     *
     * Forward only, so the `down()` of a later migration never counts as the state the column is in -- which is the
     * whole reason `reviews.attachment` read as a `string` until `json` was added to the scanner.
     *
     * @return array<string, array<string, mixed>>
     */
    private function production(): array
    {
        if (self::$production !== null) {
            return self::$production;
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

        $columns = [];
        foreach ($forward as $key => $rows) {
            usort($rows, fn (array $a, array $b) => [basename($a['file']), $a['line']] <=> [basename($b['file']), $b['line']]);
            $columns[$key] = end($rows);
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
        $root = dirname(__DIR__, 3);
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
}
