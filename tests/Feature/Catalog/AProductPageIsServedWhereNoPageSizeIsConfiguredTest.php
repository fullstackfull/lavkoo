<?php

namespace Tests\Feature\Catalog;

use App\Enums\PagedList;
use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\Vendor\Product\ProductController as VendorProductController;
use App\Models\Seller;
use App\Utils\Helpers;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * Both panels serve a product page on a shop that has never configured a page size, and both answer the same size.
 *
 * `pagination_limit` is a `business_settings` row nothing seeds: it exists only once an operator opens Business Settings and
 * saves that page. Until then `getWebConfig(name: 'pagination_limit')` returns NULL, and `ReviewRepository::getListWhere()`
 * declares `int|string $dataLimit`, which is not nullable -- so the reviews list at the foot of the product page was a
 * TypeError, and the page a 500. Both halves carried the line, three lines apart in methods that are otherwise each other's
 * twin: `Admin/Product/ProductController::getView` and `Vendor/Product/ProductController::getView`.
 *
 * Card #245 met this on three seller API lists and built `PagedList::sizeOrTheShopsDefault()` for it; the census it never
 * took found 68 more sites, of which these two are the pair a person is likeliest to meet. {@see
 * \Tests\Unit\Architecture\EveryPageSizeComesFromTheOneOwnerTest} holds that census and the four shapes it covers. This test
 * holds the behaviour: the page is served, and the figure it is served with is the one the application declares everywhere
 * else.
 *
 * The fixture deletes the row rather than merely not writing it, so the absence is deliberate and survives a fixture that
 * starts seeding the setting later. `Cache::flush()` follows every change because `getWebConfig()` reads
 * `business_settings` through a whole-table cache that outlives a write.
 */
class AProductPageIsServedWhereNoPageSizeIsConfiguredTest extends TestCase
{
    use BuildsProductCatalog;
    use BuildsTaxModuleWorld;
    use RestoresLanguageFiles;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const THE_SELLER = 9;

    private const THEIR_PRODUCT = 5;

