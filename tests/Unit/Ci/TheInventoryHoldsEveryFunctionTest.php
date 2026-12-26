<?php

namespace Tests\Unit\Ci;

use Lavkoo\Validation\Addresses;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Inventory;
use Tests\TestCase;

/** What is tested before a release is counted against docs/final-validation/inventory, so a function that is not in it would never be missed. */
class TheInventoryHoldsEveryFunctionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once base_path('scripts/validation/boot.php');
    }

    public function test_the_code_has_nothing_the_inventory_lacks_and_the_inventory_nothing_the_code_lost(): void
    {
        $differences = (new Inventory(base_path()))->differences();

        $this->assertSame(
            ['missing' => [], 'gone' => []],
            $differences,
            'Write the inventory again with `php scripts/validation/inventory.php build` and commit it with the change.',
        );
    }

    public function test_a_function_that_is_not_written_down_is_named(): void
    {
        $folder = sys_get_temp_dir() . '/inventory-' . uniqid();
        mkdir("$folder/" . Inventory::FOLDER, 0777, true);
        $written = array_values((new Inventory(base_path()))->ofThisRepository());
        $left = array_pop($written);
        $invented = Feature::of(kind: 'route', surface: 'website', key: 'GET a-page-nobody-serves', name: 'gone', source: 'nowhere');
        file_put_contents("$folder/" . Inventory::FOLDER . '/all.json', json_encode(['repository' => 'lavkoo', 'features' => [...$written, $invented]]));

        $here = new class(base_path(), $folder) extends Inventory {
            public function __construct(string $root, private readonly string $written)
            {
                parent::__construct($root);
            }

            public function read(): array
            {
                return (new Inventory($this->written))->read();
            }
        };

        $this->assertSame([
            'missing' => ["{$left['kind']}: {$left['key']} ({$left['source']})"],
            'gone' => ['route: GET a-page-nobody-serves (nowhere)'],
        ], $here->differences());
    }

    public function test_every_kind_of_function_is_found(): void
    {
        $kinds = array_count_values(array_column((new Inventory(base_path()))->read(), 'kind'));

        $this->assertSame([], array_diff(array_keys(Feature::KINDS), array_keys($kinds)));
    }

    public function test_an_address_is_told_from_its_market_and_its_record(): void
    {
        $this->assertSame('GET products', Addresses::keyOf(method: 'GET', address: 'http://127.0.0.1:8420/eg/products?page=2'));
        $this->assertSame('GET admin/orders/list/{status}', Addresses::keyOf(method: 'GET', address: '/admin/orders/list/all'));
        $this->assertNull(Addresses::keyOf(method: 'GET', address: '/a-page-nobody-serves'));
        $this->assertArrayHasKey(Addresses::idOf(method: 'GET', address: '/eg'), (new Inventory(base_path()))->read());
    }
}
