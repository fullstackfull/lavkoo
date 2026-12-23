<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Models\ExperienceCampaign;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponRedemption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCampaignCoupons;

/**
 * Both panels put a coupon on the counter with the same 109-line method, and this is what the two of them answer for it.
 *
 * `Admin\POS\POSController::getCouponDiscount` and its vendor twin are the largest remaining pair of the 28. Diffed in
 * sequence, the differences are:
 *
 *   - **whose coupon.** The admin copy filters the lookup by `added_by = 'admin'`; the vendor copy by
 *     `coupon_bearer = 'seller'`, and then asks in its own code whether `seller_id` is 0 or the signed-in seller's. Two
 *     halves of one role, and both are kept: a vendor till may not spend another seller's coupon.
 *   - **the view**, the literal against `POS::CART[VIEW]`, which is the same string the literal names for that panel.
 *   - **where the empty counter is noticed.** The admin copy refuses an empty cart BEFORE it judges the coupon; the
 *     vendor copy has no such check and reaches the same answer only through `if ($carts != null)`, AFTER the coupon has
 *     been judged and found good. So for an empty counter and a code that is not a coupon the two answered differently:
 *     `cart_empty` at the admin till and `coupon_invalid` at the vendor till, measured here before the collapse. The two
 *     panels load two different scripts, `public/assets/back-end/js/admin/pos-script.js` and
 *     `public/assets/back-end/js/vendor/pos-script.js`, but for THIS answer they agree: each reads
 *     `data.coupon === "cart_empty"` to say "cart is empty" and falls through to "coupon is invalid" otherwise. So a vendor
 *     cashier with an empty counter and a mistyped code was told the coupon was invalid when the counter was the problem.
 *     The admin order is the one that tells the cashier what is actually wrong, and it is the order both panels keep.
 *   - a temporary variable, a trailing comma and two blank lines.
 *
 * Written before the collapse, against each panel's own route.
 */
class TheTwoTillsTakeACouponAlikeTest extends PosTillTestCase
{
    use BuildsCampaignCoupons;

    private const PRODUCT = 881;

    private const ADMIN_CODE = 'TILLADMIN';

    private const VENDOR_CODE = 'TILLSELLER';

