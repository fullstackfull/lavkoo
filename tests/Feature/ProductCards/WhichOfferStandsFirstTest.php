<?php

namespace Tests\Feature\ProductCards;

use App\Models\Product;
use App\Models\ProductCardOffer;
use App\Services\ProductCards\CardsOfASeller;
use App\Services\ProductCards\OrderOfOffers;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SharesCards;
use Tests\TestCase;

/** What can be bought now, then price with delivery, then the rating of the seller, then the oldest, or in the order the administration gave the last three. */
class WhichOfferStandsFirstTest extends TestCase
{
    use SharesCards;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOfCards();
        $this->allThree();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function rated(int $product, int $rating): void
    {
        DB::table('reviews')->insert(['product_id' => $product, 'customer_id' => WholeShop::CUSTOMER_ID, 'rating' => $rating, 'status' => 1, 'comment' => 'Said', 'created_at' => now(), 'updated_at' => now()]);
        $this->placesAgain();
    }

    /** @return array{sellers: int, place: int|null, why: string} */
    private function standing(int $product): array
    {
        $offer = ProductCardOffer::query()->where('product_id', $product)->get();

        return app(CardsOfASeller::class)->standingOf(offers: $offer)[$offer->first()->id];
    }

    public function test_the_price_with_delivery_counts_and_not_the_price_alone(): void
    {
        $this->change(product: self::OURS, values: ['unit_price' => 94]);
        // 94 and 12 by road is 106, the shop itself asks 100 and 5.
        $this->assertSame([self::HOUSE, self::OURS, self::THEIRS], $this->places());

        $this->change(product: self::OURS, values: ['unit_price' => 92]);
        $this->assertSame([self::OURS, self::HOUSE, self::THEIRS], $this->places());
    }

    public function test_at_one_price_the_rating_counts_and_at_one_rating_the_oldest(): void
    {
        $this->assertSame([self::HOUSE, self::OURS, self::THEIRS], $this->places());
        $this->rated(product: self::THEIRS, rating: 5);

        $this->assertSame([self::HOUSE, self::THEIRS, self::OURS], $this->places());
    }

    public function test_the_administration_may_let_the_rating_count_first(): void
    {
        $this->rated(product: self::THEIRS, rating: 5);
        $this->asAdmin();
        app(OrderOfOffers::class)->change(rule: [OrderOfOffers::RATING, OrderOfOffers::PRICE, OrderOfOffers::AGE]);
        $this->placesAgain();

        $this->assertSame(self::THEIRS, $this->places()[0]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'product_card.order_changed')->count());
    }

    public function test_a_seller_reads_why_an_offer_stands_where_it_does(): void
    {
        $this->assertSame(['sellers' => 3, 'place' => 1, 'why' => 'first'], $this->standing(self::HOUSE));
        $this->assertSame(['sellers' => 3, 'place' => 2, 'why' => 'price'], $this->standing(self::OURS));

        DB::table('products')->where('id', self::OURS)->update(['current_stock' => 0]);
        $this->assertSame(['sellers' => 3, 'place' => 3, 'why' => 'sold_out'], $this->standing(self::OURS));

        DB::table('products')->where('id', self::OURS)->update(['status' => 0]);
        $this->assertSame(['sellers' => 2, 'place' => null, 'why' => 'not_on_sale'], $this->standing(self::OURS));

        DB::table('shops')->where('seller_id', WholeShop::OTHER_SHOP_ID)->update(['temporary_close' => 1]);
        $this->assertSame('shop_closed', $this->standing(self::THEIRS)['why']);
    }

    public function test_a_price_a_seller_saves_moves_the_place_at_once(): void
    {
        Product::query()->findOrFail(self::THEIRS)->update(['unit_price' => 50]);

        $this->assertSame(self::THEIRS, $this->places()[0]);
    }

    public function test_the_command_works_the_places_out_again_and_does_nothing_while_off(): void
    {
        DB::table('products')->where('id', self::THEIRS)->update(['unit_price' => 50]);
        $this->turn(on: false);
        $this->artisan('product-cards:keep --find')->assertSuccessful();
        $this->assertSame(self::HOUSE, $this->places()[0]);

        $this->turn(on: true);
        $this->artisan('product-cards:keep')->assertSuccessful();
        $this->assertSame(self::THEIRS, $this->places()[0]);
    }
}
