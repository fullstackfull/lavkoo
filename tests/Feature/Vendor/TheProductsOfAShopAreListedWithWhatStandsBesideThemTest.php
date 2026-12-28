<?php

namespace Tests\Feature\Vendor;

use App\Http\Controllers\Vendor\Product\ProductController;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\CountsQueries;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The list of a shop's products brings the brand, the shop and the clearance sale of each with it, so its rows ask for nothing of their own. */
class TheProductsOfAShopAreListedWithWhatStandsBesideThemTest extends TestCase
{
    use BuildsProductCatalog;
    use BuildsTaxModuleWorld;
    use CountsQueries;
    use RestoresLanguageFiles;

    private const SHOP = 9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->createTaxModuleTables();
        $this->seedCatalog();
        $this->actingAs((new Seller())->forceFill(['id' => self::SHOP, 'f_name' => 'Vendor']), 'seller');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_rows_ask_for_nothing_and_the_list_asks_no_more_for_many_than_for_two(): void
    {
        $this->productsOfTheShop(from: 201, to: 202);
        $this->list();
        $ofTwo = $this->queriesOf($this->list(...));
        $this->productsOfTheShop(from: 203, to: 212);
        $products = null;

        $ofMany = $this->queriesOf(function () use (&$products): void {
            $products = $this->list();
        });

        $this->assertGreaterThanOrEqual(12, $products->count());
        $this->assertSame($ofTwo, $ofMany);
        $this->assertSame(0, $this->queriesOf(static fn () => collect($products->items())->each(static fn (Product $product): array => [$product->brand, $product->seller, $product->clearanceSale])));
    }

    private function list(): LengthAwarePaginator
    {
        return app(ProductController::class)->index(new Request(), 'all')->getData()['products'];
    }

    private function productsOfTheShop(int $from, int $to): void
    {
        foreach (range($from, $to) as $product) {
            $this->insertProduct(id: $product, name: 'Product ' . $product, userId: self::SHOP, addedBy: 'seller');
        }
    }
}
