<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\Vendor\Product\ProductController as VendorProductController;
use App\Models\Seller;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * A seller who follows a stale link to one of their products is told the product is not there, as an operator already was.
 *
 * The last row of `docs/gcc/tools/which_refusals_one_side_makes_alone.php` for this pair: `Product/ProductController::getView`,
 * `product_not_found` on the admin's side only. BOTH sides did refuse a product that is not there, so the row was never about the
 * refusal -- it was about the WORDS.
 *
 *   - `Admin/Product/ProductController::getView` showed `product_not_found` and sent the operator to the in-house list.
 *   - `Vendor/Product/ProductController::getView` returned a bare `redirect()->route('vendor.products.list')` with no message of any
 *     kind. A seller following a bookmark to a product they have since deleted, or a link from an old e-mail, landed back on their own
 *     product list with nothing at all to say why -- and the same silence answered a seller who asked for a product that is someone
 *     else's, because the lookup is scoped to `user_id` and `added_by`, so another seller's product is "not there" to them.
 *
 * The refusal stays where it was rather than moving to the top as the admin's is, for the reason the method now states: the seller's
 * lookup is the SCOPED one, its eager loads depend on the tax read above it, and the one lookup that could be asked first --
 * `getFirstWhereActive` -- also requires `status`, so refusing on that would stop a seller opening their own INACTIVE product. That page
 * renders on purpose, without the way to the website that the counter shows only for a product customers can open, and
 * `test_a_sellers_own_inactive_product_is_still_served()` holds it so the refusal cannot creep up there later.
 *
 * Same family as the fifteen admin actions of `8cb4c881`, card #175 ("refuses nothing and says nothing") and card #207 ("declares two
 * refusals it never applies"). Nothing in `resources/lang` moved: `product_not_found` already has text in all seven locales, and this
 * controller already said it at six other product reads.
 */
class BothProductViewsSayAProductIsNotThereTest extends TestCase
{
    use BuildsProductCatalog;
    use BuildsTaxModuleWorld;
    use RestoresLanguageFiles;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const NO_SUCH_ID = 7707;

    private const THE_SELLER = 9;

    private const THEIR_PRODUCT = 5;

    private const THEIR_INACTIVE_PRODUCT = 6;

    private const ANOTHER_SELLERS_PRODUCT = 7;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        // The seller's half reads the tax setup BEFORE it refuses, because the lookup it refuses on is the scoped one and its eager loads
        // depend on that read. The admin's half refuses first and so never needs these tables -- which is exactly the asymmetry this test
        // exists for, and the reason it is named here rather than designed away.
        $this->createTaxModuleTables();
        $this->seedCatalog();
        // The page shows what the product sold day by day, out of the orders.
        $this->teachSqliteTheDateFunctionsOfMysql();
        Schema::hasTable('orders') || Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        // No page size is set here on purpose. The reviews list at the foot of this page used to be handed
        // `getWebConfig(name: 'pagination_limit')` raw against a `string|int $dataLimit`, so an installation with no such row answered
        // this page with a TypeError and a size had to be stored before these cases could measure anything. Card #286 gave that setting
        // one owner, which answers `PagedList::DEFAULT_DATA_LIMIT` where the row is absent, so the page now serves without it -- and
        // these cases run on the installation that used to break, which is the harder one. Measured 2026-12-14: green without the row.
        $this->insertProduct(id: self::THEIR_INACTIVE_PRODUCT, name: 'Their own, off sale', status: 0, userId: self::THE_SELLER, addedBy: 'seller');
        $this->insertProduct(id: self::ANOTHER_SELLERS_PRODUCT, name: 'Somebody else\'s lamp', userId: 31, addedBy: 'seller');
        DB::table('sellers')->insert(['id' => 31, 'status' => 'approved']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<int, array{type: string, message: string}> */
    private function toasts(): array
    {
        return array_map(
            static fn (array $message): array => ['type' => $message['type'], 'message' => $message['message']],
            session('laravel-toaster-magic::messages', []),
        );
    }

    private function refusal(): string
    {
        return translate('product_not_found') . '!';
    }

    private function asTheSeller(): VendorProductController
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::THE_SELLER, 'f_name' => 'Vendor']), 'seller');

        return app(VendorProductController::class);
    }

    public function test_the_sellers_view_of_a_product_that_is_not_there_says_so(): void
    {
        $response = $this->asTheSeller()->getView(self::NO_SUCH_ID);

        $this->assertTrue($response->isRedirect(), 'the seller is not sent anywhere, so the view was rendered over nothing');
        $this->assertSame(
            [['type' => 'error', 'message' => $this->refusal()]],
            $this->toasts(),
            'the seller lands on their product list with nothing to say why',
        );
    }

    /** The twin, pinned beside it: the two panels answer a product that is not there with the same sentence. */
    public function test_the_operators_view_of_a_product_that_is_not_there_says_the_same(): void
    {
        $response = app(AdminProductController::class)->getView('in_house', self::NO_SUCH_ID);

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => $this->refusal()]], $this->toasts());
    }

    /**
     * Another seller's product is not theirs to open, and now it says so too.
     *
     * The lookup was always scoped -- `user_id` and `added_by` are both in it, so this was never a leak -- but the silence meant a seller
     * could not tell a product they are not allowed to see from one that no longer exists. Both now read the same, which is the answer a
     * scoped read should give: as far as this seller is concerned the product is not there.
     */
    public function test_a_product_belonging_to_another_seller_is_refused_with_the_same_sentence(): void
    {
        $response = $this->asTheSeller()->getView(self::ANOTHER_SELLERS_PRODUCT);

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => $this->refusal()]], $this->toasts());
    }

    /** And a product that IS the seller's own is still served, so none of this is a blanket refusal. */
    public function test_a_sellers_own_product_is_still_served(): void
    {
        $response = $this->asTheSeller()->getView(self::THEIR_PRODUCT);

        $this->assertInstanceOf(ViewContract::class, $response, 'a seller can no longer open their own product');
        $this->assertSame([], $this->toasts(), 'opening a product that is there says a product is not there');
    }

    /**
     * Including one of their own that is off sale, which is why the refusal is not moved above the tax read.
     *
     * `getFirstWhereActive` requires `status`, so an inactive product of the seller's own comes back null from THAT lookup while the
     * scoped lookup below still finds it. The page is meant to render: the view guards the unavailable block with
     * `@if ($productActive && $isActive)`. Refusing on `$productActive` would take a seller's own off-sale product away from them.
     */
    public function test_a_sellers_own_inactive_product_is_still_served(): void
    {
        $response = $this->asTheSeller()->getView(self::THEIR_INACTIVE_PRODUCT);

        $this->assertInstanceOf(ViewContract::class, $response, 'a seller can no longer open their own product while it is off sale');
        $this->assertNull($response->getData()['productActive'], 'the fixture no longer reproduces the inactive case this pins');
        $this->assertSame([], $this->toasts());
    }

    /** Both halves say it in the one place each of them refuses, and neither says it twice. */
    public function test_neither_panel_says_it_more_than_once_in_the_action(): void
    {
        foreach (['Admin', 'Vendor'] as $panel) {
            $source = (string) file_get_contents(base_path("app/Http/Controllers/{$panel}/Product/ProductController.php"));
            $action = substr($source, strpos($source, 'public function getView('));
            $action = substr($action, 0, strpos($action, 'public function ', 1));

            $this->assertSame(
                1,
                substr_count($action, "translate('product_not_found')"),
                "{$panel}/Product/ProductController::getView does not name the refusal exactly once",
            );
        }
    }
}
