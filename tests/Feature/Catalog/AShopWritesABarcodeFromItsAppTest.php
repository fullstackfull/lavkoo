<?php

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\BuildsTheRestockRequestTables;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/** MPL-11: the barcode printed on the box is taken, held against the other products and given back by seller API v3, as the panel's form does. */
class AShopWritesABarcodeFromItsAppTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use BuildsTheRestockRequestTables;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const PRODUCT = 9001;

    private const ANOTHER_PRODUCT = 9002;

    private const BARCODE = '6291234567890';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheDigitalCatalogueTables();
        $this->buildTheRestockRequestTables();
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_a_new_product_keeps_the_barcode_it_was_sent_with(): void
    {
        $this->sellerApi('post', 'products/add', $this->addProductBody(['barcode' => self::BARCODE]))->assertOk();

        $this->assertSame(self::BARCODE, DB::table('products')->where('code', 'FROMAPP01')->value('barcode'));
    }

    public function test_a_barcode_is_changed_taken_away_and_left_alone_by_an_app_that_names_none(): void
    {
        $this->aProduct(id: self::PRODUCT);

        $this->edit(['barcode' => self::BARCODE])->assertOk();
        $this->assertSame(self::BARCODE, $this->barcodeOf(self::PRODUCT));

        $this->edit([])->assertOk();
        $this->assertSame(self::BARCODE, $this->barcodeOf(self::PRODUCT), 'an app from before the barcode does not wipe it');

        $this->edit(['barcode' => ''])->assertOk();
        $this->assertNull($this->barcodeOf(self::PRODUCT));
    }

    public function test_a_barcode_of_another_product_or_with_other_signs_is_refused(): void
    {
        $this->aProduct(id: self::PRODUCT);
        $this->aProduct(id: self::ANOTHER_PRODUCT);
        DB::table('products')->where('id', self::ANOTHER_PRODUCT)->update(['barcode' => self::BARCODE]);

        foreach ([self::BARCODE, '629 1234', str_repeat('7', 65)] as $refused) {
            $this->assertContains('barcode', array_column($this->edit(['barcode' => $refused])->assertStatus(403)->json('errors'), 'code'));
        }
        $this->assertNull($this->barcodeOf(self::PRODUCT));
        $this->assertContains('barcode', array_column(
            $this->sellerApi('post', 'products/add', $this->addProductBody(['barcode' => self::BARCODE]))->assertStatus(403)->json('errors'),
            'code',
        ));
    }

    private function aProduct(int $id): void
    {
        $this->insertSellerProduct(id: $id, sellerId: self::SELLER, market: 'SA', stock: 5, unitPrice: 10);
    }

    private function edit(array $fields): TestResponse
    {
        return $this->sellerApi('put', 'products/update/' . self::PRODUCT, $this->addProductBody($fields + [
            'code' => 'CODE' . self::PRODUCT,
            'images' => json_encode([['image_name' => 'product.webp', 'storage' => 'public']]),
        ]));
    }

    private function barcodeOf(int $id): ?string
    {
        return DB::table('products')->where('id', $id)->value('barcode');
    }
}
