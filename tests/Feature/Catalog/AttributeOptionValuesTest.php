<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalogue\AttributeOptionValues;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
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
        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'XL']);

        $values = app(AttributeOptionValues::class);

        $this->assertFalse($values->isEnabled());
        $this->assertSame([], $values->valuesFor(7), 'a recorded value was offered while the switch is off, so a product form would change before anybody turned it on');
    }

    public function test_a_markets_own_values_come_first_and_the_values_offered_everywhere_follow(): void
    {
        config(['gcc.catalog.option_values.enabled' => true]);
        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'XL', 'label' => 'Extra large', 'sort_order' => 2]);
        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'L', 'sort_order' => 1]);
        $this->record(['attribute_id' => 7, 'market' => 'KW', 'value' => '46', 'sort_order' => 1]);

        $values = app(AttributeOptionValues::class);

        $this->assertSame(['46' => '46', 'L' => 'L', 'XL' => 'Extra large'], $values->valuesFor(7, 'kw'), "Kuwait's own value did not come before the ones recorded for every market, or a label was lost");
        $this->assertSame(['L' => 'L', 'XL' => 'Extra large'], $values->valuesFor(7, 'QA'), 'a market with no values of its own was not offered the general ones');
    }

    #[TestWith(['admin-views'])]
    #[TestWith(['vendor-views'])]
    public function test_the_form_of_a_product_offers_the_values_of_the_market_the_product_is_sold_in(string $panel): void
    {
        config(['gcc.catalog.option_values.enabled' => true]);
        $this->record(['attribute_id' => 7, 'market' => 'KW', 'value' => '46']);
        $this->record(['attribute_id' => 7, 'market' => 'AE', 'value' => '47']);

        $form = (string) $this->view("{$panel}.product.partials._choices", [
            'choice_options' => [['name' => 'choice_7', 'title' => 'Size', 'options' => ['S']]],
            'choice_no' => [7],
            'product' => ['storefront_country' => 'KW'],
        ]);

        $this->assertStringContainsString('data-value="46"', $form);
        $this->assertStringNotContainsString('data-value="47"', $form);
    }

    public function test_it_offers_an_empty_list_rather_than_inventing_a_value(): void
    {
        config(['gcc.catalog.option_values.enabled' => true]);
        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'XL']);
        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'S', 'is_active' => false]);

        $values = app(AttributeOptionValues::class);

        $this->assertSame([], $values->valuesFor(9), 'an attribute nobody recorded a value for was offered somebody else\'s values');
        $this->assertSame([], $values->valuesFor(null), 'a form with no attribute id was offered values');
        $this->assertSame(['XL' => 'XL'], $values->valuesFor(7), 'a value an operator switched off was still offered');
    }

    public function test_a_market_row_and_an_every_market_row_of_one_value_are_offered_once(): void
    {
        config(['gcc.catalog.option_values.enabled' => true]);
        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'XL', 'label' => 'Extra large']);
        $this->record(['attribute_id' => 7, 'market' => 'KW', 'value' => 'XL', 'label' => 'XL (KW)']);

        $this->assertSame(['XL' => 'XL (KW)'], app(AttributeOptionValues::class)->valuesFor(7, 'KW'), 'one value was offered twice, or in the wrong market\'s spelling');
    }

    /**
     * The one-answer rule is the DATABASE's, not a check in PHP: `market` is NOT NULL and the empty string means every market, so the
     * unique key stops a second identical row. With a nullable column it would not: measured on MariaDB 10.11.14, two
     * `(attribute, NULL, 'XL')` rows both insert, because a NULL is never equal to another NULL -- and the rule would then rest on a check
     * two requests can both pass.
     */
    public function test_the_unique_key_refuses_a_second_row_for_the_same_attribute_and_every_market(): void
    {
        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'XL']);

        $this->expectException(QueryException::class);

        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'XL']);
    }

    public function test_the_same_value_is_still_recorded_for_one_market_beside_the_every_market_row(): void
    {
        $this->record(['attribute_id' => 7, 'market' => AttributeOptionValues::EVERY_MARKET, 'value' => 'XL']);
        $this->record(['attribute_id' => 7, 'market' => 'KW', 'value' => 'XL']);

        $this->assertSame(2, DB::table(AttributeOptionValues::TABLE)->count(), 'a market\'s own spelling of a value could not be recorded beside the general one');
    }
}