    /** What `app/Utils/constant.php` declares, and what 243 repository methods already name as their own parameter default. */
    private const THE_APPLICATIONS_OWN_DEFAULT = 25;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->createTaxModuleTables();
        $this->seedCatalog();
        // The file of a product says what it sold in the last month.
        Schema::dropIfExists('orders');
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('pending');
            $table->timestamps();
        });
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->withPageSize(null);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @param string|null $value The figure an operator has saved, or null for a shop that has never saved the page. */
    private function withPageSize(?string $value): void
    {
        DB::table('business_settings')->where('type', 'pagination_limit')->delete();

        if ($value !== null) {
            DB::table('business_settings')->insert(['type' => 'pagination_limit', 'value' => $value]);
        }

        Cache::flush();
    }

    private function asTheSeller(): VendorProductController
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::THE_SELLER, 'f_name' => 'Vendor']), 'seller');

        return app(VendorProductController::class);
    }

    private function sizeOfTheProductsOn(ViewContract $page): int
    {
        $products = $page->getData()['products'];

        $this->assertInstanceOf(LengthAwarePaginator::class, $products, 'the product list is no longer a page, so its size proves nothing');

        return $products->perPage();
    }

    private function sizeOfTheReviewsOn(ViewContract $page): int
    {
        $reviews = $page->getData()['reviews'];

        $this->assertInstanceOf(LengthAwarePaginator::class, $reviews, 'the reviews list is no longer a page, so its size proves nothing');

        return $reviews->perPage();
    }

    public function test_the_sellers_product_view_is_served_where_the_shop_has_configured_no_page_size(): void
    {
        $response = $this->asTheSeller()->getView(self::THEIR_PRODUCT);

        $this->assertInstanceOf(ViewContract::class, $response, 'a seller cannot open their own product on a shop with no page size saved');
        $this->assertSame(self::THE_APPLICATIONS_OWN_DEFAULT, $this->sizeOfTheReviewsOn($response));
    }

    /** The twin, pinned beside it: the operator's half carried the identical line. */
    public function test_the_operators_product_view_is_served_the_same_way(): void
    {
        $response = app(AdminProductController::class)->getView('in_house', self::THEIR_PRODUCT);

        $this->assertInstanceOf(ViewContract::class, $response, 'an operator cannot open a product on a shop with no page size saved');
        $this->assertSame(self::THE_APPLICATIONS_OWN_DEFAULT, $this->sizeOfTheReviewsOn($response));
    }

    /** And a shop that HAS saved a size is still paged by it, on both halves: the fallback did not become the answer. */
    public function test_the_size_the_shop_saved_is_the_size_the_page_holds(): void
    {
        $this->withPageSize('7');

        $this->assertSame(7, $this->sizeOfTheReviewsOn($this->asTheSeller()->getView(self::THEIR_PRODUCT)));
        $this->assertSame(7, $this->sizeOfTheReviewsOn(app(AdminProductController::class)->getView('in_house', self::THEIR_PRODUCT)));
    }

    /**
     * A size of zero is the same answer as no size at all, because a page of no rows is not a page.
     *
     * `BusinessSettingRequest` refuses anything below 5, so an operator cannot save this through the form; a row written by
     * hand, by an older version of that form, or by an import still can.
     */
    public function test_a_saved_size_of_zero_is_the_same_answer_as_none_at_all(): void
    {
        $this->withPageSize('0');

        $this->assertSame(self::THE_APPLICATIONS_OWN_DEFAULT, $this->sizeOfTheReviewsOn($this->asTheSeller()->getView(self::THEIR_PRODUCT)));
    }

    /**
     * The reports' own helper answers the same figure, now that it asks the owner instead of querying the table itself.
     *
     * Twelve `->paginate(Helpers::pagination_limit())` calls ask by this name. Its old body read `business_settings` and
     * fell back to a 25 of its own -- the right answer by a second route, which is how the application came to hold three
     * answers to one question.
     */
    public function test_the_reports_page_size_helper_answers_the_same_figure(): void
    {
        $this->assertSame(self::THE_APPLICATIONS_OWN_DEFAULT, Helpers::pagination_limit());

        $this->withPageSize('7');

        $this->assertSame(7, Helpers::pagination_limit());
    }

    /**
     * The LIST behind each of those views, which named the setting a second way and so were never moved with them.
     *
     * Both halves wrote it as `getWebConfig(name: WebConfigKey::PAGINATION_LIMIT)` -- the class constant rather than the
     * quoted literal -- and {@see \Tests\Unit\Architecture\EveryPageSizeComesFromTheOneOwnerTest} matched the first
     * argument only as a literal, so its census read as green while these and thirty-six other reads stood.
     *
     * The two halves then failed differently, which is why both are driven here rather than only the one that broke:
     *
     * | half | what the absent setting did |
     * | --- | --- |
     * | `Vendor/Product/ProductController::index` | `TypeError: ProductRepository::getWebListWithScope(): Argument #11
     *   ($dataLimit) must be of type string|int, null given`, measured by reverting this file -- the seller's own product
     *   list was a 500 on a shop that had never saved the page |
     * | `Admin/Product/ProductController::index` | answered 25, because it read the setting TWICE inside a ternary of its
     *   own -- `getWebConfig(...) ? getWebConfig(...) : 25` -- so the operator's half was never broken. What it held was a
     *   third copy of the floor, beside `DEFAULT_DATA_LIMIT` and beside the owner, which is the state `Helpers::
     *   pagination_limit()` was taken out of in round 20 |
     *
     * So the first case below reddens on the seller's half alone, and the second pins both: a shop that HAS saved a size is
     * still paged by it, which is what a hand-written floor can quietly stop being true.
     */
    public function test_both_product_lists_are_served_where_the_shop_has_configured_no_page_size(): void
    {
        $operators = app(AdminProductController::class)->index(new Request(), 'in_house');
        $sellers = $this->asTheSeller()->index(new Request());

        $this->assertInstanceOf(ViewContract::class, $operators, 'an operator cannot open the product list on a shop with no page size saved');
        $this->assertInstanceOf(ViewContract::class, $sellers, 'a seller cannot open their product list on a shop with no page size saved');
        $this->assertSame(self::THE_APPLICATIONS_OWN_DEFAULT, $this->sizeOfTheProductsOn($operators));
        $this->assertSame(self::THE_APPLICATIONS_OWN_DEFAULT, $this->sizeOfTheProductsOn($sellers));
    }

    /** And a shop that HAS saved a size pages both lists by it, so the fallback has not become the answer there either. */
    public function test_the_size_the_shop_saved_is_the_size_both_product_lists_hold(): void
    {
        $this->withPageSize('7');

        $this->assertSame(7, $this->sizeOfTheProductsOn(app(AdminProductController::class)->index(new Request(), 'in_house')));
        $this->assertSame(7, $this->sizeOfTheProductsOn($this->asTheSeller()->index(new Request())));
    }

    /** The owner, asked directly, with and without a size of the caller's own. */
    public function test_the_owner_answers_the_applications_own_default_and_prefers_what_a_caller_names(): void
    {
        $this->assertSame(self::THE_APPLICATIONS_OWN_DEFAULT, PagedList::sizeOrTheShopsDefault());
        $this->assertSame(self::THE_APPLICATIONS_OWN_DEFAULT, DEFAULT_DATA_LIMIT, 'the constant this falls back to has moved');
        $this->assertSame(40, PagedList::sizeOrTheShopsDefault(asked: '40'), 'a size the caller named is no longer preferred');

        $this->withPageSize('7');

        $this->assertSame(7, PagedList::sizeOrTheShopsDefault());
        $this->assertSame(40, PagedList::sizeOrTheShopsDefault(asked: '40'));
    }
}
