<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\MoneyColumnPrecisionScanner;

/**
 * Where production declares a column, `HarnessColumnTypesMatchProductionTest` judges every fixture against it. Where production
 * declares NOTHING, that guard is silent and the fixtures are free to disagree with each other -- and two fixtures of one table
 * that disagree are two different worlds. This guard is that blind spot, and nothing else covers it.
 *
 * ## What made it worth writing
 *
 * `vendor_ledger_entries` has no migration anywhere in this repository: the live table came from an installation dump that is not
 * in the tree, which the docblock of `2026_11_27_100300_add_legal_entity_to_vendor_ledger_entries_table` says in as many words. So
 * four shared fixtures declare its `description` and two of them said `string` while two said `text`, and no test could see it. On
 * 2026-12-05 that column cost a round 52 errors of one file in one run -- `Duplicate column name 'description'` -- because a
 * fixture and a test file were each adding it to the same table, and the disagreement about its type was what hid that they were
 * both declaring it at all.
 *
 * The sibling guard's own docblock names the same shape of mistake from an earlier round (`products.meta_title` built `text` by one
 * file and `string` on the shared table by another) and says it was found by hand, late, by someone widening a fixture for an
 * unrelated reason.
 *
 * ## The rule
 *
 * For every `(table, column)` that the shared fixtures under `tests/Support` declare and that NO migration of this repository
 * declares: every fixture must give it the same Blueprint type, or the pair is named below with the reason and the risk.
 *
 * A pair production DOES declare is out of scope on purpose. Two fixtures that disagree there cannot both match production, so at
 * least one of them is already a named divergence of the sibling guard, and one list that owned both questions would answer each
 * of them less clearly.
 *
 * ## What it proves, and what it cannot
 *
 * It compares TEXT, like its sibling: what `tests/Support` declares, read by the same scanner. It reads the SHARED fixtures only,
 * not the tables a single test file builds inline -- which is the other half of the 2026-12-05 crash and is its own increment, and
 * is also the half CI's own per-directory jobs catch, because a test file and the fixture it uses are always in one process there.
 *
 * `string` carries no length here (the scanner does not read it), so `string('x', 100)` and `string('x')` agree. Date, time and
 * enum columns are unread, for the same reason they are unread in the sibling.
 *
 * Agreement is not correctness. Twenty fixtures that all declare `currencies.status` a `boolean` agree, and production may hold
 * something else entirely; only the dump can say, and the dump is not here. What this guard buys is that the fixtures cannot
 * disagree SILENTLY, which is the state that cost the round above.
 *
 * ## The inventory
 *
 * Counted on 2026-12-05: the shared fixtures declare **1,047** table-and-column pairs, **514** of which no migration of this
 * repository declares, and **24** of those 514 are declared differently by two fixtures. (The commit that added this guard said
 * 348 silent pairs in its message. That number was never measured -- the floor below was, and the true count is 514. It is written
 * here so the tree carries the figure a reader can recompute rather than one typed from memory.)
 *
 * The 24 are named below in five groups by the exact shape of the disagreement. The inventory is closed in BOTH
 * directions: a disagreement that is not named fails, and a named pair that no longer disagrees fails as well, so an entry cannot
 * be left behind once its column is settled and the list can only shrink.
 */
