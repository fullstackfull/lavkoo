<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\RestAPI\v3\seller\ProductController as SellerProductControllerV3;
use App\Http\Controllers\Vendor\Product\ProductController as VendorProductController;
use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * One product, two markets, one shelf written: the other market's row is not touched -- driven through the doors an operator and a
 * seller app actually post to, not through a model the test saves itself.
 *
 * This is the behavioural half of the catalogue criterion that every price and stock writer "changes only the row it names"
 * (`docs/gcc/tracker/axis-b-catalogue-and-products.md:52`). That row has had a STRUCTURAL guard since
 * `OnePriceWriteTouchesOneRowTest` surveyed the application: twenty statements write `unit_price`, `discount`, `discount_type` or
 * `current_stock`, eighteen of them keyed by a row and the two exceptions a digital-stock sentinel that moves no money. A structural
 * guard survives mutation and is real evidence, but it reads source rather than driving it, so the criterion's own note asked for
 * "a SUCCESSFUL write, not a refusal, against a world holding TWO COPIES OF ONE PRODUCT in two markets".
 *
 * `StorefrontCatalogTest::test_repricing_one_markets_copy_writes_nothing_on_another_markets` already builds that world and already
 * asserts the whole row of two other markets byte-identical -- but it writes through `$product->save()` on a model it loaded itself.
 * That covers seller API v2's shape, which is a model instance, and nothing else. What is driven here is the other two shapes, each at
 * the door a request arrives at:
 *
 *     admin panel          `updateQuantity`          -> ProductRepository::updateByParams(params: ['id' => ...])
 *     vendor panel         `updateQuantity`          -> the same repository call, from the seller's own screen
 *     seller API v3        `updateProductQuantity`   -> the same, after `productOfThisShop` has proved ownership
 *     seller API v3        `updateRestockQuantity`   -> the same, from the restock screen
 *
 * The world is deliberately the cheapest one in which the question can be asked: `BuildsProductCatalog`, the catalogue the four stock
 * doors are already driven against in `AShelfFigureIsAWholeNumberOfUnitsTest`, with the REAL storefront-country migration run over it
 * and one more row inserted -- the same product, the same seller, a second market. Two markets is enough; a third would ask the same
 * question again.
 *
 * What a leak would look like, and why reading the code is not enough to rule it out: the repository call names an id, but between the
 * controller and the column sit a repository, a model with casts, a `variation` column written as json, an observer and the restock
 * helper that reads the row twice. Any one of them could widen a WHERE clause or write a sibling row, and none of that is visible in
 * the statement the structural scan reads. So each case here snapshots the OTHER market's whole row, drives a write that really moves
 * the named row, and compares every column of the snapshot afterwards -- including the ones no stock screen is supposed to touch.
 *
 * What this does NOT do, stated so the criterion is not read as closed: `unit_price` through the admin product FORM is still not
 * driven. The form posts forty-odd fields through `ProductUpdateRequest`, which takes a repository in its constructor, and a
 * successful pass through it is a world of its own. So the criterion's word "every" is not earned here either; what moves is that
 * three of the five writers it names now have a behavioural proof at their own door instead of a structural one alone.
 */
