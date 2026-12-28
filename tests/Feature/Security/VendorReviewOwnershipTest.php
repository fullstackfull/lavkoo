<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The vendor panel's review pages reach a review by the id in the URL or the form. The `reviews.view` permission only says that a seller may
 * work on reviews, so each handler must answer only for a review of the seller's own product: another seller's review, and the review of an
 * in-house product whose user_id happens to equal the seller's id, are not found, and nothing changes.
 *
 * The reply carried two further rules that the panel showed and the route never applied. Both are closed here:
 *
 *   - `vendor_review_reply_status` is the operator's switch for whether a seller may answer a review at all. Both vendor screens that offer
 *     the reply -- the review list and the product's own page -- hide the button behind `@if($vendorReviewReplyStatus)`, and the customer
 *     app is handed the same flag by the configuration answer. Nothing on the SERVER read it, so a seller could post the form while the
 *     operator had the switch off, and the answer then reached the website and the app, which render `review->reply` whatever the switch
 *     says. `getWebConfig()` answers null for a setting with no row and both screens read that as off, so the switch is off until an
 *     operator turns it on; this file turns it ON in setUp, because every reply test but the two below is about a panel that allows them.
 *   - the reply text was required by nothing. The admin's twin refuses an empty one; the seller's took it, and `updateOrInsert()` writes
 *     the null OVER a reply already filed -- so a second, empty submit erased the answer the seller had written.
 */
class VendorReviewOwnershipTest extends VendorPanelTestCase
{
    private const OWN_REVIEW = 100;
    private const OTHER_SELLERS_REVIEW = 200;
    private const IN_HOUSE_REVIEW = 300;
    private const NO_SUCH_REVIEW = 987654;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([[self::OWN_REVIEW, self::OWN_PRODUCT], [self::OTHER_SELLERS_REVIEW, self::OTHER_SELLERS_PRODUCT], [self::IN_HOUSE_REVIEW, self::IN_HOUSE_PRODUCT]] as [$reviewId, $productId]) {
            DB::table('reviews')->insert([
                'id' => $reviewId, 'product_id' => $productId, 'customer_id' => 7, 'rating' => 5, 'status' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->operatorAllowsSellerReplies(allowed: true);
    }

    public function test_a_seller_cannot_show_or_hide_another_sellers_review(): void
    {
        $response = $this->signInAs(self::SELLER)->postJson('/vendor/reviews/update-status/' . self::OTHER_SELLERS_REVIEW . '/1');

        $response->assertNotFound()->assertJson(['status' => 0]);
        $this->assertSame(0, $this->statusOf(self::OTHER_SELLERS_REVIEW));
    }

    public function test_a_seller_cannot_show_or_hide_the_review_of_an_in_house_product_sharing_their_id(): void
    {
        $response = $this->signInAs(self::SELLER)->postJson('/vendor/reviews/update-status/' . self::IN_HOUSE_REVIEW . '/1');

        $response->assertNotFound()->assertJson(['status' => 0]);
        $this->assertSame(0, $this->statusOf(self::IN_HOUSE_REVIEW));
    }

    public function test_the_page_counts_and_shows_only_what_was_written_of_the_shops_own_goods(): void
    {
        DB::table('reviews')->insert(['id' => 101, 'product_id' => self::OWN_PRODUCT, 'customer_id' => 7, 'rating' => 2, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Schema::create('users', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
        });
        // Whose names the filter offers is SellerCustomerLookupsStayWithTheShopTest's; here nobody is known by a name.
        $this->mock(\App\Contracts\Repositories\CustomerRepositoryInterface::class)->shouldReceive('getCustomerNameList', 'getListWhere')->andReturn(new \Illuminate\Database\Eloquent\Collection());
        $controller = app(\App\Http\Controllers\Vendor\ReviewController::class);
        $this->signInAs(self::SELLER);

        $asked = static function (array $query) use ($controller): array {
            app()->instance('request', $request = \Illuminate\Http\Request::create('/vendor/reviews/index', 'GET', $query));

            return $controller->index($request)->getData();
        };

        $all = $asked([]);
        $this->assertSame([101, self::OWN_REVIEW], $all['reviews']->pluck('id')->all());
        $this->assertSame([[5 => 1, 4 => 0, 3 => 0, 2 => 1, 1 => 0], 1], [$all['stars'], $all['hidden']]);
        $this->assertSame([101], $asked(['rating' => '2'])['reviews']->pluck('id')->all());
        $this->assertSame([self::OWN_REVIEW], $asked(['searchValue' => (string) self::OWN_REVIEW, 'status' => '0'])['reviews']->pluck('id')->all());
        $this->assertNull($asked(['product_id' => (string) self::OTHER_SELLERS_PRODUCT])['product']);
    }

    public function test_a_seller_can_still_show_and_hide_their_own_review(): void
    {
        $this->signInAs(self::SELLER);

        $this->postJson('/vendor/reviews/update-status/' . self::OWN_REVIEW . '/1')->assertOk()->assertJson(['status' => 1]);
        $this->assertSame(1, $this->statusOf(self::OWN_REVIEW));

        $this->postJson('/vendor/reviews/update-status/' . self::OWN_REVIEW . '/0')->assertOk()->assertJson(['status' => 1]);
        $this->assertSame(0, $this->statusOf(self::OWN_REVIEW));
    }

    /**
     * A switch has two states, and a third is not a request this application answers.
     *
     * `updateStatus(string|int $id, string|int $status)` handed the segment straight to `reviewRepo->update(data: ['status' => $status])`
     * with nothing asking what it was, as its coupon counterparts on both panels did. `reviews.status` is a numeric column, so a word is
     * an `Incorrect integer value` on MySQL in strict mode and a stored string on SQLite. The route now names the two values a switch
     * has, which is the same refusal here, on the vendor's coupon switch, and on the admin's.
     */
    #[DataProvider('whatIsNotAStatus')]
    public function test_the_switch_refuses_a_status_that_is_not_one_of_the_two(string $status): void
    {
        $this->signInAs(self::SELLER);

        $this->postJson('/vendor/reviews/update-status/' . self::OWN_REVIEW . '/' . $status)->assertNotFound();

        $this->assertSame(0, $this->statusOf(self::OWN_REVIEW));
    }

    /** @return array<string, array{string}> */
    public static function whatIsNotAStatus(): array
    {
        return ['a word' => ['banana'], 'a third state' => ['2'], 'a negative' => ['-1'], 'a number with a tail' => ['0abc']];
    }

    public function test_a_seller_cannot_reply_to_another_sellers_review(): void
    {
        $response = $this->signInAs(self::SELLER)->post('/vendor/reviews/add-review-reply', ['review_id' => self::OTHER_SELLERS_REVIEW, 'reply_text' => 'Spam from another seller']);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('review_replies')->count());
        $this->assertContains('error', $this->toastTypes());
    }

    public function test_a_seller_cannot_reply_to_the_review_of_an_in_house_product_sharing_their_id(): void
    {
        $this->signInAs(self::SELLER)->post('/vendor/reviews/add-review-reply', ['review_id' => self::IN_HOUSE_REVIEW, 'reply_text' => 'Speaking for the marketplace']);

        $this->assertSame(0, DB::table('review_replies')->count());
    }

    public function test_a_seller_cannot_reply_to_a_review_that_is_not_there(): void
    {
        $response = $this->signInAs(self::SELLER)->post('/vendor/reviews/add-review-reply', ['review_id' => self::NO_SUCH_REVIEW, 'reply_text' => 'Answering nothing']);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('review_replies')->count());
        $this->assertContains('error', $this->toastTypes());
    }

    public function test_a_seller_can_still_reply_to_their_own_review_and_a_second_reply_replaces_the_first(): void
    {
        $this->signInAs(self::SELLER);

        $this->post('/vendor/reviews/add-review-reply', ['review_id' => self::OWN_REVIEW, 'reply_text' => 'Thank you'])->assertRedirect();
        $this->post('/vendor/reviews/add-review-reply', ['review_id' => self::OWN_REVIEW, 'reply_text' => 'Thank you very much'])->assertRedirect();

        $replies = DB::table('review_replies')->get();
        $this->assertCount(1, $replies);
        $this->assertSame(
            ['review_id' => self::OWN_REVIEW, 'added_by' => 'seller', 'added_by_id' => self::SELLER, 'reply_text' => 'Thank you very much'],
            ['review_id' => (int) $replies[0]->review_id, 'added_by' => $replies[0]->added_by, 'added_by_id' => (int) $replies[0]->added_by_id, 'reply_text' => $replies[0]->reply_text],
        );
    }

    /**
     * The operator's switch, which until now only hid a button.
     */
    #[DataProvider('repliesTheOperatorHasNotAllowed')]
    public function test_a_seller_cannot_reply_while_the_operator_has_not_allowed_it(?string $storedSetting): void
    {
        $this->operatorAllowsSellerReplies(allowed: false, storedValue: $storedSetting);

        $response = $this->signInAs(self::SELLER)->post('/vendor/reviews/add-review-reply', ['review_id' => self::OWN_REVIEW, 'reply_text' => 'Posted past a hidden button']);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('review_replies')->count());
        $this->assertContains('error', $this->toastTypes());
    }

