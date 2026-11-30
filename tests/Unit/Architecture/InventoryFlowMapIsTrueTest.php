<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * `docs/gcc/INVENTORY_FLOW_AND_COUNTRY_OVERLAP.md` is C-17's three criteria: the flow map with file references, where two countries can
 * overlap, and where stock can be oversold or a hold duplicated with its protections.
 *
 * A map is only worth having while it is true, and the way a map of this kind goes wrong is not by being contradicted -- it is by citing
 * a test that was renamed, a service that moved or a migration id that two lanes both took. So every citation in it is resolved against
 * the tree here, and the claims that need a mechanism have to name a mechanism that is still there and still does what the sentence says.
 *
 * The same treatment `ArchitectureAsBuiltTest` gives the as-built schema document, for the same reason: a citation nobody checks is a
 * citation a reader trusts.
 *
 * Found by writing it: the map cited hop 2's migration as `2026_12_27_100000`, which three migrations of three different lanes share.
 * The citation now carries the file's own stem, and the resolver below requires every migration citation to name exactly one file.
 */
class InventoryFlowMapIsTrueTest extends TestCase
{
    private const DOCUMENT = 'docs/gcc/INVENTORY_FLOW_AND_COUNTRY_OVERLAP.md';

    /** The discovery report the map was re-derived from, and which C-17's criteria cite by section number. */
    private const REPORT = 'docs/gcc/audits/2026-11-12-0115-discovery-01/evidence/E11-inventory-fulfillment-shipping.md';

    /** Tokens that are branch names or environment variables rather than things in the tree. */
    private const NOT_IN_THE_TREE = ['claude/exciting-shannon-4mh2ok', 'wt/acgh', 'SALES_CHANNELS_ENABLED', 'FULFILLMENT_INTEGRATIONS_ENABLED', 'ODOO_*'];

    public function test_the_map_covers_the_subsystems_the_keys_the_reservation_the_outbox_and_the_source_selection(): void
    {
        $document = $this->document();

        foreach ([
            'the hops themselves' => '## The eight hops',
            'what each hop keys on' => 'What it keys on',
            'whether two countries can overlap' => 'Can two countries overlap?',
            'what each claim is pinned by' => 'Pinned by, or waiting on',
            'provider sync' => '**Provider sync**',
            'the shelf' => '**Inventory location**',
            'the pool' => '**Pool**',
            'the reservation' => '**Reservation**',
            'the checkout' => '**Checkout**',
            'the order, frozen' => '**Order**',
            'the fulfilment' => '**Fulfilment**',
            'the outbox' => '**Channel updates**',
            'source selection' => 'products.fulfillment_provider',
        ] as $subject => $needle) {
            $this->assertStringContainsString($needle, $document, 'the map must cover ' . $subject);
        }

        $this->assertSame(8, preg_match_all('/^\| \d+ \| \*\*/m', $document), 'the map claims eight hops and does not have eight rows');
    }

    public function test_every_test_the_map_names_is_in_the_tree_and_still_has_the_method_it_names(): void
    {
        $named = array_values(array_filter($this->backticked(), static fn (string $token): bool => str_contains($token, 'Test')));
        $this->assertGreaterThanOrEqual(15, count($named), 'the map passes this test by naming almost nothing');

        foreach ($named as $token) {
            [$class, $method] = array_pad(explode('::', $token, 2), 2, null);
            $files = $this->filesNamed('tests', $class . '.php');

            $this->assertCount(1, $files, $token . ' is named by ' . self::DOCUMENT . ' and does not resolve to exactly one test file');
            if ($method !== null) {
                $this->assertStringContainsString('function ' . $method . '(', (string) file_get_contents($files[0]), $token . ' names a method ' . $files[0] . ' does not have');
            }
        }
    }

    public function test_every_service_and_migration_the_map_names_resolves_to_exactly_one_file(): void
    {
        $resolved = 0;
        foreach ($this->backticked() as $token) {
            if (str_contains($token, 'Test') || in_array($token, self::NOT_IN_THE_TREE, true)) {
                continue;
            }
            $name = explode('::', str_replace('()', '', $token))[0];

            if (preg_match('/^20\d\d_\d\d_\d\d_\d+/', $name) === 1) {
                $this->assertCount(1, glob($this->root() . '/database/migrations/' . $name . '*.php') ?: [], $name . ' is cited by ' . self::DOCUMENT . ' and does not name exactly one migration');
                $resolved++;
                continue;
            }
            if (preg_match('/^[A-Z][A-Za-z0-9]+$/', $name) !== 1) {
                continue;
            }

            $files = [...$this->filesNamed('app', $name . '.php'), ...$this->filesNamed('Modules', $name . '.php')];
            $this->assertCount(1, $files, $token . ' is cited by ' . self::DOCUMENT . ' and does not resolve to exactly one class file');
            $resolved++;
        }

        $this->assertGreaterThanOrEqual(15, $resolved, 'the map passes this test by citing almost no code');
    }

