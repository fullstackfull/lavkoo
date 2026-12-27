<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Review;
use App\Services\Address\AddressCountry;
use App\Services\SellerIntelligence\InsightMoney;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** What the app that is on people's phones already sends, answered as the person on the other side expects. */
class WhatTheInstalledAppsAskIsAnsweredTest extends TestCase
{
    use OpensTheWholeShop;

    private const ORDER = WholeShop::CUSTOMERS_ORDER;

    /** The app's own header; the stand-in signs the customer in whatever it holds. */
    private const HEADER = ['Authorization' => 'Bearer the-token-the-app-holds'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_a_review_written_in_the_app_is_shown(): void
    {
        $customer = $this->signIn();
        DB::table('reviews')->where('order_id', self::ORDER)->delete();

        $this->postJson('/api/v1/products/reviews/submit', ['product_id' => WholeShop::PRODUCT, 'order_id' => self::ORDER, 'comment' => 'Good', 'rating' => 5])->assertOk();

        $review = DB::table('reviews')->where(['customer_id' => $customer->id, 'order_id' => self::ORDER])->orderByDesc('id')->first();
        $this->assertSame([self::ORDER . '01', 1], [(string) $review->id, (int) $review->status]);
    }

    public function test_a_review_takes_a_number_no_other_review_stands_under(): void
    {
        DB::table('reviews')->insert(['id' => 7701, 'product_id' => WholeShop::PRODUCT, 'customer_id' => 5, 'order_id' => 770, 'comment' => 'Good', 'rating' => 4, 'status' => 1]);

        $this->assertSame('7702', Review::freeIdOf(orderId: 77));
    }

    public function test_the_products_are_narrowed_by_a_list_of_categories(): void
    {
        $this->signIn();

        $this->postJson('/api/v1/products/filter', ['category' => [1], 'brand' => [], 'limit' => 10, 'offset' => 1, 'search' => ''], self::HEADER)->assertOk();
        $this->postJson('/api/v1/products/filter', ['category' => '[1]', 'brand' => '[]', 'limit' => 10, 'offset' => 1, 'search' => ''], self::HEADER)->assertOk();
    }

    public function test_arabic_is_kept_under_the_name_the_shop_reads_it_by(): void
    {
        $customer = $this->signIn();

        $this->putJson('/api/v1/customer/language-change', ['current_language' => 'sy'], self::HEADER)->assertOk();

        $this->assertSame('sa', DB::table('users')->where('id', $customer->id)->value('app_language'));
    }

    public function test_the_country_as_the_app_writes_it_is_saudi_arabia(): void
    {
        $this->assertTrue(AddressCountry::isSaudi('العربية السعودية'));
    }

    public function test_an_amount_inside_a_sentence_names_its_currency(): void
    {
        $row = fn (float $amount): object => (object) ['storefront_country' => 'SA', 'amount' => $amount];
        $said = app(InsightMoney::class)->sum(rows: [$row(40000), $row(6935.6)], amountOf: fn (object $one): float => $one->amount);

        $this->assertMatchesRegularExpression('/46,935\.60?/', $said);
        $this->assertMatchesRegularExpression('/[^\d.,\s]/', $said);
    }
}