    private const OTHER_SELLERS_CODE = 'TILLOTHER';

    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL]];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->couponRow(code: self::ADMIN_CODE, addedBy: 'admin', bearer: 'inhouse', sellerId: null);
        $this->couponRow(code: self::VENDOR_CODE, addedBy: 'seller', bearer: 'seller', sellerId: self::SELLER_ID);
        $this->couponRow(code: self::OTHER_SELLERS_CODE, addedBy: 'seller', bearer: 'seller', sellerId: self::SELLER_ID + 1);
    }

    private function couponRow(
        string $code,
        string $addedBy,
        string $bearer,
        ?int $sellerId,
        string $type = 'discount_on_purchase',
        float $minPurchase = 100.0,
        float $discount = 25.0,
    ): void {
        DB::table('coupons')->insert([
            'added_by' => $addedBy,
            'coupon_type' => $type,
            'coupon_bearer' => $bearer,
            'seller_id' => $sellerId,
            'customer_id' => 0,
            'title' => 'Coupon ' . $code,
            'code' => $code,
            'start_date' => now()->subDay()->toDateString(),
            'expire_date' => now()->addDay()->toDateString(),
            'min_purchase' => $minPurchase,
            'max_discount' => 100,
            'discount' => $discount,
            'discount_type' => 'amount',
            'limit' => 10,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function couponUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/coupon-discount' : '/vendor/pos/coupon-discount';
    }

    private function codeOf(string $till): string
    {
        return $till === self::ADMIN_TILL ? self::ADMIN_CODE : self::VENDOR_CODE;
    }

    /** A counter with one line on it: 2 units at 100, so the goods come to 200. */
    private function counterOf(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);
        $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => 2, 'price' => 100.0]]);
    }

    private function emptyCounterOf(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);
        $this->withSession([
            SessionKey::CURRENT_USER => 'walk-in-customer-1',
            SessionKey::CART_NAME => ['walk-in-customer-1'],
            'walk-in-customer-1' => [],
        ]);
    }

    #[DataProvider('tills')]
    public function test_a_coupon_the_goods_qualify_for_is_taken_and_kept_on_the_cart(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => $this->codeOf($till)]);

        $response->assertOk();
        $this->assertSame('success', $response->json('coupon'));

        $cart = session('walk-in-customer-1');
        $this->assertSame($this->codeOf($till), $cart['coupon_code']);
        $this->assertSame(25.0, (float) $cart['coupon_discount']);
        $this->assertSame('Coupon ' . $this->codeOf($till), $cart['coupon_title']);
        $this->assertStringContainsString(
            $till === self::ADMIN_TILL ? 'admin/pos' : 'vendor/pos',
            $response->json('view'),
            "the rendered cart is the panel's own partial",
        );
    }

    #[DataProvider('tills')]
    public function test_a_code_that_is_no_coupon_is_refused_alike(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => 'NOSUCHCODE']);

        $response->assertOk();
        $this->assertSame('coupon_invalid', $response->json('coupon'));
        $this->assertArrayNotHasKey('coupon_code', (array) session('walk-in-customer-1'));
    }

    #[DataProvider('tills')]
    public function test_goods_below_the_coupons_minimum_purchase_are_refused_alike(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);
        $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => 1, 'price' => 20.0]]);

        $response = $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => $this->codeOf($till)]);

        $response->assertOk();
        $this->assertSame('coupon_invalid', $response->json('coupon'), 'a minimum of 100 against goods of 20');
        $this->assertArrayNotHasKey('coupon_code', (array) session('walk-in-customer-1'));
    }

    #[DataProvider('tills')]
    public function test_a_coupon_the_till_cannot_use_at_all_is_refused_alike(string $till): void
    {
        $this->counterOf($till);
        $this->couponRow(
            code: 'FREEDELIVERY' . $till,
            addedBy: $till === self::ADMIN_TILL ? 'admin' : 'seller',
            bearer: $till === self::ADMIN_TILL ? 'inhouse' : 'seller',
            sellerId: $till === self::ADMIN_TILL ? null : self::SELLER_ID,
            type: 'free_delivery',
        );

        $response = $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => 'FREEDELIVERY' . $till]);

        $response->assertOk();
        $this->assertSame('coupon_invalid', $response->json('coupon'), 'a till sells over the counter: there is no delivery to make free');
    }

    /**
     * The one deliberate change: an empty counter is the answer, whatever the code was.
     *
     * Measured before the collapse: the admin till said `cart_empty` and the vendor till `coupon_invalid`, because only
     * the admin copy looked at the cart before judging the coupon.
     */
    #[DataProvider('tills')]
    public function test_an_empty_counter_is_answered_as_an_empty_counter_alike(string $till): void
    {
        $this->emptyCounterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => 'NOSUCHCODE']);

        $response->assertOk();
        $this->assertSame('cart_empty', $response->json('coupon'));
    }

    #[DataProvider('tills')]
    public function test_an_empty_counter_with_a_good_code_is_answered_as_an_empty_counter_alike(string $till): void
    {
        $this->emptyCounterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => $this->codeOf($till)]);

        $response->assertOk();
        $this->assertSame('cart_empty', $response->json('coupon'));
    }

    /** The vendor half of the role: a coupon of another seller's is no coupon at this till. */
    public function test_another_sellers_coupon_is_not_spent_at_a_vendor_till(): void
    {
        $this->counterOf(self::VENDOR_TILL);

        $response = $this->actingAtTill(self::VENDOR_TILL)
            ->postJson($this->couponUrl(self::VENDOR_TILL), ['coupon_code' => self::OTHER_SELLERS_CODE]);

        $response->assertOk();
        $this->assertSame('coupon_invalid', $response->json('coupon'));
        $this->assertArrayNotHasKey('coupon_code', (array) session('walk-in-customer-1'));
    }

    /** And the admin half: the admin till's lookup is `added_by = 'admin'`, so a seller's coupon is no coupon there. */
    public function test_a_sellers_coupon_is_not_spent_at_the_admin_till(): void
    {
        $this->counterOf(self::ADMIN_TILL);

        $response = $this->actingAtTill(self::ADMIN_TILL)
            ->postJson($this->couponUrl(self::ADMIN_TILL), ['coupon_code' => self::VENDOR_CODE]);

        $response->assertOk();
        $this->assertSame('coupon_invalid', $response->json('coupon'));
    }

    /** A coupon spent at a counter is a use of it: the ledger holds the sale, and the counter then refuses a coupon of one use. */
    #[DataProvider('tills')]
    public function test_a_sale_with_a_coupon_is_a_use_of_it_once_the_limits_are_on(string $till): void
    {
        (require database_path('migrations/2027_01_08_100000_create_coupon_redemptions_table.php'))->up();
        config(['gcc.coupons.limits.enabled' => true]);
        CouponAllowance::forget();
        $code = $this->codeOf($till);
        DB::table('coupons')->where('code', $code)->update(['limit' => 1]);
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);
        $this->walletCustomer(id: 5, balance: 0);
        $twoUnits = [self::PRODUCT => ['quantity' => 2, 'price' => 100.0]];

        $this->givenCartAtTill($till, $twoUnits, customerId: 5);
        $first = $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => $code]);
        $this->withSession(session()->all())->placeSaleAtTill($till, amount: 175.0);
        $this->givenCartAtTill($till, $twoUnits, customerId: 5);
        $second = $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => $code]);

        $this->assertSame(['success', 'coupon_invalid'], [$first->json('coupon'), $second->json('coupon')]);
        $use = DB::table('coupon_redemptions')->sole();
        $this->assertSame([$code, 5, 25.0], [$use->coupon_code, (int) $use->customer_id, (float) $use->discount]);
        Schema::dropIfExists(CouponRedemption::TABLE);
        CouponAllowance::forget();
    }

    /** A coupon a campaign names is taken while that campaign is live and at no other time, with the coupon limits off as they ship (i:357). */
    #[DataProvider('tills')]
    public function test_a_coupon_of_a_campaign_is_taken_only_while_the_campaign_is_live(string $till): void
    {
        $this->buildTheCampaignTables();
        $this->counterOf($till);
        $campaign = $this->giveTheCouponToACampaign(code: $this->codeOf($till), status: ExperienceCampaign::STATUS_PAUSED);
        $answer = fn (): string => $this->actingAtTill($till)->postJson($this->couponUrl($till), ['coupon_code' => $this->codeOf($till)])->assertOk()->json('coupon');

        $paused = $answer();
        $campaign->update(['status' => ExperienceCampaign::STATUS_ACTIVE]);
        $live = $answer();
        $this->dropTheCampaignTables();

        $this->assertSame(['coupon_invalid', 'success'], [$paused, $live]);
    }
}
