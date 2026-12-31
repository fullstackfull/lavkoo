<?php

namespace Tests\Feature\Catalogue;

use App\Models\Brand;
use App\Models\Product;
use App\Repositories\ProductRepository;
use App\Repositories\TranslationRepository;
use App\Services\Search\EqualWords;
use App\Services\Search\NearWords;
use App\Services\Search\ProductSearchIndexer;
use App\Services\Search\ProductSearchService;
use App\Services\Theme\ActionResolver;
use App\Services\Theme\LinkComposer;
use App\Utils\ProductManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\FillsMissingTables;
use Tests\TestCase;

/** A search asks one service, wherever the words are typed: what it finds, how many that is and in what order is the same on the website and in the app. */
class TheSameWordsFindTheSameProductsTest extends TestCase
{
    use BuildsProductCatalog;
    use FillsMissingTables;

    private const HALCYRA = 1;

    private const NOVA = 2;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->buildCatalogTables();
        (require database_path('migrations/2027_05_05_100000_let_a_search_ask_for_more_than_the_name.php'))->up();
        DB::table('brands')->insert([['id' => self::HALCYRA, 'name' => 'Halcyra', 'status' => 1], ['id' => self::NOVA, 'name' => 'Nova', 'status' => 1]]);
        DB::table('categories')->insert(['id' => self::CATEGORY, 'name' => 'Skincare', 'parent_id' => 0, 'position' => 0]);
        $this->said(type: Brand::class, id: self::HALCYRA, key: 'name', value: 'هالسيرا');
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Money', 'symbol' => 'M', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => '1']);
        DB::table('shops')->insert(['id' => 1, 'seller_id' => 0, 'author_type' => 'admin', 'name' => 'The shop', 'slug' => 'the-shop']);

