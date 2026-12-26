<?php

namespace Tests\Feature\Theme;

use App\Models\Category;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\SectionReadiness;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Security\VendorPanelTestCase;

/** The app draws nothing for a category without products; the website stood there with its heading and "view all" over nothing. */
class ACategoryWithNothingToSellLeavesNoEmptyHeadingTest extends VendorPanelTestCase
{
    public function test_a_category_without_products_is_left_out_and_the_studio_says_why(): void
    {
        // Both are in installation/backup/database.sql.
        Schema::table('categories', static function (Blueprint $table): void {
            $table->string('icon')->nullable();
            $table->integer('priority')->nullable();
        });
        $department = (new Category())->forceFill(['name' => 'Skin care', 'slug' => 'skin-care', 'parent_id' => 0, 'position' => 0]);
        $department->save();
        $chosen = ['category_id' => $department->id, 'limit' => 6];

        $this->assertNull(app(SectionDataResolver::class)->categoryShowcase($chosen));
        $this->assertSame('the_chosen_category_has_no_published_products_yet', app(SectionReadiness::class)->verdict(type: 'category_showcase', settings: $chosen, blocks: [])['reason_key']);

        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['category_id' => $department->id, 'category_ids' => json_encode([['id' => (string) $department->id, 'position' => 1]])]);

        $this->assertSame([self::OWN_PRODUCT], app(SectionDataResolver::class)->categoryShowcase($chosen)['products']->modelKeys());
    }
}
