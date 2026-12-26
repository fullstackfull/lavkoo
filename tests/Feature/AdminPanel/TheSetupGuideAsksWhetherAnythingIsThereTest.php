<?php

namespace Tests\Feature\AdminPanel;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The setup guide is drawn on every page of the panel and asks for each of its steps, many times over, whether the shop has a category, a brand and a product yet. It read every one of
 * them to find out, so with some hundreds of products a page of the panel took ten seconds.
 */
class TheSetupGuideAsksWhetherAnythingIsThereTest extends TestCase
{
    private const STEPS = ['category_setup' => 'categories', 'brand_setup' => 'brands', 'add_new_product' => 'products'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach (['categories', 'brands', 'products', 'business_settings', 'translations'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->id();
                $blueprint->string('type')->nullable();
                $blueprint->text('value')->nullable();
                $blueprint->string('locale')->nullable();
                $blueprint->string('translationable_type')->nullable();
                $blueprint->unsignedBigInteger('translationable_id')->nullable();
                $blueprint->timestamps();
            });
        }
        cacheRemoveByType(type: 'business_settings');
    }

    public function test_a_step_is_done_once_there_is_a_row_and_no_row_is_read_to_know_it(): void
    {
        foreach (self::STEPS as $step => $table) {
            $this->assertEmpty(checkSetupGuideCacheKey(key: $step, panel: 'admin'), $step);
            DB::table($table)->insert([['type' => 'a'], ['type' => 'b'], ['type' => 'c']]);
        }

        $read = 0;
        foreach ([Category::class, Brand::class, Product::class] as $model) {
            $model::retrieved(static function () use (&$read): void {
                $read++;
            });
        }

        foreach (array_keys(self::STEPS) as $step) {
            $this->assertSame(1, checkSetupGuideCacheKey(key: $step, panel: 'admin'), $step);
        }
        $this->assertSame(0, $read);
        $this->assertEmpty(checkSetupGuideCacheKey(key: 'general_setup', panel: 'admin'));
    }

    public function test_what_was_saved_of_the_guide_is_answered_as_it_was_saved(): void
    {
        DB::table('business_settings')->insert(['type' => 'setup_guide_requirements_for_admin', 'value' => json_encode(['general_setup' => true])]);
        cacheRemoveByType(type: 'business_settings');

        $this->assertTrue(checkSetupGuideCacheKey(key: 'general_setup', panel: 'admin'));
        $this->assertFalse(checkSetupGuideCacheKey(key: 'brand_setup', panel: 'admin'));
    }
}