        for ($id = 1; $id <= 7; $id++) {
            $this->goods(id: $id, name: "Serum number $id", arabic: "سيروم أساسي $id", brand: $id % 2 ? self::HALCYRA : self::NOVA, price: 80 - $id * 10);
        }
        $this->goods(id: 8, name: 'Sun shield', arabic: 'حمايه من الشمس للأطفال', brand: self::NOVA, price: 5, extra: ['code' => 'LK00079', 'details' => '<p>Rich in zinc</p><p>oxide</p>']);
        $this->said(type: Product::class, id: 8, key: 'description', value: '<b>مرهم الزنك</b>');
        DB::table('tags')->insert(['id' => 1, 'tag' => 'organic']);
        DB::table('product_tag')->insert(['product_id' => 8, 'tag_id' => 1]);
        $this->indexEveryProduct();
    }

    private function goods(int $id, string $name, string $arabic, int $brand, float $price, array $extra = []): void
    {
        $this->insertProduct(id: $id, name: $name, subCategory: null, extra: ['brand_id' => $brand, 'unit_price' => $price] + $extra);
        DB::table('translations')->where(['translationable_type' => Product::class, 'translationable_id' => $id])->update(['value' => $arabic]);
    }

    private function said(string $type, int $id, string $key, string $value): void
    {
        DB::table('translations')->insert(['translationable_type' => $type, 'translationable_id' => $id, 'locale' => 'ar', 'key' => $key, 'value' => $value]);
    }

    private function set(string $setting, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => $value]);
        Cache::flush();
        $this->app->forgetInstance(EqualWords::class);
    }

    /** @return list<int> */
    private function found(string $words): array
    {
        return app(ProductSearchService::class)->found($words);
    }

    /** What the app sends, in the language it is used in. */
    private function inTheApp(string $words, array $with = [], string $language = 'ar'): array
    {
        return $this->fillMissingTables(fn () => $this->postJson('/api/v1/products/filter', $with + [
            'search' => base64_encode($words), 'limit' => 3, 'offset' => 1, 'category' => '[]', 'brand' => '[]', 'product_type' => 'all', 'guest_id' => 1,
        ], ['lang' => $language]))->assertOk()->json();
    }

    /** @return list<int> */
    private function onTheWebsite(string $words, array $with = []): array
    {
        return ProductManager::getProductListData(request: Request::create('/products', 'GET', $with + ['name' => $words, 'data_from' => 'search']))->pluck('id')->map(intval(...))->values()->all();
    }

    public static function words(): array
    {
        return [
            'the name' => ['serum', [1, 2, 3, 4, 5, 6, 7]],
            'the name in Arabic, with the article' => ['السيروم', [1, 2, 3, 4, 5, 6, 7]],
            'another way to write the hamza' => ['اساسي', [1, 2, 3, 4, 5, 6, 7]],
            'the other way to end the word' => ['حماية', [8]],
            'a word the product writes with its article and a letter before it' => ['أطفال', [8]],
            'a letter missing' => ['سيرم', [1, 2, 3, 4, 5, 6, 7]],
            'a letter too many' => ['serrum', [1, 2, 3, 4, 5, 6, 7]],
            'two letters that changed places' => ['seurm', [1, 2, 3, 4, 5, 6, 7]],
            'the brand' => ['Halcyra', [1, 3, 5, 7]],
            'the brand in Arabic beside a word in English' => ['serum هالسيرا', [1, 3, 5, 7]],
            'the category' => ['skincare', [1, 2, 3, 4, 5, 6, 7, 8]],
            'a tag' => ['organic', [8]],
            'the code' => ['lk00079', [8]],
            'the description in Arabic' => ['زنك', [8]],
            'two paragraphs are not one word' => ['zinc oxide', [8]],
            'nothing' => ['umbrella', []],
            'the neighbour of a code is another product' => ['LK00078', []],
        ];
    }

    #[DataProvider('words')]
    public function test_the_website_and_the_app_find_the_same(string $words, array $products): void
    {
        $this->assertSame($products, $this->onTheWebsite($words));
        foreach (['ar', 'en'] as $language) {
            $answer = $this->inTheApp($words, ['limit' => 20], $language);
            $this->assertSame($products, array_column($answer['products'], 'id'), $language);
            $this->assertSame(count($products), $answer['total_size'], $language);
        }
        $this->assertSame($products, collect(ProductManager::getSearchProductsForWeb($words, 'all', 20)['products'])->pluck('id')->all(), 'the list under the search box');
    }

    public function test_the_pages_go_on_and_the_total_is_that_of_all(): void
    {
        $pages = array_map(fn (int $page): array => $this->inTheApp('serum', ['offset' => $page]), [1, 2, 3, 4]);

        $this->assertSame([7, 7, 7, 7], array_column($pages, 'total_size'));
        $this->assertSame([[1, 2, 3], [4, 5, 6], [7], []], array_map(static fn (array $page): array => array_column($page['products'], 'id'), $pages));
        $this->assertEquals([10, 70], [$pages[0]['min_price'], $pages[0]['max_price']], 'the prices are those of everything found, not of the page');
    }

    public function test_brand_price_and_order_hold_for_everything_that_was_found(): void
    {
        $ofTheBrand = $this->inTheApp('serum', ['brand' => json_encode([self::NOVA])]);
        $this->assertSame([3, [2, 4, 6]], [$ofTheBrand['total_size'], array_column($ofTheBrand['products'], 'id')]);

        $this->assertSame([7, 6, 5], array_column($this->inTheApp('serum', ['sort_by' => 'low-high'])['products'], 'id'), 'the cheapest of all, not of the first page');
        $this->assertSame([1, 2, 3], array_column($this->inTheApp('serum', ['sort_by' => 'high-low'])['products'], 'id'));

        $this->assertSame([5, 6, 7], array_column($this->inTheApp('serum', ['price_max' => 30])['products'], 'id'), 'one end of the range is enough');
        $this->assertSame(2, $this->inTheApp('serum', ['price_min' => 55])['total_size']);
    }

    public function test_a_name_goes_before_a_description(): void
    {
        $this->goods(id: 9, name: 'Mask', arabic: 'قناع', brand: self::NOVA, price: 9, extra: ['details' => 'Good before any serum']);
        $this->goods(id: 10, name: 'Night serum', arabic: 'ليلي', brand: self::NOVA, price: 9);
        $this->goods(id: 11, name: 'Serum', arabic: 'المصل', brand: self::NOVA, price: 9);
        $this->indexEveryProduct();

        $this->assertSame([11, 1, 2, 3, 4, 5, 6, 7, 10, 9], $this->onTheWebsite('serum'));
    }

    public function test_the_shop_can_ask_for_the_exact_word_only(): void
    {
        $this->set(setting: NearWords::SETTING, value: '0');
        $this->assertSame([], $this->found('serrum'));
        $this->assertSame([], $this->found('سيرم'));
    }

    public function test_the_shop_says_which_words_are_the_same(): void
    {
        $this->assertSame([], $this->found('elixir'));
        $this->assertSame([], $this->found('beach cream'));

        $this->set(setting: EqualWords::SETTING, value: "elixir = serum = المصل\nbeach cream = حماية من الشمس\nalone\n= =");
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $this->found('elixir'));
        $this->assertSame([1, 3, 5, 7], $this->found('Halcyra مصل'));
        $this->assertSame([8], $this->found('beach cream'));
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $this->found('serum'), 'a word goes on finding itself');
    }

    public function test_some_of_the_words_are_enough_where_all_of_them_find_nothing(): void
    {
        $this->assertSame([1, 3, 5, 7, 2, 4, 6], $this->found('halcyra serum unicorn'));
    }

    public function test_a_product_the_index_does_not_know_is_found_all_the_same(): void
    {
        $this->goods(id: 12, name: 'Fresh serum', arabic: 'سيروم جديد', brand: self::NOVA, price: 9);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 12], $this->found('serum'));

        Schema::drop('product_search_index');
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 12], $this->found('serum'), 'and so is every product without an index');
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], $this->found('سيروم أساسي'));
        $this->assertSame([8], $this->found('organic'));
    }

    public function test_what_is_written_after_the_product_is_found_as_well(): void
    {
        app(TranslationRepository::class)->update(request: new Request(['lang' => ['ar'], 'name' => ['ماسك الورد']]), model: 'App\Models\Product', id: 1);
        $this->assertSame([1], $this->found('ماسك'));

        app(TranslationRepository::class)->updateData(model: Brand::class, id: (string) self::NOVA, lang: 'ar', key: 'name', value: 'نوفا');
        $this->assertSame([2, 4, 6, 8], $this->found('نوفا'));

        Brand::query()->find(self::NOVA)->update(['name' => 'Supernova']);
        $this->assertSame([2, 4, 6, 8], $this->found('Supernova'));
    }

    public function test_an_import_is_found_in_every_spelling(): void
    {
        $row = (array) DB::table('products')->where('id', 1)->first();
        unset($row['id']);
        $ids = app(ProductRepository::class)->addArrayAndGetIds([['name' => 'كريم أساس مضيء', 'slug' => 'imported'] + $row]);

        $this->assertSame($ids, DB::table('product_search_index')->where('name_normalized', 'كريم اساس مضي')->pluck('product_id')->map(intval(...))->all());
        $this->assertSame($ids, $this->found('الكريم'));
    }

    public function test_a_save_that_changes_no_word_leaves_the_rows(): void
    {
        $rows = static fn (): array => DB::table('product_search_index')->orderBy('id')->pluck('id')->all();
        $before = $rows();
        Product::query()->find(1)->update(['unit_price' => 3]);
        $this->assertSame($before, $rows());

        Product::query()->find(1)->update(['name' => 'Tonic']);
        $this->assertNotSame($before, $rows());
        $this->assertSame([1], $this->found('tonic'));
        $this->assertSame(count($before), app(ProductSearchIndexer::class)->rebuild() * 2, 'two languages of each');
    }

    public function test_a_link_to_a_search_opens_the_page_of_its_results(): void
    {
        $link = app(LinkComposer::class)->compose('search', 'الصبار & serum');
        $this->assertSame('/products', parse_url($link, PHP_URL_PATH));
        parse_str(parse_url($link, PHP_URL_QUERY), $query);
        $this->assertSame(['name' => 'الصبار & serum', 'data_from' => 'search'], $query);

        foreach ([$link, '/searched-products?' . http_build_query(['name' => 'الصبار & serum'])] as $stored) {
            $action = app(ActionResolver::class)->resolve($stored);
            $this->assertSame([ActionResolver::SEARCH, 'الصبار & serum'], [$action['type'], $action['query']], 'the app reads both');
        }

        Schema::create('guest_users', static function (Blueprint $table): void {
            $table->id();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
        $this->fillMissingTables(fn () => $this->withoutExceptionHandling()->get('/searched-products?name=serum', ['Sec-Fetch-Mode' => 'navigate']))
            ->assertRedirect(route('products', ['name' => 'serum', 'data_from' => 'search']));

        $chips = view('theme-sections.types.trending_searches', ['s' => ['style' => 'chips'], 'searchTerms' => collect([(object) ['term' => 'serum', 'searches' => 3]]), 'section' => null])->render();
        $this->assertStringContainsString(e(route('products', ['name' => 'serum', 'data_from' => 'search'])), $chips);
        $this->assertCount(7, ProductManager::getProductListData(request: Request::create('/products', 'GET', ['search' => 'serum'])), 'and so does the address these links had before');
    }
}