class HarnessFixturesAgreeWhereProductionIsSilentTest extends TestCase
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
     * Floors, so that a scan which has quietly STOPPED reading fails instead of reporting peace.
     *
     * A new column in a fixture is ordinary work; going under these numbers means a renamed directory or a Blueprint form the
     * scanner no longer recognises.
     */
    private const HARNESS_PAIRS_AT_LEAST = 1000;

    private const PAIRS_PRODUCTION_IS_SILENT_ABOUT_AT_LEAST = 480;

    /**
     * How many of those pairs the fixtures disagree about, which must only ever fall.
     *
     * A ceiling and not an equality: settling a column passes and must then be lowered in the same commit, which
     * `test_every_named_disagreement_is_still_one` already forces.
     */
    private const DISAGREEMENTS_AT_MOST = 24;

    /**
     * Every disagreement that exists today, grouped by its shape, with the reason it is what it is and what it risks.
     *
     * `types` is the complete set of types the fixtures give that column, sorted. It is part of the assertion: a THIRD type
     * appearing in a column already named here is a new disagreement and fails, rather than hiding inside an entry that already
     * excuses the column's name.
     *
     * @var array<string, array{why: string, pairs: array<string, list<string>>}>
     */
    private const NAMED_DISAGREEMENTS = [
        'a flag declared at several whole-number widths' => [
            'why' => 'every one of these is a status or a yes/no written as 0, 1 and sometimes 2, and MySQL stores all of them '
                . 'identically in any of these types -- a `boolean` IS a `TINYINT(1)` whose `(1)` is a display width, and it holds 2 '
                . 'happily, which the sibling guard learned the hard way about `products.request_status`. So nothing truncates and '
                . 'nothing differs on the wire. What a reader cannot do is tell from the fixtures which type the platform has, and '
                . 'the one that would matter is signedness: a fixture that declares `unsignedTinyInteger` refuses the -1 that a '
                . 'signed column takes, so a test written to prove a refusal would prove it of a column production may not have. ',
            'pairs' => [
                'admin_roles.status' => ['boolean', 'integer'],
                'coupons.status' => ['boolean', 'integer'],
                'currencies.status' => ['boolean', 'tinyInteger', 'unsignedTinyInteger'],
                'products.featured' => ['boolean', 'integer'],
                'products.featured_status' => ['boolean', 'integer'],
                'products.refundable' => ['boolean', 'integer'],
                'products.status' => ['boolean', 'integer', 'tinyInteger', 'unsignedTinyInteger'],
                'reviews.status' => ['boolean', 'tinyInteger'],
                'social_medias.status' => ['integer', 'tinyInteger'],
            ],
        ],
        'a text column declared at two widths' => [
            'why' => 'the narrowest declaration is the one that bites: a `string` holds 255 characters, a `text` 64 KB and a '
                . '`longText` 4 GB, so a value a test stores happily in one world is TRUNCATED in another -- and a truncated '
                . 'value in `business_settings.value` or in `payment_requests.payer_information` is a setting or a payer that '
                . 'reads back as something else rather than as an error. `payment_requests.external_redirect_link` is the sharpest '
                . 'of them: two fixtures cap a URL at 255 characters and two take 64 KB, and a gateway redirect URL with its query '
                . 'string is routinely longer than 255. ',
            'pairs' => [
                'business_settings.value' => ['longText', 'text'],
                'order_details.variation' => ['longText', 'string', 'text'],
                'payment_requests.additional_data' => ['longText', 'text'],
                'payment_requests.external_redirect_link' => ['string', 'text'],
                'payment_requests.payer_information' => ['longText', 'text'],
                'payment_requests.receiver_information' => ['longText', 'text'],
                'products.choice_options' => ['longText', 'text'],
                'products.variation' => ['longText', 'text'],
                'vendor_ledger_entries.description' => ['string', 'text'],
                'vendor_settlements.note' => ['string', 'text'],
            ],
        ],
        'a json column declared a text in another world' => [
            'why' => 'the dangerous kind. MySQL VALIDATES what is written to a `json` column and refuses what does not parse, and '
                . 'the `->` and `->>` path operators only work on one; a `text` takes anything and answers no path. So two worlds '
                . 'disagree about whether a malformed value can be stored at all, and a test that proves a refusal in one proves '
                . 'nothing in the other. Both of these carry a permission list, which is the worst place for a silent difference '
                . 'about what is storable. ',
            'pairs' => [
                'seller_api_keys.scopes' => ['json', 'text'],
                'seller_roles.permissions' => ['json', 'text'],
            ],
        ],
        'an id declared both a number and a varchar' => [
            'why' => 'these two decide what a non-numeric id does, and they answer differently. Against the integer declaration a '
                . 'strict server REFUSES a non-numeric value (error 1366) and the request 500s; against the varchar it is stored '
                . 'and read back as itself. The platform has both behaviours live -- the guest id written into '
                . '`carts.customer_id` is the owner decision this project calls item 13 -- so which type a fixture picks decides '
                . 'which of two real behaviours its test is about. `orders.shipping_address` carries a second consequence '
                . 'measured on 2026-12-05: `Order::$casts` casts it to `string` and declares no cast for `billing_address`, so the '
                . 'seller API answers one id as "7" and the other as 7, and the seller app\'s own fields mirror that split. ',
            'pairs' => [
                'orders.shipping_address' => ['string', 'unsignedBigInteger'],
                'shipping_addresses.customer_id' => ['string', 'unsignedBigInteger'],
            ],
        ],
        'a counter declared signed in one world and unsigned in another' => [
            'why' => 'four bytes either way, so nothing truncates below two billion. The difference is the floor: the unsigned '
                . 'declaration refuses a negative, and a settlement whose entry count is corrected downwards past zero would be '
                . 'refused in one world and stored in the other. ',
            'pairs' => [
                'vendor_settlements.entry_count' => ['integer', 'unsignedInteger'],
            ],
        ],
    ];

    /** @var array<string, array<string, list<string>>>|null */
    private static ?array $harness = null;

    /** @var array<string, true>|null */
    private static ?array $production = null;

    public function test_the_scan_reads_the_fixtures_before_it_claims_anything_about_them(): void
    {
        $this->assertGreaterThanOrEqual(
            self::HARNESS_PAIRS_AT_LEAST,
            count($this->harness()),
            'the fixture scan reads fewer table-and-column pairs than it did; it has stopped reading rather than found peace',
        );
        $this->assertGreaterThanOrEqual(
            self::PAIRS_PRODUCTION_IS_SILENT_ABOUT_AT_LEAST,
            count($this->pairsProductionIsSilentAbout()),
            'far fewer pairs are unknown to the migrations than before: either the migration scan is reading too much or the '
                . 'fixture scan too little, and in both cases this guard is now judging the wrong set',
        );
    }

    public function test_no_two_fixtures_declare_one_column_differently_where_production_is_silent(): void
    {
        $named = [];
        foreach (self::NAMED_DISAGREEMENTS as $group) {
            foreach ($group['pairs'] as $pair => $types) {
                $named[$pair] = $types;
            }
        }

        $unnamed = [];
        foreach ($this->disagreements() as $pair => $types) {
            if (($named[$pair] ?? null) !== $types) {
                $unnamed[] = $pair . ': ' . implode(', ', $types) . ' (' . $this->whereEachTypeIsDeclared($pair) . ')';
            }
        }

        sort($unnamed);
        $this->assertSame(
            [],
            $unnamed,
            "a column no migration declares is built differently by two shared fixtures, and this guard does not know about it.\n"
                . "Read the code that WRITES the column, make every fixture declare the one type, and if the two worlds are both\n"
                . "wanted, name the pair in NAMED_DISAGREEMENTS with the reason and raise the ceiling in the same commit:\n  "
                . implode("\n  ", $unnamed),
        );
    }

    public function test_every_named_disagreement_is_still_one(): void
    {
        $measured = $this->disagreements();
        $settled = [];

        foreach (self::NAMED_DISAGREEMENTS as $name => $group) {
            foreach ($group['pairs'] as $pair => $types) {
                if (($measured[$pair] ?? null) !== $types) {
                    $settled[] = $pair . ' under "' . $name . '" is now ' . ($measured[$pair] === null
                        ? 'agreed by every fixture'
                        : implode(', ', $measured[$pair]));
                }
            }
        }

        $this->assertSame(
            [],
            $settled,
            "the inventory names a disagreement that is not there any more. Delete the entry and lower DISAGREEMENTS_AT_MOST in "
                . "the same commit:\n  " . implode("\n  ", $settled),
        );
    }

    public function test_the_inventory_is_at_or_under_its_ceiling(): void
    {
        $this->assertLessThanOrEqual(
            self::DISAGREEMENTS_AT_MOST,
            count($this->disagreements()),
            'more columns disagree than the ceiling allows; settle one or raise the ceiling deliberately',
        );
    }

    public function test_every_group_says_why_it_is_there_and_names_at_least_one_pair(): void
    {
        foreach (self::NAMED_DISAGREEMENTS as $name => $group) {
            $this->assertGreaterThan(
                160,
                strlen($group['why']),
                $name . ' is named without a reason a reader can act on',
            );
            $this->assertNotSame([], $group['pairs'], $name . ' names no column');

            foreach ($group['pairs'] as $pair => $types) {
                $this->assertGreaterThanOrEqual(2, count($types), $pair . ' is listed with fewer than two types');
                $sorted = $types;
                sort($sorted);
                $this->assertSame($sorted, $types, $pair . ' lists its types unsorted, so the comparison cannot match');
            }
        }
    }

    /** @return array<string, list<string>> every pair production is silent about whose fixtures disagree, with the sorted types */
    private function disagreements(): array
    {
        $found = [];

        foreach ($this->pairsProductionIsSilentAbout() as $pair => $byType) {
            if (count($byType) < 2) {
                continue;
            }

            $types = array_keys($byType);
            sort($types);
            $found[$pair] = $types;
        }

        ksort($found);

        return $found;
    }

    /** @return array<string, array<string, list<string>>> */
    private function pairsProductionIsSilentAbout(): array
    {
        return array_diff_key($this->harness(), $this->production());
    }

    /** @return array<string, array<string, list<string>>> pair => type => where it is declared */
    private function harness(): array
    {
        if (self::$harness !== null) {
            return self::$harness;
        }

        $pairs = [];
        foreach ($this->declarationsUnder(self::HARNESS_TREE) as $declaration) {
            $pairs[$declaration['table'] . '.' . $declaration['column']][$declaration['type']][]
                = $declaration['file'] . ':' . $declaration['line'];
        }

        return self::$harness = $pairs;
    }

    /** @return array<string, true> */
    private function production(): array
    {
        if (self::$production !== null) {
            return self::$production;
        }

        $pairs = [];
        foreach (self::MIGRATION_TREES as $tree) {
            if (!is_dir(dirname(__DIR__, 3) . '/' . $tree)) {
                continue;
            }

            foreach ($this->declarationsUnder($tree) as $declaration) {
                $pairs[$declaration['table'] . '.' . $declaration['column']] = true;
            }
        }

        return self::$production = $pairs;
    }

    private function whereEachTypeIsDeclared(string $pair): string
    {
        $parts = [];
        foreach ($this->harness()[$pair] ?? [] as $type => $where) {
            $parts[] = $type . ' at ' . $where[0] . (count($where) > 1 ? ' and ' . (count($where) - 1) . ' more' : '');
        }

        return implode('; ', $parts);
    }

    /** @return list<array{table: string, column: string, type: string, file: string, line: int}> */
    private function declarationsUnder(string $tree): array
    {
        $root = dirname(__DIR__, 3);
        $directory = $root . '/' . $tree;
        $this->assertDirectoryExists($directory, $tree . ' is not there any more, so this guard is reading nothing');

        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        $scanner = new MoneyColumnPrecisionScanner();
        $declarations = [];
        foreach ($files as $file) {
            $relative = str_replace($root . '/', '', str_replace('\\', '/', $file));
            foreach ($scanner->declarationsIn((string) file_get_contents($file), $relative) as $declaration) {
                if (($declaration['form'] ?? '') !== 'blueprint'
                    || !is_string($declaration['table'] ?? null)
                    || !is_string($declaration['column'] ?? null)) {
                    continue;
                }

                $declarations[] = $declaration;
            }
        }

        return $declarations;
    }
}