class APriceWriteReachesOneMarketsCopyOnlyTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    /** Product 5 of the seeded catalogue is added by seller 9, which is what the vendor panel and the seller API both scope to. */
    private const SELLER = 9;

    /** The Saudi copy: the row every case here writes. */
    private const SAUDI_COPY = 5;

    /** The second market's copy of the same product, by the same seller: the row no case here may move. */
    private const EMIRATI_COPY = 50;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->seedCatalog();
        $this->runStorefrontCountryMigration();
        $this->insertProduct(id: self::EMIRATI_COPY, name: 'Alpha pending seller lamp', userId: self::SELLER, addedBy: 'seller');
        DB::table('products')->where('id', self::EMIRATI_COPY)->update(['storefront_country' => 'AE', 'current_stock' => 3, 'unit_price' => 55]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** The real migration, run over the catalogue this world builds, so the column and its default are production's and not this file's. */
    private function runStorefrontCountryMigration(): void
    {
        $migration = require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php');
        $migration->up();
    }

    /** @return array<string, mixed> */
    private function wholeRow(int $id): array
    {
        return (array) DB::table('products')->where('id', $id)->first();
    }

    private function shelf(int $id): int
    {
        return (int) DB::table('products')->where('id', $id)->value('current_stock');
    }

    private function sellerRequest(int $productId, mixed $posted): Request
    {
        $request = Request::create('/api/v3/seller/products/quantity', 'POST', [
            'product_id' => $productId,
            'current_stock' => $posted,
            'variation' => '[]',
        ]);
        $request['seller'] = (new Seller())->forceFill(['id' => self::SELLER]);
        $this->app->instance('request', $request);

        return $request;
    }

    private function panelRequest(int $productId, mixed $posted): Request
    {
        $request = Request::create('/admin/products/update-quantity', 'POST', [
            'product_id' => $productId,
            'current_stock' => $posted,
        ]);
        $this->app->instance('request', $request);

        return $request;
    }

    public static function theTwoPanels(): array
    {
        return [
            'the admin panel' => [AdminProductController::class],
            'the vendor panel' => [VendorProductController::class],
        ];
    }

    public static function theTwoSellerApiDoors(): array
    {
        return [
            'the seller app stock screen' => ['updateProductQuantity'],
            'the seller app restock screen' => ['updateRestockQuantity'],
        ];
    }

    public function test_the_second_markets_copy_is_a_row_of_its_own_before_anything_is_written(): void
    {
        $this->assertSame('SA', DB::table('products')->where('id', self::SAUDI_COPY)->value('storefront_country'));
        $this->assertSame('AE', DB::table('products')->where('id', self::EMIRATI_COPY)->value('storefront_country'));
        $this->assertSame(3, $this->shelf(self::EMIRATI_COPY), 'the two copies must start on different shelves, or no case here can tell them apart');
        $this->assertNotSame($this->shelf(self::SAUDI_COPY), $this->shelf(self::EMIRATI_COPY));
    }

    #[DataProvider('theTwoPanels')]
    public function test_a_panel_writing_one_markets_shelf_leaves_the_other_markets_row_byte_identical(string $panel): void
    {
        $untouched = $this->wholeRow(self::EMIRATI_COPY);
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER]), 'seller');

        app($panel)->updateQuantity($this->panelRequest(self::SAUDI_COPY, 99));

        $this->assertSame(99, $this->shelf(self::SAUDI_COPY), $panel . ' wrote nothing at all, so this case proves nothing');
        $this->assertSame($untouched, $this->wholeRow(self::EMIRATI_COPY), $panel . ' changed another market\'s row while writing this one');
    }

    #[DataProvider('theTwoSellerApiDoors')]
    public function test_a_seller_api_door_writing_one_markets_shelf_leaves_the_other_markets_row_byte_identical(string $door): void
    {
        $untouched = $this->wholeRow(self::EMIRATI_COPY);

        $answer = app(SellerProductControllerV3::class)->{$door}($this->sellerRequest(self::SAUDI_COPY, 99));

        $this->assertSame(200, $answer->getStatusCode(), $door . ' refused the write, so this case proves nothing');
        $this->assertSame(99, $this->shelf(self::SAUDI_COPY), $door . ' answered 200 and wrote nothing');
        $this->assertSame($untouched, $this->wholeRow(self::EMIRATI_COPY), $door . ' changed another market\'s row while writing this one');
    }

    /**
     * The same question the other way round, because a WHERE clause that happened to match the FIRST row of the pair would pass every
     * case above while still being wrong.
     */
    public function test_writing_the_second_markets_shelf_leaves_the_first_markets_row_byte_identical(): void
    {
        $untouched = $this->wholeRow(self::SAUDI_COPY);

        $answer = app(SellerProductControllerV3::class)->updateProductQuantity($this->sellerRequest(self::EMIRATI_COPY, 7));

        $this->assertSame(200, $answer->getStatusCode(), 'the seller app refused the write, so this case proves nothing');
        $this->assertSame(7, $this->shelf(self::EMIRATI_COPY), 'the seller app answered 200 and wrote nothing');
        $this->assertSame($untouched, $this->wholeRow(self::SAUDI_COPY), 'the Saudi row changed while the Emirati copy was written');
    }
}
