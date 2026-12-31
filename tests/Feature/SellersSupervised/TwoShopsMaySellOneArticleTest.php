<?php

namespace Tests\Feature\SellersSupervised;

use App\Services\Catalog\ProductCodeIndex;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Marketplace\OutsideSellers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** The barcode of an article is held once in a shop, so that a scan at its till finds one product, and every shop may sell the article. */
class TwoShopsMaySellOneArticleTest extends SupervisedSellersTestCase
{
    use SavesProductsAsASeller;

    private const BARCODE = '6281000000007';

    protected function setUp(): void
    {
        parent::setUp();
        $this->layAPlainProduct();
        DB::table('products')->update(['barcode' => null, 'storefront_country' => 'SA']);
        DB::table('products')->where('id', WholeShop::OTHER_PRODUCT)->update(['barcode' => self::BARCODE, 'user_id' => WholeShop::OTHER_SHOP_ID, 'added_by' => 'seller', 'name' => 'The same lamp']);
    }

    private function isRefused(): bool
    {
        return str_contains((string) $this->save('panel', ['barcode' => self::BARCODE])->getContent(), 'barcode');
    }

    public function test_the_barcode_of_another_shop_is_taken_and_that_of_the_same_shop_is_not(): void
    {
        $this->assertFalse($this->isRefused());
        $this->assertSame(self::BARCODE, DB::table('products')->where('id', WholeShop::PRODUCT)->value('barcode'));

        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['barcode' => null]);
        DB::table('products')->where('id', WholeShop::OTHER_PRODUCT)->update(['user_id' => WholeShop::SHOP_ID]);
        $this->assertTrue($this->isRefused(), 'one till, one product');
    }

    public function test_a_shop_that_sells_alone_holds_a_barcode_once(): void
    {
        $this->say([OutsideSellers::SETTING => OutsideSellers::ALONE]);

        $this->assertTrue(app(ProductCodeScope::class)->isBarcodeTakenInTheShop(barcode: self::BARCODE, country: null, sellerId: null));
        $this->say([OutsideSellers::SETTING => 'multi']);
        $this->assertFalse(app(ProductCodeScope::class)->isBarcodeTakenInTheShop(barcode: self::BARCODE, country: null, sellerId: null));
        $this->assertTrue(app(ProductCodeScope::class)->isBarcodeTakenInTheShop(barcode: self::BARCODE, country: null, sellerId: WholeShop::OTHER_SHOP_ID));
    }

    public function test_the_database_says_the_same_as_the_form(): void
    {
        ProductCodeIndex::create(kind: 'barcode');
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['barcode' => self::BARCODE]);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('products')->where('id', WholeShop::OTHER_PRODUCT)->update(['user_id' => WholeShop::SHOP_ID]);
    }

    public function test_an_index_that_held_it_once_in_a_country_gives_way(): void
    {
        // MySQL and MariaDB have no index over a part of the rows: it stood on a generated column there.
        DB::statement(DB::connection()->getDriverName() === 'sqlite'
            ? "CREATE UNIQUE INDEX products_country_barcode_unique ON products (storefront_country, barcode) WHERE barcode IS NOT NULL AND barcode <> ''"
            : "ALTER TABLE products ADD COLUMN products_barcode_key VARCHAR(191) GENERATED ALWAYS AS (NULLIF(barcode, '')) VIRTUAL, ADD UNIQUE INDEX products_country_barcode_unique (storefront_country, products_barcode_key)");
        $migration = require database_path('migrations/2027_05_05_110000_let_every_shop_keep_the_barcode_of_an_article.php');
        $migration->up();
        $migration->up();

        $this->assertFalse(ProductCodeIndex::holdsABarcodeOncePerCountry());
        $this->assertTrue(ProductCodeIndex::applied('barcode'));
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['barcode' => self::BARCODE]);
        $this->assertSame(2, DB::table('products')->where('barcode', self::BARCODE)->count());
    }

    public function test_whoever_decides_about_a_product_sees_who_else_sells_it(): void
    {
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['barcode' => self::BARCODE]);
        $this->asTheOwner();

        foreach (['/admin/marketplace/product-moderation?product=' . WholeShop::PRODUCT, '/admin/products/view/vendor/' . WholeShop::PRODUCT] as $page) {
            $this->get($page)->assertOk()->assertSee(translate('the_same_barcode_is_on'))->assertSee('The same lamp');
        }
    }
}
