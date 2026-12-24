<?php

namespace Tests\Feature\Catalogue;

use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\ComparesSaudiGoldenAnswers;
use Tests\Support\FillsMissingTables;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;
use Tests\TestCase;

/**
 * Package B14 of report 10 (`docs/gcc/audits/2026-11-12-0115-discovery-01/10-implementation-roadmap.md`): the golden answers of the Saudi
 * store's catalogue, categories and search, "because these paths have no tests" of that kind. The checkout has had its own since M2-01
 * (`SaudiGoldenResponsesTest`); this is the same pack for the questions a customer asks BEFORE there is an order.
 *
 * Each case asks one real route of the customer API, with every GCC switch off, over a small fixed catalogue: two products a customer may
 * buy in one category, one three levels down in another, one withdrawn and one that was never approved. The WHOLE answer is compared with a
 * file recorded beside the checkout's, in `tests/Fixtures/SaudiGolden`, and not only the ids it lists: the other tests of these routes ask
 * which product is answered, and none of them would notice another price, a key the app reads that went away, or a page that came back in
 * another order.
 *
 * The answers live in that directory and not in one of their own because the job `Saudi baseline expectations unchanged` watches it: it
 * refuses a pull request that changes or deletes a golden file already there unless a person said so in its title.
 *
 * What this does NOT claim. The tables are inferred from the code that reads them, like every builder here, so a key only the live schema
 * would add is not in these answers; pictures are absent, because where one is stored is a question of the installation and not of the
 * catalogue; and the website's pages are HTML and are asked by their own tests.
 *
 * To record again (only for a change the owner approved):
 * RECORD_SAUDI_GOLDEN=1 vendor/bin/phpunit tests/Feature/Catalogue/SaudiCatalogueGoldenAnswersTest.php
 */
class SaudiCatalogueGoldenAnswersTest extends TestCase
{
    use BuildsProductCatalog;
    use ComparesSaudiGoldenAnswers;
    use FillsMissingTables;
    use TeachesSqliteTheStringFunctionsOfMysql;

    private const MEDICINES = 10;

    private const PAIN_RELIEF = 11;

    private const TABLETS = 12;

    private const VITAMINS = 20;

    /** Every request carries the page an app asks for and a guest identity, as the app sends them. */
    private const PAGE = ['limit' => 10, 'offset' => 1, 'guest_id' => 7001];

    /** The name as it is stored, and the ordinary spelling a customer types, which matches it only once both are normalised. */
    private const STORED_ARABIC_NAME = 'مصل فيتامين سي للحمايه';

    private const TYPED_ARABIC_NAME = 'للحماية';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->registerMySqlLocate();
        $this->teachSqliteTheStringFunctionsOfMysql();
        StorefrontCatalog::flush();

