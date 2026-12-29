<?php

namespace Tests\Feature\Catalogue;

use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Exports\CategoryListExport;
use App\Http\Controllers\Admin\Product\BrandController;
use App\Http\Controllers\Admin\Product\SubSubCategoryController;
use App\Services\BrandService;
use App\Services\Catalogue\CategoryTree;
use App\Services\CategoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** The figures the pages of the categories and brands are drawn from, and what a window of theirs moves when it is sent. */
class TheTreeOfTheCategoriesCountsWhatStandsInItTest extends TestCase
{
    use BuildsProductCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->seedCatalog();
        DB::table('categories')->delete();
    }

    private function category(string $name, int $under, int $height, int $priority = 0): int
    {
        return (int) DB::table('categories')->insertGetId(['name' => $name, 'slug' => $name, 'parent_id' => $under, 'position' => $height, 'priority' => $priority, 'home_status' => 1]);
    }

    public function test_every_height_is_counted_and_a_third_level_belongs_to_the_main_category_above_its_sub_category(): void
    {
        $skin = $this->category(name: 'skin', under: 0, height: CategoryTree::MAIN);
        $hair = $this->category(name: 'hair', under: 0, height: CategoryTree::MAIN);
        $this->category(name: 'bath', under: 0, height: CategoryTree::MAIN);
        $serum = $this->category(name: 'serum', under: $skin, height: CategoryTree::SUB);
        $cream = $this->category(name: 'cream', under: $skin, height: CategoryTree::SUB);
        $this->category(name: 'oil', under: $hair, height: CategoryTree::SUB);
        $this->category(name: 'night', under: $serum, height: CategoryTree::THIRD);
        $this->category(name: 'day', under: $serum, height: CategoryTree::THIRD);
        $this->category(name: 'rich', under: $cream, height: CategoryTree::THIRD);

        $this->assertSame([3, 3, 3], CategoryTree::heights());
        $this->assertSame([$skin => 3, $hair => 0], CategoryTree::thirdsUnder(collect([$skin, $hair]))->all());
    }

    public function test_an_empty_tree_has_three_heights_of_nothing(): void
    {
        $this->assertSame([0, 0, 0], CategoryTree::heights());
        $this->assertSame([], CategoryTree::thirdsUnder(collect())->all());
    }

    public function test_the_neighbours_stand_as_the_shop_shows_them(): void
    {
        $last = $this->category(name: 'last', under: 0, height: CategoryTree::MAIN, priority: 9);
        $first = $this->category(name: 'first', under: 0, height: CategoryTree::MAIN, priority: 1);
        $second = $this->category(name: 'second', under: 0, height: CategoryTree::MAIN, priority: 1);
        $this->category(name: 'below', under: $first, height: CategoryTree::SUB);

        $this->assertSame([$first, $second, $last], CategoryTree::neighbours(height: CategoryTree::MAIN)->pluck('id')->all());
    }

    public function test_the_lists_stand_branch_by_branch_and_then_by_their_number(): void
    {
        $skin = $this->category(name: 'skin', under: 0, height: CategoryTree::MAIN);
        $hair = $this->category(name: 'hair', under: 0, height: CategoryTree::MAIN);
        $oil = $this->category(name: 'oil', under: $hair, height: CategoryTree::SUB, priority: 0);
        $cream = $this->category(name: 'cream', under: $skin, height: CategoryTree::SUB, priority: 5);
        $serum = $this->category(name: 'serum', under: $skin, height: CategoryTree::SUB, priority: 1);

        $listed = app(CategoryRepositoryInterface::class)->getListWhereIn(orderBy: ['parent_id' => 'asc', 'priority' => 'asc', 'id' => 'asc'], filters: ['position' => CategoryTree::SUB], whereIn: ['parent_id' => []], dataLimit: 'all');

        $this->assertSame([$serum, $cream, $oil], $listed->pluck('id')->all());
    }

    public function test_a_new_category_that_was_switched_off_stays_off(): void
    {
        $asked = ['name' => ['Serums'], 'lang' => ['en'], 'position' => 0, 'priority' => 1];

        $this->assertSame(0, (int) app(CategoryService::class)->getAddData(request: new Request([...$asked, 'home_status' => 0]))['home_status']);
        $this->assertSame(1, (int) app(CategoryService::class)->getAddData(request: new Request($asked))['home_status']);
    }

    /** Deleting a brand moves its products to another brand; it had taken their sub category and third level from them as well. */
    public function test_products_that_leave_a_deleted_brand_stay_in_their_categories(): void
    {
        $leaving = (int) DB::table('brands')->insertGetId(['name' => 'Leaving', 'slug' => 'leaving', 'status' => 1]);
        $staying = (int) DB::table('brands')->insertGetId(['name' => 'Staying', 'slug' => 'staying', 'status' => 1]);
        $product = (int) DB::table('products')->value('id');
        DB::table('products')->where('id', $product)->update(['brand_id' => $leaving, 'sub_category_id' => 7, 'sub_sub_category_id' => 8]);

        app(BrandController::class)->delete(new Request(['id' => $leaving, 'brand_id' => $staying]), app(BrandService::class));

        $moved = DB::table('products')->where('id', $product)->first();
        $this->assertSame([$staying, 7, 8], [(int) $moved->brand_id, (int) $moved->sub_category_id, (int) $moved->sub_sub_category_id]);
        $this->assertFalse(DB::table('brands')->where('id', $leaving)->exists());
    }

    /** The list of the third level can be narrowed to one sub category; its export held all of them all the same. */
    public function test_the_export_of_the_third_level_holds_what_the_list_was_narrowed_to(): void
    {
        $skin = $this->category(name: 'skin', under: 0, height: CategoryTree::MAIN);
        $serum = $this->category(name: 'serum', under: $skin, height: CategoryTree::SUB);
        $cream = $this->category(name: 'cream', under: $skin, height: CategoryTree::SUB);
        $day = $this->category(name: 'day', under: $serum, height: CategoryTree::THIRD);
        $rich = $this->category(name: 'rich', under: $cream, height: CategoryTree::THIRD);

        $this->assertSame([$day], $this->exported(asked: ['under' => $serum]));
        $this->assertSame([$rich, $day], $this->exported(asked: []));
    }

    /** @return list<int> the ids of the categories in the file, in its order */
    private function exported(array $asked): array
    {
        $kept = null;
        Excel::shouldReceive('download')->once()->andReturnUsing(function (CategoryListExport $export) use (&$kept): BinaryFileResponse {
            $kept = $export->view()->getData()['data']['categories'];
            return new BinaryFileResponse(__FILE__);
        });
        $request = new Request($asked);
        $this->app->instance('request', $request);
        app(SubSubCategoryController::class)->getExportList($request);

        return $kept->pluck('id')->all();
    }
}
