<?php

namespace Tests\Feature\Catalogue;

use App\Services\Catalogue\AttributeOptionValues;
use App\Services\Catalogue\AttributeUse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** The two figures the list of the attributes is drawn from: the products each one is chosen on, and the values recorded behind its name. */
class ThePagesOfTheAttributesSayWhereEachIsUsedTest extends TestCase
{
    use BuildsProductCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->seedCatalog();

        if (!Schema::hasColumn('products', 'attributes')) {
            Schema::table('products', fn ($table) => $table->text('attributes')->nullable());
        }

        (require database_path('migrations/2027_02_06_100000_create_attribute_option_values_table.php'))->up();
        config(['gcc.catalog.option_values.enabled' => true]);
        $this->app->forgetInstance(AttributeOptionValues::class);
    }

    public function test_a_product_counts_once_for_each_attribute_it_is_chosen_by(): void
    {
        $products = DB::table('products')->orderBy('id')->limit(3)->pluck('id');
        $this->assertCount(3, $products, 'The catalogue of this test holds too few products to say anything.');
        DB::table('products')->update(['attributes' => null]);

        foreach (['["1"]', '["1","2","2"]', '[]'] as $place => $attributes) {
            DB::table('products')->where('id', $products[$place])->update(['attributes' => $attributes]);
        }

        $this->assertSame([1 => 2, 2 => 1], AttributeUse::products());
    }

    public function test_the_values_come_with_the_ones_that_are_off_and_each_markets_own_first(): void
    {
        foreach ([[1, '', '50 ml', 1, true], [1, 'KW', '30 ml', 2, false], [2, '', 'Red', 0, true]] as [$attribute, $market, $value, $order, $isOffered]) {
            DB::table('attribute_option_values')->insert(['attribute_id' => $attribute, 'market' => $market, 'value' => $value, 'sort_order' => $order, 'is_active' => $isOffered]);
        }

        $recorded = app(AttributeOptionValues::class)->recordedFor(attributeIds: [1]);

        $this->assertSame([1], $recorded->keys()->all());
        $this->assertSame(['30 ml', '50 ml'], $recorded[1]->pluck('value')->all());
        $this->assertSame([false, true], $recorded[1]->map(fn (object $value): bool => (bool) $value->is_active)->all());
    }

    public function test_nothing_is_read_while_the_option_values_are_off(): void
    {
        config(['gcc.catalog.option_values.enabled' => false]);

        $this->assertTrue(app()->make(AttributeOptionValues::class)->recordedFor(attributeIds: [1])->isEmpty());
    }
}