        $this->createTheCategories();
        $this->createTheProducts();
        $this->describeTheTablets();
        $this->indexEveryProduct();
        // `Helpers::createDefaultShop()` builds the in-house shop when there is none, from settings this world does not carry.
        DB::table('shops')->insert(['id' => 1, 'seller_id' => 0, 'author_type' => 'admin', 'name' => 'The in-house shop', 'slug' => 'the-in-house-shop']);
    }

    private function createTheCategories(): void
    {
        DB::table('brands')->insert(['id' => 1, 'name' => 'Calm', 'slug' => 'calm']);
        DB::table('categories')->insert([
            ['id' => self::MEDICINES, 'name' => 'Medicines', 'slug' => 'medicines', 'parent_id' => 0, 'position' => 0, 'priority' => 1],
            ['id' => self::PAIN_RELIEF, 'name' => 'Pain relief', 'slug' => 'pain-relief', 'parent_id' => self::MEDICINES, 'position' => 1, 'priority' => null],
            ['id' => self::TABLETS, 'name' => 'Tablets', 'slug' => 'tablets', 'parent_id' => self::PAIN_RELIEF, 'position' => 2, 'priority' => null],
            ['id' => self::VITAMINS, 'name' => 'Vitamins', 'slug' => 'vitamins', 'parent_id' => 0, 'position' => 0, 'priority' => 2],
        ]);
    }

    private function createTheProducts(): void
    {
        $this->insertProduct(
            id: 1,
            name: 'Paracetamol tablets',
            category: self::MEDICINES,
            subCategory: self::PAIN_RELIEF,
            subSubCategory: self::TABLETS,
            extra: [
                'brand_id' => 1,
                'unit_price' => 12.5,
                'discount' => 10,
                'discount_type' => 'percent',
                'current_stock' => 40,
                'created_at' => '2026-01-01 10:00:00',
            ],
        );
        $this->insertProduct(
            id: 2,
            name: 'Vitamin C serum',
            category: self::VITAMINS,
            subCategory: null,
            extra: ['unit_price' => 45.75, 'discount' => 5, 'discount_type' => 'flat', 'created_at' => '2026-01-02 10:00:00'],
        );
        $this->insertProduct(
            id: 3,
            name: 'Vitamin D drops',
            category: self::VITAMINS,
            subCategory: null,
            extra: ['unit_price' => 30, 'current_stock' => 0, 'created_at' => '2026-01-03 10:00:00'],
        );
        $this->insertProduct(id: 4, name: 'Vitamin withdrawn', status: 0, category: self::VITAMINS, subCategory: null);
        $this->insertProduct(id: 5, name: 'Vitamin awaiting approval', requestStatus: 0, category: self::VITAMINS, subCategory: null);
        DB::table('translations')->where('translationable_id', 2)->update(['value' => self::STORED_ARABIC_NAME]);
    }

    /** One product with a little of everything the answer decodes: a choice of strengths, their prices, a tag and a review. */
    private function describeTheTablets(): void
    {
        DB::table('products')->where('id', 1)->update([
            'details' => '<p>For pain and fever.</p>',
            'unit' => 'pc',
            'attributes' => json_encode(['1']),
            'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Strength', 'options' => ['500 mg', '1000 mg']]]),
            'variation' => json_encode([
                ['type' => '500mg', 'price' => 12.5, 'sku' => 'PAR-500', 'qty' => 25],
                ['type' => '1000mg', 'price' => 18.75, 'sku' => 'PAR-1000', 'qty' => 15],
            ]),
        ]);
        DB::table('tags')->insert(['id' => 1, 'tag' => 'fever']);
        DB::table('product_tag')->insert(['product_id' => 1, 'tag_id' => 1]);
        DB::table('users')->insert(['id' => 1, 'name' => 'Golden Reader', 'f_name' => 'Golden', 'l_name' => 'Reader']);
        DB::table('reviews')->insert([
            'id' => 1,
            'product_id' => 1,
            'customer_id' => 1,
            'rating' => 4,
            'comment' => 'It worked.',
            'created_at' => '2026-01-04 10:00:00',
        ]);
    }

    /** @param array<string, mixed> $query */
    private function ask(string $route, array $query = self::PAGE): TestResponse
    {
        return $this->fillMissingTables(fn (): TestResponse => $this->getJson("/api/v1/{$route}?" . http_build_query($query)));
    }

    private function assertAnswerIsGolden(string $name, TestResponse $response): void
    {
        $this->assertMatchesGolden('catalogue_' . $name, ['status' => $response->status(), 'body' => $response->json()]);
    }

    // ---- the catalogue ---------------------------------------------------------------------------------------------------------------

    public function test_the_newest_products_the_app_lists(): void
    {
        $this->assertAnswerIsGolden('latest', $this->ask('products/latest'));
    }

    public function test_the_product_the_app_opens(): void
    {
        $this->assertAnswerIsGolden('product_details', $this->ask('products/details/product-1'));
    }

    public function test_a_product_a_customer_may_not_buy_opens_as_nothing(): void
    {
        foreach (['product-4', 'product-5'] as $slug) {
            $answer = $this->ask("products/details/{$slug}");

            $said = [$answer->status(), $answer->json()];
            $this->assertSame([200, []], $said, "{$slug} is withdrawn or was never approved, and its page answered with something");
        }
    }

    // ---- the categories --------------------------------------------------------------------------------------------------------------

    public function test_the_category_tree_with_what_each_level_holds(): void
    {
        $this->assertAnswerIsGolden('categories', $this->ask('categories'));
    }

    public function test_the_products_of_one_category(): void
    {
        $this->assertAnswerIsGolden('category_products', $this->ask('categories/products/' . self::VITAMINS));
    }

    public function test_the_products_of_a_category_three_levels_down(): void
    {
        $this->assertAnswerIsGolden('category_products_of_the_third_level', $this->ask('categories/products/' . self::TABLETS));
    }

    // ---- the search ------------------------------------------------------------------------------------------------------------------

    public function test_a_search_by_a_word_of_the_name(): void
    {
        $this->assertAnswerIsGolden('search', $this->ask('products/search', ['name' => 'Vitamin'] + self::PAGE));
    }

    /** The spelling a customer types is not the one stored, so only the last of the search's three attempts finds it. */
    public function test_a_search_in_the_arabic_spelling_a_customer_types(): void
    {
        $this->assertAnswerIsGolden('search_arabic', $this->ask('products/search', ['name' => self::TYPED_ARABIC_NAME] + self::PAGE));
    }

    public function test_a_search_that_finds_nothing(): void
    {
        $this->assertAnswerIsGolden('search_without_a_result', $this->ask('products/search', ['name' => 'umbrella'] + self::PAGE));
    }

    public function test_the_names_suggested_while_a_customer_types(): void
    {
        $this->assertAnswerIsGolden('suggestions', $this->ask('products/suggestion-product', ['name' => 'Vitamin'] + self::PAGE));
    }

    public function test_the_list_filtered_by_category_and_price_and_sorted_by_price(): void
    {
        $response = $this->fillMissingTables(fn (): TestResponse => $this->postJson('/api/v1/products/filter', [
            'category' => json_encode([self::VITAMINS]),
            'brand' => '[]',
            'price_min' => 20,
            'price_max' => 100,
            'sort_by' => 'low-high',
        ] + self::PAGE));

        $this->assertAnswerIsGolden('filter', $response);
    }
}
