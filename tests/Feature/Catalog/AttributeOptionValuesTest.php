<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalogue\AttributeOptionValues;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The small check of the central option values (B-18) — code-completion phase: that the list is dormant until it is filled, that a
 * market's own values come first, and that it never invents one. The product forms themselves are verification's.
 */
class AttributeOptionValuesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2027_02_06_100000_create_attribute_option_values_table.php'))->up();
        app(AttributeOptionValues::class)->forget();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(AttributeOptionValues::TABLE);

        parent::tearDown();
    }

    private function record(array $row): void
    {
        DB::table(AttributeOptionValues::TABLE)->insert($row + [
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(AttributeOptionValues::class)->forget();
    }

    public function test_it_offers_nothing_while_it_is_switched_off(): void
    {
        config(['gcc.catalog.option_values.enabled' => false]);
        $this->record(['attribute_id' => 7, 'market' => null, 'value' => 'XL']);

        $values = app(AttributeOptionValues::class);

        $this->assertFalse($values->isEnabled());
        $this->assertSame([], $values->valuesFor(7), 'a recorded value was offered while the switch is off, so a product form would change before anybody turned it on');
    }

    public function test_a_markets_own_values_come_first_and_values_with_no_market_follow(): void
    {
        config(['gcc.catalog.option_values.enabled' => true]);
        $this->record(['attribute_id' => 7, 'market' => null, 'value' => 'XL', 'label' => 'Extra large', 'sort_order' => 2]);
        $this->record(['attribute_id' => 7, 'market' => null, 'value' => 'L', 'sort_order' => 1]);
        $this->record(['attribute_id' => 7, 'market' => 'KW', 'value' => '46', 'sort_order' => 1]);

        $values = app(AttributeOptionValues::class);

        $this->assertSame(['46' => '46', 'L' => 'L', 'XL' => 'Extra large'], $values->valuesFor(7, 'kw'), "Kuwait's own value did not come before the ones recorded for every market, or a label was lost");
        $this->assertSame(['L' => 'L', 'XL' => 'Extra large'], $values->valuesFor(7, 'QA'), 'a market with no values of its own was not offered the general ones');
    }

    public function test_it_offers_an_empty_list_rather_than_inventing_a_value(): void
    {
        config(['gcc.catalog.option_values.enabled' => true]);
        $this->record(['attribute_id' => 7, 'market' => null, 'value' => 'XL']);
        $this->record(['attribute_id' => 7, 'market' => null, 'value' => 'S', 'is_active' => false]);

        $values = app(AttributeOptionValues::class);

        $this->assertSame([], $values->valuesFor(9), 'an attribute nobody recorded a value for was offered somebody else\'s values');
        $this->assertSame([], $values->valuesFor(null), 'a form with no attribute id was offered values');
        $this->assertSame(['XL' => 'XL'], $values->valuesFor(7), 'a value an operator switched off was still offered');
    }

    public function test_a_market_row_and_a_market_less_row_of_one_value_are_offered_once(): void
    {
        config(['gcc.catalog.option_values.enabled' => true]);
        $this->record(['attribute_id' => 7, 'market' => null, 'value' => 'XL', 'label' => 'Extra large']);
        $this->record(['attribute_id' => 7, 'market' => 'KW', 'value' => 'XL', 'label' => 'XL (KW)']);

        $this->assertSame(['XL' => 'XL (KW)'], app(AttributeOptionValues::class)->valuesFor(7, 'KW'), 'one value was offered twice, or in the wrong market\'s spelling');
    }
}