    /** `null` is a setting with no row at all, which is the state of an install whose operator has never opened the seller settings. */
    public static function repliesTheOperatorHasNotAllowed(): array
    {
        return [
            'switched off' => ['0'],
            'no row at all' => [null],
        ];
    }

    #[DataProvider('repliesWithNothingWrittenInThem')]
    public function test_a_seller_cannot_file_a_reply_with_nothing_written_in_it(array $form): void
    {
        $response = $this->signInAs(self::SELLER)->post('/vendor/reviews/add-review-reply', ['review_id' => self::OWN_REVIEW] + $form);

        $response->assertRedirect();
        $this->assertSame(0, DB::table('review_replies')->count());
        $this->assertContains('error', $this->toastTypes());
    }

    public static function repliesWithNothingWrittenInThem(): array
    {
        return [
            'no reply_text field' => [[]],
            'an empty box' => [['reply_text' => '']],
            'spaces only' => [['reply_text' => '   ']],
        ];
    }

    /** The harm of the missing check: `updateOrInsert()` writes the empty value over the row, so the second submit erased the first answer. */
    public function test_an_empty_submit_does_not_erase_the_reply_already_filed(): void
    {
        $this->signInAs(self::SELLER);
        $this->post('/vendor/reviews/add-review-reply', ['review_id' => self::OWN_REVIEW, 'reply_text' => 'We have sent a replacement'])->assertRedirect();

        $this->post('/vendor/reviews/add-review-reply', ['review_id' => self::OWN_REVIEW, 'reply_text' => ''])->assertRedirect();

        $this->assertSame('We have sent a replacement', DB::table('review_replies')->where('review_id', self::OWN_REVIEW)->value('reply_text'));
    }

    private function operatorAllowsSellerReplies(bool $allowed, ?string $storedValue = null): void
    {
        DB::table('business_settings')->where('type', 'vendor_review_reply_status')->delete();

        $value = $allowed ? '1' : $storedValue;
        if ($value !== null) {
            DB::table('business_settings')->insert(['type' => 'vendor_review_reply_status', 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
    }

    private function statusOf(int $reviewId): int
    {
        return (int) DB::table('reviews')->where('id', $reviewId)->value('status');
    }
}
