<?php

namespace Tests\Feature\Coupon;

use App\Http\Controllers\RestAPI\v3\seller\CouponController;
use App\Models\Seller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The seller app asks what a coupon takes off a total it posts, and the total was never read as a figure.
 *
 * `RestAPI/v3/seller/CouponController::check_coupon` -- `POST api/v3/seller/coupon/check-coupon`, which the seller app's till calls each
 * time a cashier types a coupon code -- took `order_amount` straight off the request. The method had no `Validator::make`, no `FormRequest`
 * and no rules anywhere, and then used that figure twice:
 *
 *     if ($request->order_amount < $coupon->min_purchase) { ...refuse... }
 *     $discount = (($request->order_amount / 100) * $coupon->discount) > $coupon->max_discount ? $coupon->max_discount : ...;
 *
 * Both uses mis-read a total that is not a number, and the first one is why the second is reachable at all. `min_purchase` comes back from
 * the database as the STRING `'50.00000000000000000000'`, and PHP 8 compares a non-numeric string with a numeric one as TEXT: `'abc' <
 * '50.000...'` is `false`, because `'a'` sorts after `'5'`. So a posted total of `abc` CLEARED a minimum purchase of fifty, measured and
 * verified here, and what happened next depended only on the kind of coupon:
 *
 *   a coupon of an amount      the route answered 200 and `coupon_discount_amount: 10` -- the till was told the coupon applies to a total
 *                              nobody had measured
 *   a coupon of a share        `'abc' / 100` is a TypeError in PHP 8: a 500 on the route that exists to answer a cashier
 *
 * A total of `''` or `-7` was refused, but by that same comparison and with the minimum-purchase message, which says nothing about the
 * figure being unreadable; `'12abc'` was refused as below the minimum by a text comparison that agreed with the arithmetic by luck.
 *
 * Both are closed where every other method of this controller closes its own: a validator at the top of the method, refusing in the shape
 * `store()` and `update()` already refuse in, so the figure is a figure before anything compares or divides it. The share is then read
 * through `App\Services\Coupon\CouponDiscount` (by way of `App\Services\Pos\SellerAppTillCoupon`, which holds the rule for this route and
 * for the sale), which the customer's own checkout has used since the percentage correction, so one method
 * owns what a coupon takes off a total and the fifth hand-written branch is gone. `CouponDiscount::of()` also admits a null
 * `max_discount` -- an older store's nullable column -- where this branch compared a share against null and answered the share.
 */
