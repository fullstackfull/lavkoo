<?php

namespace Tests\Feature\Storefront;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A name is kept once and translated beside it. The search boxes of the lists looked at the first only, so an Arabic reader who typed what the page shows found nothing. */
class AShopperFindsANameInTheirOwnLanguageTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{class-string}> */
    public static function whatHasAName(): array
    {
        return ['a category' => [Category::class], 'a brand' => [Brand::class], 'a product' => [Product::class]];
    }

    /** @param class-string $model */
    #[DataProvider('whatHasAName')]
    public function test_it_is_found_by_its_translation_and_by_its_stored_name_and_by_no_other_word(string $model): void
    {
        $id = $model::withoutGlobalScopes()->value('id');
        $table = (new $model)->getTable();
        DB::table($table)->update(['name' => 'Something']);
        DB::table($table)->where('id', $id)->update(['name' => 'Perfume']);
        DB::table('translations')->insert(['translationable_type' => $model, 'translationable_id' => $id, 'locale' => 'sa', 'key' => 'name', 'value' => 'العطور']);
        DB::table('translations')->insert(['translationable_type' => $model, 'translationable_id' => $id, 'locale' => 'sa', 'key' => 'description', 'value' => 'وصف طويل']);

        $found = static fn (string $words): array => $model::withoutGlobalScopes()->namedLike($words)->pluck('id')->all();

        $this->assertSame([$id], $found('عطور'));
        $this->assertSame([$id], $found('Perf'));
        $this->assertSame([], $found('وصف'));
    }

    public function test_the_search_boxes_of_the_lists_ask_for_both(): void
    {
        $page = file_get_contents(app_path('Http/Controllers/Web/WebController.php'));

        $this->assertSame(4, substr_count($page, "->namedLike((string) \$request['search'])"));
        $this->assertDoesNotMatchRegularExpression('/where\(.name., .(like|LIKE)., [^)]*request\[.search.\]/', $page);
    }
}