    public function test_each_overlap_risk_is_named_and_says_what_it_waits_on(): void
    {
        $document = $this->document();

        foreach (['E11-F07', 'E11-F08', 'E11-F15', 'E11-F19'] as $finding) {
            $this->assertStringContainsString($finding, $document, 'the map must say what became of discovery finding ' . $finding);
        }

        $this->assertStringContainsString('## The risks that are NOT closed, and what each waits on', $document);
        foreach (preg_split('/\n/', $document) ?: [] as $line) {
            if (preg_match('/^\| \*\*(E11-F15|E11-F08|Oversell across twins|An unknown execution source|A per-country default source)\*\*/', $line) !== 1) {
                continue;
            }
            $cells = array_values(array_filter(array_map('trim', explode('|', $line)), static fn (string $cell): bool => $cell !== ''));
            $this->assertCount(3, $cells, 'an open-risk row must say what it is and what it waits on: ' . $line);
            $this->assertNotSame('', $cells[2]);
        }
    }

    /**
     * The one row of the map that is about arithmetic rather than about ownership, and the only one whose claim can be checked against the
     * code instead of against a test name: a reservation key that is unique in the schema, and a lock taken in ascending id order.
     */
    public function test_the_oversell_and_duplicate_hold_row_names_protections_that_are_really_there(): void
    {
        $document = $this->document();
        $this->assertStringContainsString('`inventory_reservations.reservation_key` (unique)', $document);
        $this->assertStringContainsString('locks in ascending id order', $document);

        $this->assertStringContainsString(
            "\$table->string('reservation_key', 191)->unique()",
            (string) file_get_contents($this->root() . '/database/migrations/2026_11_07_100200_create_inventory_and_routing_tables.php'),
            'the map says a replayed webhook cannot hold the same units twice because the key is unique, and the schema no longer makes it unique',
        );

        $inventory = (string) file_get_contents($this->root() . '/app/Services/Marketplace/InventoryService.php');
        $this->assertStringContainsString('public function lockProductsForSale(array $productIds): void', $inventory);
        $this->assertStringContainsString("->sort()->values()->all();", $inventory, 'the ids are no longer sorted before the lock, so two sales can take rows in opposite order');
        $this->assertStringContainsString("orderBy('id')->lockForUpdate()", $inventory);
    }

    /**
     * The discovery report the map was re-derived FROM, which C-17's criteria cite by section. It is in this tree -- the card said it was
     * only on `claude/exciting-shannon-4mh2ok` -- so the sections and the twenty findings those criteria name are checkable, and the map
     * and the report can be read together as the criteria intend.
     */
    public function test_the_discovery_report_the_criteria_cite_is_in_the_tree_with_the_sections_and_findings_they_name(): void
    {
        $report = (string) file_get_contents($this->root() . '/' . self::REPORT);
        $this->assertNotSame('', $report);

        foreach (['2.1', '2.2', '2.3', '2.4', '2.5', '2.6', '2.7', '2.8', '2.9', '2.17'] as $section) {
            $this->assertMatchesRegularExpression('/^### ' . preg_quote($section, '/') . ' /m', $report, self::REPORT . ' must hold section ' . $section . ', which a C-17 criterion cites');
        }

        for ($finding = 1; $finding <= 20; $finding++) {
            $label = sprintf('E11-F%02d', $finding);
            $this->assertStringContainsString($label, $report, self::REPORT . ' must name finding ' . $label);
        }
    }

    /** @return list<string> every distinct backticked token of the document */
    private function backticked(): array
    {
        preg_match_all('/`([^`]+)`/', $this->document(), $matches);

        return array_values(array_unique($matches[1]));
    }

    /** @return list<string> */
    private function filesNamed(string $directory, string $file): array
    {
        $found = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/' . $directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $candidate) {
            if ($candidate->getFilename() === $file) {
                $found[] = $candidate->getPathname();
            }
        }

        return $found;
    }

    private function document(): string
    {
        $path = $this->root() . '/' . self::DOCUMENT;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
