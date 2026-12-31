<?php

namespace Tests\Feature\SellersSupervised;

use App\Models\Product;
use App\Models\Review;
use App\Models\Shop;
use App\Services\Marketplace\ReviewsOfShops;
use App\Services\ShopService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;

/** However many goods a shop has, its reviews are all of them, and no page reads them to count them. */
class TheReviewsOfAShopAreCountedInTheDatabaseTest extends SupervisedSellersTestCase
{
    private const GOODS = 30;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('reviews')->delete();
        $like = (array) DB::table('products')->where('id', WholeShop::PRODUCT)->first();
        DB::table('products')->where('added_by', 'seller')->where('user_id', WholeShop::SHOP_ID)->where('id', '!=', WholeShop::PRODUCT)->delete();
        foreach (range(1, self::GOODS - 1) as $number) {
            DB::table('products')->insert(['id' => 7000 + $number, 'slug' => 'copy-' . $number, 'code' => 'COPY' . $number] + $like);
        }
        foreach (DB::table('products')->where('added_by', 'seller')->where('user_id', WholeShop::SHOP_ID)->pluck('id') as $at => $id) {
            $this->review(product: $id, rating: $at < 10 ? 3 : 5);
        }
        $this->review(product: WholeShop::PRODUCT, rating: 1, status: 0);
        $this->review(product: WholeShop::OTHER_PRODUCT, rating: 2);
    }

    private function review(int $product, int $rating, int $status = 1): void
    {
        DB::table('reviews')->insert(['id' => DB::table('reviews')->max('id') + 1, 'product_id' => $product, 'customer_id' => 1, 'comment' => 'said', 'rating' => $rating, 'status' => $status, 'created_at' => now()]);
    }

    public function test_the_product_page_counts_the_reviews_of_every_product_of_the_shop(): void
    {
        $this->assertSame(['products' => self::GOODS, 'reviews' => self::GOODS], ReviewsOfShops::besideAProduct(product: Product::query()->findOrFail(WholeShop::PRODUCT)));
    }

    public function test_a_shop_is_rated_by_what_is_shown_and_by_its_own(): void
    {
        $this->assertSame(
            [WholeShop::SHOP_ID => ['count' => 30, 'sum' => 130, 'positive' => 20], WholeShop::OTHER_SHOP_ID => ['count' => 1, 'sum' => 2, 'positive' => 0]],
            ReviewsOfShops::of(sellerIds: [WholeShop::SHOP_ID, WholeShop::OTHER_SHOP_ID, null]),
        );
        $shop = ShopService::calculateReviews(Shop::query()->where('seller_id', WholeShop::SHOP_ID)->firstOrFail());
        $this->assertSame([30, 130, round(200 / 3, 4)], [$shop->review_count, $shop->total_rating, round($shop->positive_review, 4)]);
    }

    public function test_the_page_of_the_shops_reads_no_review_and_no_product_to_count_them(): void
    {
        // The categories beside the list are counted once and kept, which is not what is asked here.
        $this->get('/vendors')->assertOk();
        $read = ['reviews' => 0, 'products' => 0];
        Review::retrieved(static function () use (&$read): void { $read['reviews']++; });
        Product::retrieved(static function () use (&$read): void { $read['products']++; });

        $answer = $this->get('/vendors')->assertOk();

        $this->assertSame(0, $read['reviews']);
        $this->assertLessThan(self::GOODS, $read['products']);
        $this->assertSame(30, $answer->viewData('vendorsList')->getCollection()->firstWhere('seller_id', WholeShop::SHOP_ID)->review_count);
    }
}
