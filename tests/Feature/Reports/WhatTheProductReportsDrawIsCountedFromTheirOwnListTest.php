<?php

namespace Tests\Feature\Reports;

use App\Models\Product;
use App\Services\Reports\MoneyOnThePage;
use App\Services\Reports\WhatIsWishedFor;
use App\Services\Reports\WhatOurOwnShopSold;
use App\Services\Reports\WhatStandsOnTheShelves;
use App\Services\Reports\WhoSoldMost;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;

/** The bottles, the hearts, the palette and the street above the four reports of the goods: every figure is of the list the report asks for, and of nothing beside it. */
class WhatTheProductReportsDrawIsCountedFromTheirOwnListTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        if (!Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', static fn (Blueprint $table) => $table->unsignedBigInteger('category_id')->nullable());
        }
        foreach ([61 => ['admin', 1, 0, 7], 62 => ['admin', 1, 3, 7], 63 => ['admin', 1, 40, 8], 64 => ['seller', self::FIRST_VENDOR, 2, 7]] as $id => [$by, $of, $stock, $category]) {
            $this->insertCatalogProduct(id: $id, name: 'Oil ' . $id, price: 3.5);
            DB::table('products')->where('id', $id)->update(['added_by' => $by, 'user_id' => $of, 'current_stock' => $stock, 'category_id' => $category, 'product_type' => 'physical']);
        }
    }

    public function test_the_shelves_are_counted_against_the_least_the_shop_wants_and_the_lowest_bottle_stands_first(): void
    {
        $shelves = WhatStandsOnTheShelves::of(products: Product::query()->whereIn('id', [61, 62, 63, 64]), least: 10);

        $this->assertSame([1, 2, 1], [$shelves['inStock'], $shelves['soonOut'], $shelves['out']]);
        $this->assertSame([[64, 0.2], [62, 0.3]], $shelves['next']->map(static fn (array $line): array => [$line['product']->id, $line['level']])->all());
        $this->assertSame([0, 1, 0], array_values(array_slice(WhatStandsOnTheShelves::of(products: Product::query()->where('id', 64), least: 10), 0, 3)), 'a vendor is counted alone');
    }

    public function test_the_hearts_are_the_wishes_of_the_goods_that_are_asked_for(): void
    {
        Schema::create('wishlists', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
        });
        DB::table('wishlists')->insert(array_map(static fn (array $wish): array => ['customer_id' => $wish[0], 'product_id' => $wish[1]], [[1, 61], [2, 61], [1, 63], [1, 64]]));
        $wished = WhatIsWishedFor::of(products: Product::query()->withCount('wishList')->where('added_by', 'admin'));

        $this->assertSame([3, 2, 1], [$wished['wishes'], $wished['goods'], $wished['notToBeHad']], 'the wish for the goods of a vendor is not among them, and 61 is wished for and gone');
        $this->assertSame([[61, 2, 1.0], [63, 1, 0.5]], array_map(static fn (array $line): array => [$line['product']->id, $line['wishes'], $line['share']], $wished['most']));
    }

    public function test_the_palette_holds_the_pieces_of_our_own_shop_that_arrived(): void
    {
        $this->sell(1, 10.0, line: ['product_id' => 61, 'qty' => 3]);
        $this->sell(2, 10.0, line: ['product_id' => 63, 'qty' => 1]);
        $this->sell(3, 10.0, line: ['product_id' => 64, 'qty' => 5]);
        $this->sell(4, 10.0, order: ['order_status' => 'pending'], line: ['product_id' => 61, 'qty' => 9]);
        $sold = WhatOurOwnShopSold::counted();

        $this->assertSame(4, $sold['pieces'], 'neither the goods of a vendor nor what has not arrived');
        $this->assertSame([7 => 3, 8 => 1], $sold['ofCategories']->all());
        $this->assertSame([['tall' => 100.0, 'pans' => [7 => 75.0, 8 => 25.0]]], WhatOurOwnShopSold::asAPalette(ofCategories: $sold['ofCategories']));
    }

    public function test_a_house_of_the_street_is_measured_beside_the_first_that_sold_in_the_same_money(): void
    {
        $row = static fn (int $seller, string $code, float $amount): object => (object) ['seller_id' => $seller, 'currency_code' => $code, 'currency_rate' => 1, 'total_order_amount' => $amount];
        $rows = collect([$row(1, 'SAR', 200.0), $row(2, 'KWD', 50.0), $row(3, 'SAR', 400.0)]);
        $drawn = static fn (MoneyOnThePage $money, mixed $block): array => array_map(static fn (array $house): array => [$house['row']->seller_id, $house['share']], WhoSoldMost::of(rows: $rows, money: $money, block: $block));

        $this->assertSame([[3, 100.0], [1, 50.0]], $drawn(MoneyOnThePage::of(blocks: [self::RIYALS, self::DINARS]), self::RIYALS));
        $this->assertSame([[2, 100.0], [3, 100.0], [1, 50.0]], $drawn(MoneyOnThePage::of(blocks: [self::NOTHING_RECORDED]), self::NOTHING_RECORDED), 'where one sum is printed, dinars are still not measured against riyals');
    }
}
