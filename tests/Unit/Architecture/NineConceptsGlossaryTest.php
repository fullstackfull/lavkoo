<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * `docs/gcc/NINE-CONCEPTS-GLOSSARY.md` is A1-09's first criterion: the nine concepts `DECISIONS.md` keeps apart, mapped onto today's
 * tables, with the ban on `shop_id` and `seller_id` as a country key.
 *
 * A glossary is the one document whose whole value is that it names the real thing, so every name in it is resolved here: each concept
 * is present, each table it points at is either created by a migration or is some model's own table, each service it names is a class in
 * the tree, and the two tables the platform deliberately did NOT build are still absent -- because a glossary that quietly acquired a
 * `countries` table would be describing a different platform.
 *
 * It also pins the two checks the glossary leans on, by name: the ban's scan and the blanket-`country_id` guard. A glossary that cites a
 * check nobody runs is worse than one that cites none.
 */
class NineConceptsGlossaryTest extends TestCase
{
    private const GLOSSARY = 'docs/gcc/NINE-CONCEPTS-GLOSSARY.md';

    /** The nine, in `DECISIONS.md`'s own order, as the A1-09 card states the requirement. */
    private const CONCEPTS = [
        'Country', 'Storefront', 'Legal Entity', 'Seller / Vendor', 'Shop',
        'Warehouse / Inventory Location', 'Fulfillment Provider Account', 'Sales Channel Account', 'Customer Identity',
    ];

    /** Tables the glossary says are where a concept lives. Each must really be in this schema. */
    private const TABLES = [
        'address_regions', 'legal_entities', 'sellers', 'shops', 'warehouses',
        'inventory_locations', 'integration_settings', 'sales_channel_accounts', 'users',
    ];

    /** Tables the glossary says were deliberately not built. The day one appears, the glossary's own sentences are wrong. */
    private const NOT_BUILT = ['countries', 'storefronts'];

    public function test_all_nine_concepts_are_in_the_glossary_with_a_row_of_their_own(): void
    {
        $glossary = $this->glossary();

        foreach (self::CONCEPTS as $concept) {
            $this->assertStringContainsString('**' . $concept . '**', $glossary, 'the glossary must name the concept ' . $concept);
        }

        $this->assertSame(9, preg_match_all('/^\| \d+ \| \*\*/m', $glossary), 'nine concepts, nine rows');
    }

    public function test_every_table_the_glossary_points_at_is_really_in_this_schema(): void
    {
        $known = [...array_keys($this->tablesCreatedByMigrations()), ...$this->modelTables()];

        foreach (self::TABLES as $table) {
            $this->assertMatchesRegularExpression('/`' . $table . '[`.]/', $this->glossary(), 'the glossary must point the reader at ' . $table);
            $this->assertContains($table, $known, $table . ' is named by ' . self::GLOSSARY . ' and is neither created by a migration nor any model\'s table');
        }
    }

    public function test_the_two_tables_the_glossary_says_were_not_built_are_still_absent(): void
    {
        $created = array_keys($this->tablesCreatedByMigrations());

        foreach (self::NOT_BUILT as $table) {
            $this->assertNotContains($table, $created, 'a migration now creates ' . $table . ', so the glossary and A1-09 both need re-reading');
        }
    }

    public function test_every_service_the_glossary_names_as_the_rule_is_a_class_in_the_tree(): void
    {
        $named = 0;
        foreach ([
            'App\Services\Storefront\StorefrontResolver', 'App\Services\Storefront\StorefrontMarketRows', 'App\Services\Storefront\StorefrontContext',
            'App\Services\Storefront\LegalEntityRegistry', 'App\Services\SalesChannels\Inventory\InventoryLocationMarket',
            'App\Services\Marketplace\WarehouseMarkets', 'App\Services\Fulfillment\ProviderStorefrontCountry',
            'App\Services\SalesChannels\Support\ChannelAccountCountry', 'App\Services\Identity\CustomerPhone',
        ] as $service) {
            $this->assertStringContainsString('`' . $service . '`', $this->glossary(), $service . ' is the rule for one of the nine and the glossary does not name it');
            $this->assertFileExists($this->root() . '/' . str_replace(['App\\', '\\'], ['app/', '/'], $service) . '.php', $service . ' is named by ' . self::GLOSSARY . ' and is not in the tree');
            $named++;
        }

        $this->assertSame(9, $named);
    }

    public function test_the_ban_is_stated_and_the_two_checks_it_leans_on_exist(): void
    {
        $glossary = $this->glossary();

        $this->assertStringContainsString('`shop_id` and `seller_id` are never a storefront or a country key', $glossary);

        foreach ([
            'tests/Unit/Architecture/NoCountryFromSellerOrShopTest.php' => 'test_no_file_of_the_application_derives_a_market_from_a_seller_or_a_shop',
            'tests/Unit/Architecture/TableOwnershipTest.php' => 'test_no_migration_adds_a_blanket_country_id_and_no_entry_names_one',
        ] as $file => $method) {
            $this->assertStringContainsString(basename($file, '.php'), $glossary, $file . ' is the check the glossary leans on and it does not name it');
            $this->assertStringContainsString('function ' . $method . '(', (string) file_get_contents($this->root() . '/' . $file), $file . ' no longer holds ' . $method);
        }
    }

    /** @return array<string, string> table => the migration that creates it, read from the ownership register's own declarations */
    private function tablesCreatedByMigrations(): array
    {
        $register = json_decode((string) file_get_contents($this->root() . '/docs/gcc/table-ownership.json'), true, 512, JSON_THROW_ON_ERROR);
        $tables = [];
        foreach (glob($this->root() . '/database/migrations/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            preg_match_all("/Schema::create\(\s*'([a-z0-9_]+)'/", $source, $matches);
            foreach ($matches[1] as $table) {
                $tables[$table] = basename($file);
            }
            foreach ($register['declares'][basename($file)] ?? [] as $table) {
                $tables[$table] = basename($file);
            }
        }

        return $tables;
    }

    /** @return list<string> the table every Eloquent model of the application and its modules points at */
    private function modelTables(): array
    {
        $tables = [];
        foreach ([...glob($this->root() . '/app/Models/*.php') ?: [], ...glob($this->root() . '/Modules/*/app/Models/*.php') ?: []] as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1 || preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $source, $name) !== 1) {
                continue;
            }
            $class = trim($namespace[1]) . '\\' . $name[1];
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(Model::class)) {
                continue;
            }
            $tables[] = (new $class)->getTable();
        }

        return array_values(array_unique($tables));
    }

    private function glossary(): string
    {
        $path = $this->root() . '/' . self::GLOSSARY;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
