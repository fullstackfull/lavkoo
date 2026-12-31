<?php

namespace Tests\Feature\Catalogue;

use App\Services\ProductCards\ProductCards;
use App\Services\Storefront\HomeCountry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SharesCards;
use Tests\TestCase;

/** Several sellers sell one article: every list and the search show it once, with the offer that stands first now. */
class AListShowsACardOnceTest extends TestCase
{
    use SharesCards;

    private const LISTS = [
        '/api/v1/products/latest?guest_id=71&limit=10&offset=1',
        '/api/v1/products/top-rated?guest_id=71&limit=10&offset=1',
        '/api/v1/products/best-sellings?guest_id=71&limit=10&offset=1',
        '/api/v1/products/featured?guest_id=71&limit=10&offset=1',
        '/api/v1/products/discounted-product?guest_id=71&limit=10&offset=1',
        '/api/v1/products/new-arrival?guest_id=71&limit=10&offset=1',
        '/api/v1/products/just-for-you?guest_id=71&limit=10&offset=1',
        '/api/v1/products/search?guest_id=71&limit=10&offset=1&name=Lamp',
        '/api/v1/categories/products/1?guest_id=71&limit=10&offset=1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOfCards();
        foreach ([self::HOUSE, self::OURS, self::THEIRS] as $product) {
            DB::table('reviews')->insert(['product_id' => $product, 'customer_id' => WholeShop::CUSTOMER_ID, 'rating' => 4, 'status' => 1, 'comment' => 'Good', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('products')->update(['discount' => 1]);
        $line = (array) DB::table('order_details')->first();
        foreach ([self::HOUSE, self::OURS, self::THEIRS] as $product) {
            DB::table('order_details')->insert(['id' => 90000 + $product, 'product_id' => $product] + $line);
        }
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_every_list_of_the_app_shows_the_card_once_and_with_its_first_offer(): void
    {
        $before = array_map(fn (string $list): array => $this->inTheApp(path: $list), self::LISTS);
        $this->allThree();

        foreach (self::LISTS as $number => $list) {
            $this->assertGreaterThan(1, count($before[$number]), $list . ' showed every product before they were joined');
            $this->assertSame([self::HOUSE], $this->inTheApp(path: $list), $list);
        }
    }

    public function test_an_app_that_does_not_know_cards_finds_every_offer_and_reads_no_new_field(): void
    {
        $this->allThree();

        foreach (self::LISTS as $list) {
            $answer = $this->answerOfTheApp(path: $list, knowsCards: false);
            $this->assertGreaterThan(1, count($answer->json('products')), $list);
            $this->assertArrayNotHasKey('card', $answer->json('products.0'));
        }
    }

    public function test_while_the_feature_is_off_joined_products_are_answered_as_products_that_stand_alone(): void
    {
        $lists = [...self::LISTS, '/api/v1/products/details/lamp-12?guest_id=71', '/api/v1/products/related-products/lamp-12?guest_id=71'];
        $lists = array_values(array_filter($lists, static fn (string $list): bool => !str_contains($list, 'just-for-you')));
        $answers = fn (): array => array_map(fn (string $list): string => $this->answerOfTheApp(path: $list)->getContent(), $lists);
        $this->turn(on: false);
        $before = $answers();
        $this->allThree();

        $this->assertSame($before, $answers());
    }

    public function test_while_the_feature_is_off_no_list_asks_for_cards(): void
    {
        $this->allThree();
        $this->turn(on: false);
        $asked = [];
        DB::listen(static function ($query) use (&$asked): void {
            $asked[] = $query->sql;
        });
        foreach (self::LISTS as $list) {
            $this->answerOfTheApp(path: $list);
        }
        foreach (['/', '/products?data_from=latest&page=1', '/product/lamp-12'] as $page) {
            $this->get($page)->assertOk();
        }

        $this->assertNotEmpty($asked);
        $this->assertSame([], array_values(array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'product_card'))));
    }

    public function test_the_card_is_told_with_its_sellers_and_the_average_over_its_offers(): void
    {
        DB::table('reviews')->where('product_id', self::THEIRS)->update(['rating' => 1]);
        DB::table('reviews')->insert(['product_id' => self::THEIRS, 'customer_id' => WholeShop::STRANGER_ID, 'rating' => 1, 'status' => 0, 'comment' => 'Not shown', 'created_at' => now(), 'updated_at' => now()]);
        $this->allThree();

        // (4 + 4 + 1) / 3
        $this->assertSame(['sellers' => 3, 'rating' => 3, 'reviews' => 3], collect($this->answerOfTheApp(path: self::LISTS[0])->json('products.0.card'))->except('id')->all());
    }

    public function test_what_was_stopped_leaves_the_card_at_once(): void
    {
        $this->allThree();
        $list = self::LISTS[0];

        DB::table('products')->where('id', self::HOUSE)->update(['status' => 0]);
        $this->assertSame([self::OURS], $this->inTheApp(path: $list));

        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['status' => 'suspended']);
        $answer = $this->answerOfTheApp(path: $list);
        $this->assertSame([self::THEIRS], collect($answer->json('products'))->pluck('id')->all());
        $this->assertNull($answer->json('products.0.card'), 'one offer is no choice');
    }

    public function test_an_offer_is_shown_only_where_its_product_is_sold(): void
    {
        $this->allThree();
        config(['gcc.storefronts.enabled' => true]);
        $elsewhere = collect(config('gcc.storefronts.countries'))->keys()->first(static fn (string $country): bool => $country !== HomeCountry::code());
        DB::table('products')->where('id', self::THEIRS)->update(['storefront_country' => $elsewhere]);

        $answer = $this->answerOfTheApp(path: self::LISTS[0]);

        $this->assertCount(1, $answer->json('products'));
        $this->assertSame(2, $answer->json('products.0.card.sellers'));
        $this->assertNotSame(self::THEIRS, $answer->json('products.0.id'));
    }

    public function test_an_offer_that_cannot_be_bought_stands_behind_the_ones_that_can(): void
    {
        $this->allThree();

        DB::table('products')->where('id', self::HOUSE)->update(['current_stock' => 0]);
        $this->assertSame([self::OURS], $this->inTheApp(path: self::LISTS[0]));

        DB::table('shops')->where('seller_id', WholeShop::SHOP_ID)->update(['temporary_close' => 1]);
        $this->assertSame([self::THEIRS], $this->inTheApp(path: self::LISTS[0]));

        DB::table('shops')->where('seller_id', WholeShop::OTHER_SHOP_ID)->update(['vacation_status' => 1, 'vacation_duration_type' => 'custom', 'vacation_start_date' => now()->subDay(), 'vacation_end_date' => now()->addDay()]);
        $this->assertSame([self::HOUSE], $this->inTheApp(path: self::LISTS[0]), 'where nobody can sell, the rule goes on as before');
    }

    public function test_a_filter_shows_the_first_of_the_offers_that_fit_it(): void
    {
        $this->allThree();
        $this->change(product: self::OURS, values: ['unit_price' => 150]);

        $this->assertSame([self::OURS], $this->filteredInTheApp(by: ['price_min' => 140, 'price_max' => 160]));
        $this->assertSame([self::HOUSE], $this->filteredInTheApp());
    }

    public function test_the_words_of_one_seller_find_the_card_whoever_stands_first(): void
    {
        DB::table('products')->where('id', self::THEIRS)->update(['name' => 'Zebralight']);
        $this->allThree();

        $this->assertSame([self::HOUSE], $this->inTheApp(path: '/api/v1/products/search?guest_id=71&limit=10&offset=1&name=Zebralight'));
    }

    public function test_the_website_shows_it_once_and_the_shop_of_a_seller_goes_on_showing_what_it_sells(): void
    {
        $this->allThree();

        $all = $this->get('/products')->assertOk()->getContent();
        $this->assertStringContainsString('/product/lamp-11', $all);
        $this->assertStringNotContainsString('/product/lamp-12', $all);
        $this->assertStringContainsString('data-lk-sellers="3"', $all);
        $this->assertStringContainsString('/product/lamp-12', $this->get('/vendor-shop/shop-' . WholeShop::SHOP_ID)->assertOk()->getContent());
    }

    public function test_a_shop_without_outside_sellers_has_no_cards(): void
    {
        $this->allThree();
        $this->say(setting: 'business_mode', value: 'single');

        $this->assertFalse(app(ProductCards::class)->areOn());
    }

    public function test_a_longer_list_asks_the_database_no_more_often(): void
    {
        $this->allThree();
        $count = function (): int {
            Cache::flush();
            $asked = 0;
            DB::listen(static function () use (&$asked): void {
                $asked++;
            });
            $this->answerOfTheApp(path: '/api/v1/products/latest?guest_id=71&limit=30&offset=1');

            return $asked;
        };
        $three = $count();
        $product = (array) DB::table('products')->where('id', self::OURS)->first();
        foreach (range(100, 110) as $id) {
            DB::table('products')->insert(['id' => $id, 'slug' => "lamp-$id", 'code' => "C$id"] + $product);
        }

        $this->assertLessThanOrEqual($three, $count() - $three);
    }
}
