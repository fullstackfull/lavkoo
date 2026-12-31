<?php

namespace Tests\Feature\ProductCards;

use App\Services\Seo\StorefrontSitemap;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SharesCards;
use Tests\TestCase;

/** The page of an article shows every seller of it, each with what it costs there, and the basket takes the product of the one chosen. */
class AnArticleHasOffersOfSeveralSellersTest extends TestCase
{
    use SharesCards;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOfCards();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function page(int $product = self::OURS): string
    {
        return $this->flushHeaders()->get("/product/lamp-$product")->assertOk()->getContent();
    }

    /** @return array<string, mixed>|null */
    private function card(int $product = self::OURS): ?array
    {
        return $this->answerOfTheApp(path: "/api/v1/products/details/lamp-$product?guest_id=71")->json('card');
    }

    public function test_the_offers_are_told_with_price_delivery_and_what_both_come_to(): void
    {
        $this->allThree();
        $this->change(product: self::OURS, values: ['unit_price' => 80, 'discount' => 10, 'discount_type' => 'percent']);

        // 80 less a tenth is 72, by road 12: 84. The shop itself: 100 and 5. The other seller: 100 and 12.
        $this->assertEquals([[self::OURS, 72, 12, 84], [self::HOUSE, 100, 5, 105], [self::THEIRS, 100, 12, 112]],
            array_map(static fn (array $offer): array => [$offer['product_id'], $offer['price'], $offer['delivery'], $offer['total']], $this->card()['offers']));
        $this->assertSame([true, false, false], array_column($this->card()['offers'], 'is_this'));
        $this->assertSame([false, true, false], array_column($this->card(product: self::HOUSE)['offers'], 'is_this'));
    }

    public function test_each_variant_is_priced_at_every_seller_under_the_word_it_has_there(): void
    {
        DB::table('products')->where('id', self::THEIRS)->update(['variation' => json_encode([['type' => 'L-Red', 'price' => 90, 'sku' => 'S', 'qty' => 0]])]);
        $this->allThree();

        $theirs = collect($this->card()['offers'])->firstWhere('product_id', self::THEIRS)['variants'];
        $this->assertEquals([['of_this' => 'Red-L', 'type' => 'L-Red', 'price' => 90, 'total' => 102, 'in_stock' => false]], $theirs);
    }

    public function test_the_page_compares_the_sellers_and_leads_to_the_product_of_each(): void
    {
        $this->allThree();
        $page = $this->page();

        $this->assertSame(3, substr_count($page, 'data-lk-offer='));
        $this->assertStringContainsString('/product/lamp-11"', $page);
        $this->assertStringContainsString('/product/lamp-13"', $page);
        $this->assertStringContainsString('name="id" value="12"', $page, 'the basket of this page takes the product of this seller');
    }

    public function test_nothing_of_it_is_on_the_page_of_a_product_that_stands_alone_or_while_the_feature_is_off(): void
    {
        $this->assertStringNotContainsString('data-lk-offers', $this->page());
        $this->allThree();
        $this->turn(on: false);

        $this->assertStringNotContainsString('data-lk-offers', $this->page());
        $this->assertNull($this->card());
    }

    public function test_every_offer_keeps_its_address_and_points_search_engines_to_the_oldest(): void
    {
        $this->allThree();

        foreach ([self::HOUSE, self::OURS, self::THEIRS] as $product) {
            $this->assertMatchesRegularExpression('#<link rel="canonical" href="[^"]*/product/lamp-11[^"]*"#', $this->page(product: $product));
        }
        $this->assertSame(['lamp-11'], array_values(array_filter(app(StorefrontSitemap::class)->defaultStorefrontSlugs(), static fn (string $slug): bool => str_starts_with($slug, 'lamp-'))));

        $this->change(product: self::HOUSE, values: ['status' => 0]);
        $this->assertMatchesRegularExpression('#<link rel="canonical" href="[^"]*/product/lamp-12[^"]*"#', $this->page(product: self::THEIRS));
    }

    public function test_while_off_every_product_is_its_own_address_and_all_are_in_the_map(): void
    {
        $this->allThree();
        $this->turn(on: false);

        $this->assertMatchesRegularExpression('#<link rel="canonical" href="[^"]*/product/lamp-12[^"]*"#', $this->page());
        $this->assertCount(3, app(StorefrontSitemap::class)->defaultStorefrontSlugs());
    }

    public function test_the_address_of_a_stopped_offer_leads_to_the_one_that_stands_first(): void
    {
        $this->allThree();
        DB::table('products')->where('id', self::OURS)->update(['status' => 0]);

        $this->get('/product/lamp-12')->assertRedirect('/product/lamp-11');
        DB::table('products')->where('id', self::HOUSE)->update(['current_stock' => 0]);
        $this->get('/product/lamp-12')->assertRedirect('/product/lamp-13');
    }

    public function test_the_card_says_the_average_over_its_offers_and_every_review_stays_with_its_product(): void
    {
        foreach ([[self::HOUSE, 5], [self::OURS, 2], [self::OURS, 2]] as $number => [$product, $rating]) {
            DB::table('reviews')->insert(['product_id' => $product, 'customer_id' => 900 + $number, 'rating' => $rating, 'status' => 1, 'comment' => "Words $number", 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->allThree();
        $answer = $this->answerOfTheApp(path: '/api/v1/products/details/lamp-12?guest_id=71');

        $this->assertEquals([3, 3], [$answer->json('card.rating'), $answer->json('card.reviews')]);
        $this->assertEquals([2, 2], [$answer->json('average_review'), $answer->json('reviews_count')]);
        $this->assertSame(3, DB::table('reviews')->count());
    }

    public function test_the_basket_takes_the_product_of_the_chosen_seller_at_its_price(): void
    {
        $this->allThree();
        $this->change(product: self::THEIRS, values: ['unit_price' => 70, 'variation' => json_encode([['type' => 'Red-L', 'price' => 70, 'sku' => 'S', 'qty' => 9]])]);
        DB::table('carts')->delete();
        $this->flushHeaders()->postJson('/api/v1/cart/add', ['guest_id' => WholeShop::GUEST_ID, 'id' => self::THEIRS, 'quantity' => 1, 'color' => '#FF0000', 'choice_1' => 'L', 'price' => 1, 'variant' => 'Red-L'])->assertOk();

        $line = DB::table('carts')->sole();
        $this->assertEquals([self::THEIRS, WholeShop::OTHER_SHOP_ID, 70], [$line->product_id, $line->seller_id, $line->price]);
    }
}
