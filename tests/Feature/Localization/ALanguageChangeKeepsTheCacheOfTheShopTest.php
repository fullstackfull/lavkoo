<?php

namespace Tests\Feature\Localization;

use App\Http\Controllers\SharedController;
use App\Http\Requests\Request as StorefrontRequest;
use App\Traits\CacheManagerTrait;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A visitor who changes the language changes it for himself.
 *
 * The switch, which asks for no account, ended in `cache:clear`: every visitor who pressed it emptied the cache of all markets, and with it the
 * undo steps of whoever was working in Theme Studio. It was there because the lists of the home page keep products and categories with
 * their names already read in one language, under a key that named none, so the next visitor of the other language read them too. Those lists
 * are now kept per language, and nothing is left for the switch to empty.
 */
class ALanguageChangeKeepsTheCacheOfTheShopTest extends TestCase
{
    use BuildsStorefrontCatalog;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStorefrontCatalogTables();
        $this->buildProductRelationTables();
        Schema::table('reviews', static fn (Blueprint $table) => $table->integer('rating')->default(5));
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'default' => true],
            ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'direction' => 'rtl', 'default' => false],
        ])]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function lists(): object
    {
        return new class {
            use CacheManagerTrait;
        };
    }

    private function changeTo(string $code): void
    {
        $answer = app(SharedController::class)->changeLanguage(StorefrontRequest::create('/change-language', 'POST', ['language_code' => $code]));

        $this->assertSame(200, $answer->status());
    }

    public function test_what_the_shop_and_the_studio_keep_in_the_cache_outlives_a_language_change(): void
    {
        Cache::put('theme_draft_history_7', ['undo' => ['a step']], 60);

        $this->changeTo('sa');

        $this->assertSame(['undo' => ['a step']], Cache::get('theme_draft_history_7'));
        $this->assertSame('sa', session('local'));
    }

    public function test_a_list_is_read_by_each_visitor_in_his_own_language_whoever_asked_first(): void
    {
        $this->insertCatalogProduct(id: 1, name: 'Rose serum');
        DB::table('translations')->insert(['translationable_type' => 'App\Models\Product', 'translationable_id' => 1, 'locale' => 'sa', 'key' => 'name', 'value' => 'سيروم الورد']);

        foreach (['sa' => 'سيروم الورد', 'en' => 'Rose serum'] as $language => $name) {
            session()->put('local', $language);
            $this->assertSame([$name], $this->lists()->cacheInHouseAllProducts()->pluck('name')->all(), $language);
        }

        $reads = 0;
        DB::listen(static function () use (&$reads): void {
            $reads++;
        });
        session()->put('local', 'sa');
        $this->assertSame(['سيروم الورد'], $this->lists()->cacheInHouseAllProducts()->pluck('name')->all());
        $this->assertSame(0, $reads, 'the second language put the first one out of the cache');
    }

    public function test_a_change_to_the_catalogue_reaches_every_language(): void
    {
        $this->insertCatalogProduct(id: 1, name: 'Rose serum');
        foreach (['sa', 'en'] as $language) {
            session()->put('local', $language);
            $this->lists()->cacheInHouseAllProducts();
        }

        $this->insertCatalogProduct(id: 2, name: 'Amber oil');
        cacheRemoveByType(type: 'products');

        foreach (['sa', 'en'] as $language) {
            session()->put('local', $language);
            $this->assertCount(2, $this->lists()->cacheInHouseAllProducts(), $language);
        }
    }

    public function test_an_entry_kept_by_the_release_before_is_not_taken_for_a_list_of_languages(): void
    {
        $this->insertCatalogProduct(id: 1, name: 'Rose serum');
        Cache::put(CACHE_FOR_IN_HOUSE_ALL_PRODUCTS, collect(['kept without a language']), 60);

        $this->assertSame(['Rose serum'], $this->lists()->cacheInHouseAllProducts()->pluck('name')->all());
    }

    /** @return array<string, array{0: string}> the lists that hold a model whose name is read in one language */
    public static function listsWithNames(): array
    {
        $constants = [
            'CACHE_MAIN_CATEGORIES_LIST', 'CACHE_HOME_CATEGORIES_LIST', 'CACHE_PRIORITY_WISE_BRANDS_LIST', 'CACHE_FOR_IN_HOUSE_ALL_PRODUCTS',
            'CACHE_FOR_HOME_PAGE_TOP_VENDORS_LIST', 'CACHE_FOR_HOME_PAGE_MORE_VENDORS_LIST', 'CACHE_FOR_HOME_PAGE_JUST_FOR_YOU_PRODUCT_LIST',
            'CACHE_FOR_RANDOM_SINGLE_PRODUCT', 'CACHE_FOR_MOST_DEMANDED_PRODUCT_ITEM', 'CACHE_FOR_HOME_PAGE_TOP_RATED_PRODUCT_LIST',
            'CACHE_FOR_HOME_PAGE_BEST_SELL_PRODUCT_LIST', 'CACHE_FOR_HOME_PAGE_LATEST_PRODUCT_LIST',
        ];

        return array_combine($constants, array_map(static fn (string $constant): array => [$constant], $constants));
    }

    #[DataProvider('listsWithNames')]
    public function test_every_list_that_holds_names_is_kept_per_language(string $constant): void
    {
        $this->assertMatchesRegularExpression(
            '/ rememberInTheLanguageRead\(key: storefrontCacheKey\(key: ' . $constant . '\),/',
            (string) file_get_contents(app_path('Traits/CacheManagerTrait.php')),
        );
    }

    public function test_the_flash_deal_of_the_shop_is_kept_per_language(): void
    {
        $source = (string) file_get_contents(app_path('Utils/ProductManager.php'));

        $this->assertStringContainsString('return rememberInTheLanguageRead(key: $cacheKey, keptFor: CACHE_FOR_3_HOURS, read: function () use ($id)', $source);
    }
}