class TheSellerAppsCouponCheckMeasuresTheAmountItIsGivenTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const SELLERS_OWN_COUPON = 'MINE';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        $this->withoutTheShellMiddleware();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function totalsThatAreNotAnAmountOfMoney(): array
    {
        return [
            'a word'             => ['abc'],
            'a word with digits' => ['12abc'],
            'a negative figure'  => ['-7'],
            'nothing at all'     => [''],
            'a date'             => ['2026-12-12'],
        ];
    }

    #[DataProvider('totalsThatAreNotAnAmountOfMoney')]
    public function test_a_total_that_is_not_an_amount_of_money_is_refused_for_that_reason(string $total): void
    {
        $answer = $this->checkCoupon(['code' => self::SELLERS_OWN_COUPON, 'order_amount' => $total, 'user_id' => 0]);

        $this->assertSame(403, $answer->getStatusCode(), "the route took `{$total}` as an amount of money");
        $this->assertStringContainsStringIgnoringCase(
            'order_amount',
            json_encode($answer->getData(true), JSON_THROW_ON_ERROR),
            'the refusal does not say which field it is about',
        );
    }

    /** The damage, measured: a word cleared a minimum purchase of fifty, because the comparison was text. */
    public function test_a_word_no_longer_clears_the_minimum_purchase_by_sorting_after_a_digit(): void
    {
        $answer = $this->checkCoupon(['code' => self::SELLERS_OWN_COUPON, 'order_amount' => 'abc', 'user_id' => 0]);

        $this->assertSame(403, $answer->getStatusCode());
        $this->assertArrayNotHasKey(
            'coupon_discount_amount',
            $answer->getData(true),
            'the till was told what the coupon takes off a total nobody had measured',
        );
    }

    /** The same word on a coupon of a share: the division that was the 500. */
    public function test_a_word_is_refused_rather_than_divided_by_a_hundred(): void
    {
        $this->theCouponTakesAShare(discount: 10, maximum: 1000);

        $answer = $this->checkCoupon(['code' => self::SELLERS_OWN_COUPON, 'order_amount' => 'abc', 'user_id' => 0]);

        $this->assertSame(403, $answer->getStatusCode());
    }

    /** A missing code is a missing code, not a lookup for the empty string. */
    public function test_a_coupon_check_with_no_code_at_all_is_refused(): void
    {
        $answer = $this->checkCoupon(['order_amount' => '200', 'user_id' => 0]);

        $this->assertSame(403, $answer->getStatusCode());
        $this->assertStringContainsStringIgnoringCase('code', json_encode($answer->getData(true), JSON_THROW_ON_ERROR));
    }

    /** What the route is for, unchanged: a share of the total. */
    public function test_a_share_of_a_total_is_answered_as_it_always_was(): void
    {
        $this->theCouponTakesAShare(discount: 10, maximum: 50);

        $answer = $this->checkCoupon(['code' => self::SELLERS_OWN_COUPON, 'order_amount' => '200', 'user_id' => 0]);

        $this->assertSame(200, $answer->getStatusCode());
        $this->assertEquals(20, $answer->getData(true)['coupon_discount_amount']);
    }

    /** And the coupon's own maximum still caps it. */
    public function test_a_share_larger_than_the_maximum_is_the_maximum(): void
    {
        $this->theCouponTakesAShare(discount: 50, maximum: 15);

        $answer = $this->checkCoupon(['code' => self::SELLERS_OWN_COUPON, 'order_amount' => '200', 'user_id' => 0]);

        $this->assertSame(200, $answer->getStatusCode());
        $this->assertEquals(15, $answer->getData(true)['coupon_discount_amount']);
    }

    /** A coupon of an AMOUNT answers its own figure, whatever the total is -- the branch `CouponDiscount::of()` returns early for. */
    public function test_a_coupon_of_an_amount_answers_its_own_figure(): void
    {
        $answer = $this->checkCoupon(['code' => self::SELLERS_OWN_COUPON, 'order_amount' => '200', 'user_id' => 0]);

        $this->assertSame(200, $answer->getStatusCode());
        $this->assertEquals(10, $answer->getData(true)['coupon_discount_amount']);
    }

    /** The minimum purchase goes on being judged, on a figure, and says so. */
    public function test_a_total_below_the_minimum_purchase_is_still_told_so(): void
    {
        $answer = $this->checkCoupon(['code' => self::SELLERS_OWN_COUPON, 'order_amount' => '10', 'user_id' => 0]);

        $this->assertSame(202, $answer->getStatusCode());
        $this->assertArrayNotHasKey('coupon_discount_amount', $answer->getData(true));
    }

    /** A total exactly at the minimum is above it, as it has always been: the condition is `<` and this test pins it. */
    public function test_a_total_exactly_at_the_minimum_purchase_is_accepted(): void
    {
        $answer = $this->checkCoupon(['code' => self::SELLERS_OWN_COUPON, 'order_amount' => '50', 'user_id' => 0]);

        $this->assertSame(200, $answer->getStatusCode());
        $this->assertEquals(10, $answer->getData(true)['coupon_discount_amount']);
    }

    /**
     * One owner for what a coupon takes off a total, as the customer's own checkout has had since the percentage correction.
     *
     * The route asks `SellerAppTillCoupon`, which holds the whole rule for this request and for the sale that follows it, and that class is
     * where the owner is asked.
     */
    public function test_the_route_reads_the_share_through_the_one_owner_of_that_question(): void
    {
        $route = file_get_contents(base_path('app/Http/Controllers/RestAPI/v3/seller/CouponController.php'));
        $rule = file_get_contents(base_path('app/Services/Pos/SellerAppTillCoupon.php'));

        $this->assertStringContainsString(
            'SellerAppTillCoupon::atTheCounter(',
            $route,
            'the route answers the cashier without the rule the sale is held to',
        );
        $this->assertStringContainsString(
            'CouponDiscount::of(',
            $rule,
            'the seller app works a coupon share out without the one owner of that question',
        );
        $this->assertDoesNotMatchRegularExpression(
            '/(order_amount|goodsTotal)\s*\/\s*100/',
            $route . $rule,
            'a posted total is still divided by a hundred by hand, which is the 500 this class is about',
        );
    }

    private function theCouponTakesAShare(int $discount, int $maximum): void
    {
        DB::table('coupons')->where('code', self::SELLERS_OWN_COUPON)
            ->update(['discount_type' => 'percentage', 'discount' => $discount, 'max_discount' => $maximum]);
    }

    /** @param array<string, mixed> $input */
    private function checkCoupon(array $input): JsonResponse
    {
        $request = Request::create('/api/v3/seller/coupon/check-coupon', 'POST', $input);
        $request['seller'] = (new Seller())->forceFill(['id' => 5]);
        $this->app->instance('request', $request);

        return app(CouponController::class)->check_coupon($request);
    }
}
