<?php

namespace Tests\Feature\Reports;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;

/** The lists under the reports answer "what sold the most?" and "what lies the longest?" at a press of the column that holds the answer. */
class AReportListStandsInTheOrderOfThePressedColumnTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        if (!Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', static fn (Blueprint $table) => $table->string('category_id')->nullable());
        }
        foreach ([61 => [0, 3], 62 => [9, 1], 63 => [4, 2]] as $id => [$stock, $days]) {
            $this->insertCatalogProduct(id: $id, name: 'Oil ' . $id, price: 3.5);
            DB::table('products')->where('id', $id)->update([
                'added_by' => 'admin', 'user_id' => 1, 'current_stock' => $stock, 'product_type' => 'physical', 'request_status' => 1, 'category_id' => 7,
                'created_at' => now()->subDays($days), 'updated_at' => now()->subHours($days),
            ]);
        }
        $this->sell(1, 10.0, line: ['product_id' => 61, 'qty' => 2]);
        $this->sell(2, 10.0, line: ['product_id' => 63, 'qty' => 5]);
        $this->sell(3, 10.0, order: ['order_status' => 'pending'], line: ['product_id' => 62, 'qty' => 9, 'delivery_status' => 'pending']);
        $this->openTheAdminPanel();
        // `create_categories_table` and `2020_10_18_100348`: where a category hangs, and how deep.
        Schema::table('categories', static function (Blueprint $table): void {
            $table->unsignedBigInteger('parent_id')->default(0);
            $table->integer('position')->default(0);
        });
    }

    public function test_the_products_of_the_report_stand_by_the_pieces_that_arrived(): void
    {
        $this->assertSame([62, 63, 61], $this->goodsOf('/admin/report/all-product?date_type=this_year'), 'by itself: the newest first');
        $this->assertSame([63, 61, 62], $this->goodsOf('/admin/report/all-product?date_type=this_year&sorted=-sold'), 'what is on its way has not arrived');
        $this->assertSame([62, 63, 61], $this->goodsOf('/admin/report/all-product?date_type=this_year&sorted=-stock'));
    }

    public function test_the_products_of_our_own_shop_stand_by_what_they_sold(): void
    {
        $this->assertSame([63, 61, 62], $this->goodsOf('/admin/report/inhouse-product-sale?sorted=-sold'));
        $this->assertSame([62, 61, 63], $this->goodsOf('/admin/report/inhouse-product-sale?sorted=sold'));
    }

    public function test_the_stock_stands_by_what_is_left_and_by_what_was_touched_last(): void
    {
        $this->assertSame([61, 63, 62], $this->goodsOf('/admin/stock/product-stock'));
        $this->assertSame([62, 63, 61], $this->goodsOf('/admin/stock/product-stock?sort=DESC'), 'the address the page had before');
        $this->assertSame([62, 63, 61], $this->goodsOf('/admin/stock/product-stock?sort=ASC&sorted=-stock'), 'the column that is pressed wins');
        $this->assertSame([62, 63, 61], $this->goodsOf('/admin/stock/product-stock?sorted=-changed'));
    }

    /** @return list<int> the products of this test in the order the page shows them */
    private function goodsOf(string $address): array
    {
        $goods = $this->get($address)->assertOk()->viewData('products')->pluck('id')->all();

        return array_values(array_intersect($goods, [61, 62, 63]));
    }
}
