<?php

namespace Tests\Feature\Coupon;

use App\Models\User;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\EventRecorder;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use Tests\Feature\Address\StorefrontTestCase;

/**
 * The minimum-order boundary of a coupon, in SAR, as the Saudi storefront applies it.
 *
 * One rule serves both channels: OrderManager::getTotalCouponAmount() (app/Utils/OrderManager.php:502), called by the web coupon
 * form (app/Http/Controllers/Web/CouponController.php:23) and by the customer API (app/Http/Controllers/RestAPI/v1/CouponController.php:104).
 * Its minimum clause is `min_purchase > eligible subtotal` (app/Utils/OrderManager.php:598): a subtotal below the minimum is refused,
 * a subtotal equal to it or above it passes, provided the other coupon conditions hold.
 *
 * The eligible subtotal is the cart price less the product discount, times the quantity; the two discount tests cover that. The coupons
 * table is INFERRED: the installation dump is not in the repository. Its base columns come from the Coupon model and the code that reads
 * them; the columns the migrations added are reproduced as written. These tests prove this rule on those tables, not on the live schema.
 *
 * Translations: the messages on the paths tested are defined in resources/lang/en/messages.php, so translate() writes nothing on them.
 * An empty cart is not tested. That branch (app/Utils/OrderManager.php:547-553) asks for Please_add_item_to_cart, which no language file
 * defines, so translate() would append it to the tracked language files. The digest guard in tearDown() runs before the base class
 * removes its placeholder keys, so a write cannot be hidden by that cleanup.
 */
class CouponMinimumPurchaseBoundaryTest extends StorefrontTestCase
{
    private const COUPON_CODE = 'SAVE10SAR';
    private const DISCOUNT_SAR = 10;
    private const MINIMUM_SAR = 100;
    private const NOT_REACHED = 'Minimum purchase amount not reached for this coupon.';
    private const LARGER_THAN_THE_ITEMS = "This coupon's discount is more than the items it applies to, so it cannot be used on this cart.";
    private const APPLIED = 'Coupon applied successfully!';

    /** The two sentences a coupon carrying a figure below zero is refused with; see the two cases that name them. */
    private const NOT_VALID = 'Coupon not valid';

    private const NOT_VALID_FOR_THIS_USER = 'Sorry this coupon is not valid for this user!';

    /** @var array<string, string> */
    private array $languageFileDigests = [];

    private MockInterface $analyticsRecorder;

    protected function setUp(): void
    {
        parent::setUp();

        App::setLocale('en');
        $this->createCheckoutPageTables();
        Schema::create(table: 'coupons', callback: function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('code')->nullable();
            $table->string('coupon_type')->nullable();
            $table->string('discount_type')->nullable();
            $table->decimal(column: 'discount', total: 18, places: 12)->default(0);
            $table->decimal(column: 'min_purchase', total: 18, places: 12)->default(0);
            $table->decimal(column: 'max_discount', total: 18, places: 12)->default(0);
            $table->date('start_date')->nullable();
            $table->date('expire_date')->nullable();
            $table->boolean('status')->default(true);
            $table->string('added_by')->default('admin');
            $table->string('coupon_bearer')->default('inhouse');
            $table->bigInteger('seller_id')->nullable();
            $table->bigInteger('customer_id')->nullable();
            $table->integer('limit')->nullable();
            $table->timestamps();
        });
        Schema::table(table: 'orders', callback: function (Blueprint $table) {
            $table->string('coupon_code')->nullable();
            $table->string('order_group_id')->nullable();
        });
        Schema::table(table: 'products', callback: function (Blueprint $table) {
            $table->decimal(column: 'discount', total: 16, places: 2)->default(0);
            $table->string('discount_type')->nullable();
        });
        $this->useThrowawayPassportKeys();
        $this->analyticsRecorder = $this->mock(EventRecorder::class);
        $this->app->forgetInstance(Analytics::class);

        $this->languageFileDigests = $this->digestsOfLanguageFiles();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->languageFileDigests !== []) {
                $this->assertSame(
                    $this->languageFileDigests,
                    $this->digestsOfLanguageFiles(),
                    'a file under resources/lang changed during the test: translate() wrote it, or another process edited the same working tree',
                );
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_a_cart_below_the_minimum_is_refused_with_the_minimum_message(): void
    {
        $this->shopperWithCart(subtotal: 99);
        $this->saudiCouponOfTenRiyals();

        $result = OrderManager::getTotalCouponAmount(request: request(), couponCode: self::COUPON_CODE);

        $this->assertFalse($result['status']);
        $this->assertSame(self::NOT_REACHED, $result['messages']);
        $this->assertFalse(session()->has('coupon_code'));
    }

    public function test_a_cart_equal_to_the_minimum_is_accepted_with_the_discount(): void
    {
        $this->shopperWithCart(subtotal: 100);
        $this->saudiCouponOfTenRiyals();

        $result = OrderManager::getTotalCouponAmount(request: request(), couponCode: self::COUPON_CODE);

        $this->assertTrue($result['status']);
        $this->assertSame(self::APPLIED, $result['messages']);
        $this->assertEquals(self::DISCOUNT_SAR, $result['discount']);
        $this->assertSame(self::COUPON_CODE, session('coupon_code'));
    }

    public function test_a_cart_above_the_minimum_is_accepted_with_the_discount(): void
    {
        $this->shopperWithCart(subtotal: 120);
        $this->saudiCouponOfTenRiyals();

        $result = OrderManager::getTotalCouponAmount(request: request(), couponCode: self::COUPON_CODE);

        $this->assertTrue($result['status']);
        $this->assertSame(self::APPLIED, $result['messages']);
        $this->assertEquals(self::DISCOUNT_SAR, $result['discount']);
        $this->assertSame(self::COUPON_CODE, session('coupon_code'));
    }

    /**
     * REWRITTEN to the corrected behaviour, and this is not a regression.
     *
     * This test used to pin the defect and said so itself -- "Current copy, characterized and not endorsed: a fixed discount above the cart
     * is refused under the minimum message even when the minimum is met" -- with the old assertion being
     * `assertSame(self::NOT_REACHED, $result['messages'])`. I1-11.6 fixed exactly that: a refusal now names its OWN rule instead of blaming
     * the minimum, so a cart of 40 that MEETS a minimum of 30 is refused because the discount of 50 is larger than the items it applies
     * to, and the shopper is told that rather than being told to spend more when spending more was never the problem.
     *
     * The old assertion is quoted above rather than deleted, per this programme's rule: a test that pins a defect becomes wrong the moment
     * somebody fixes the defect, and the answer is to rewrite it to the corrected behaviour and never to restore the defect to make it
     * pass. What is now UNPINNED: nothing. The minimum's own precedence is still pinned by the tests above and below this one, and that a
     * cart BELOW the minimum still gets the minimum's message is what keeps the two rules apart.
     */
    public function test_a_fixed_discount_above_the_cart_is_refused_by_its_own_rule_and_not_by_the_minimum(): void
    {
        $this->shopperWithCart(subtotal: 40);
        $this->saudiCouponOfTenRiyals(overrides: ['min_purchase' => 30, 'discount' => 50]);

        $result = OrderManager::getTotalCouponAmount(request: request(), couponCode: self::COUPON_CODE);

        $this->assertFalse($result['status']);
        $this->assertSame(self::LARGER_THAN_THE_ITEMS, $result['messages'], 'the cart meets the minimum, so the minimum is not what refused it');
        $this->assertNotSame(self::NOT_REACHED, $result['messages'], 'and it is no longer blamed on the minimum');
    }

    /**
     * A coupon whose DISCOUNT is below zero, which until this round every one of the six screens that write a coupon would store as typed
     * (`Coupon::MONEY_FIGURE_RULES`, the six writers of `coupons.discount`).
     *
     * It is not a discount the customer is given and it is not money lost: `getTotalCouponAmount()` files nothing and moves nothing unless
     * `$discount > 0`, so the cart falls past that condition to `coupon_not_valid`. What the operator had made was a coupon the panel lists
     * as live, which every customer who types its code is refused -- and the sentence they get names nothing they can act on. This is the
     * consequence the writers' new rules exist to prevent, pinned here in the one place that decides it.
     */
    public function test_a_coupon_whose_discount_is_below_zero_is_refused_at_every_cart(): void
    {
        $this->shopperWithCart(subtotal: 120);
        $this->saudiCouponOfTenRiyals(overrides: ['discount' => -10]);

        $result = OrderManager::getTotalCouponAmount(request: request(), couponCode: self::COUPON_CODE);

        $this->assertFalse($result['status'], 'a coupon that takes less than nothing off was applied');
        $this->assertSame(self::NOT_VALID, $result['messages']);
        $this->assertFalse(session()->has('coupon_discount'), 'and nothing was put in the session for the checkout to read');
    }

    /**
     * And a coupon whose per-customer LIMIT is below zero, the fourth of the four figures those screens wrote unchecked
     * (`Coupon::USES_PER_CUSTOMER_RULES`).
     *
     * The eligibility read is `limit > uses so far`, and a count of uses starts at zero, so a negative limit is never greater than it. The
     * customer is told the coupon is not valid FOR THEM, which is a different sentence from the one above and equally impossible to act on:
     * it is not valid for anybody.
     */
    public function test_a_coupon_whose_use_limit_is_below_zero_is_refused_to_every_customer(): void
    {
        $this->shopperWithCart(subtotal: 120);
        $this->saudiCouponOfTenRiyals(overrides: ['limit' => -1]);

        $result = OrderManager::getTotalCouponAmount(request: request(), couponCode: self::COUPON_CODE);

        $this->assertFalse($result['status'], 'a coupon nobody may use was applied');
        $this->assertSame(self::NOT_VALID_FOR_THIS_USER, $result['messages']);
    }

    public function test_the_minimum_applies_to_the_subtotal_after_a_flat_product_discount(): void
    {
        $this->shopperWithCart(subtotal: 110, productDiscount: 10, productDiscountType: 'flat');
        $this->saudiCouponOfTenRiyals();

        $result = OrderManager::getTotalCouponAmount(request: request(), couponCode: self::COUPON_CODE);

        $this->assertTrue($result['status']);
        $this->assertEquals(100, $result['total_cart_amount']);
    }

    public function test_a_list_price_above_the_minimum_is_refused_when_the_discounted_subtotal_is_below_it(): void
    {
        $this->shopperWithCart(subtotal: 109, productDiscount: 10, productDiscountType: 'flat');
        $this->saudiCouponOfTenRiyals();

        $result = OrderManager::getTotalCouponAmount(request: request(), couponCode: self::COUPON_CODE);

        $this->assertFalse($result['status']);
        $this->assertSame(self::NOT_REACHED, $result['messages']);
    }

    public function test_the_web_coupon_form_refuses_a_cart_below_the_minimum_with_the_same_message(): void
    {
        $this->shopperWithCart(subtotal: 99);
        $this->saudiCouponOfTenRiyals();
        $this->analyticsRecorder->shouldReceive('record')->once();

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post(uri: route(name: 'coupon.apply'), data: ['code' => self::COUPON_CODE])
            ->assertOk()
            ->assertExactJson(['status' => 0, 'messages' => ['0' => self::NOT_REACHED]]);
    }

    public function test_the_web_coupon_form_accepts_a_cart_equal_to_the_minimum(): void
    {
        $this->shopperWithCart(subtotal: 100);
        $this->saudiCouponOfTenRiyals();
        $this->analyticsRecorder->shouldReceive('record')->once();

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post(uri: route(name: 'coupon.apply'), data: ['code' => self::COUPON_CODE])
            ->assertOk()
            ->assertExactJson(['status' => 1, 'messages' => self::APPLIED]);
    }

    public function test_the_web_coupon_form_accepts_a_cart_above_the_minimum(): void
    {
        $this->shopperWithCart(subtotal: 120);
        $this->saudiCouponOfTenRiyals();
        $this->analyticsRecorder->shouldReceive('record')->once();

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post(uri: route(name: 'coupon.apply'), data: ['code' => self::COUPON_CODE])
            ->assertOk()
            ->assertExactJson(['status' => 1, 'messages' => self::APPLIED]);
    }

    public function test_the_customer_api_refuses_a_cart_below_the_minimum_with_the_same_message(): void
    {
        $customer = $this->shopperWithCart(subtotal: 99);
        $this->saudiCouponOfTenRiyals();
        $this->analyticsRecorder->shouldReceive('record')->once();

        $response = $this->actingAs(user: $customer, guard: 'api')->getJson('/api/v1/coupon/apply?code=' . self::COUPON_CODE);

        $response->assertStatus(202);
        $this->assertSame(self::NOT_REACHED, $response->json());
    }

    public function test_the_customer_api_accepts_a_cart_equal_to_the_minimum(): void
    {
        $customer = $this->shopperWithCart(subtotal: 100);
        $this->saudiCouponOfTenRiyals();
        $this->analyticsRecorder->shouldReceive('record')->once();

        $response = $this->actingAs(user: $customer, guard: 'api')->getJson('/api/v1/coupon/apply?code=' . self::COUPON_CODE);

        $response->assertOk();
        $this->assertEquals(self::DISCOUNT_SAR, $response->json('coupon_discount'));
        $this->assertSame('discount_on_purchase', $response->json('coupon_type'));
    }

    public function test_the_customer_api_accepts_a_cart_above_the_minimum(): void
    {
        $customer = $this->shopperWithCart(subtotal: 120);
        $this->saudiCouponOfTenRiyals();
        $this->analyticsRecorder->shouldReceive('record')->once();

        $response = $this->actingAs(user: $customer, guard: 'api')->getJson('/api/v1/coupon/apply?code=' . self::COUPON_CODE);

        $response->assertOk();
        $this->assertEquals(self::DISCOUNT_SAR, $response->json('coupon_discount'));
        $this->assertSame('discount_on_purchase', $response->json('coupon_type'));
    }

    /** A signed-in customer with one checked, active, in-house product priced at the given SAR amount, optionally with a product discount. */
    private function shopperWithCart(int|float $subtotal, int|float $productDiscount = 0, ?string $productDiscountType = null): User
    {
        $customer = $this->signIn($this->makeCustomer());

        DB::table('products')->insert([
            'id' => 1, 'name' => 'Paracetamol 500 mg', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => $subtotal,
            'discount' => $productDiscount, 'discount_type' => $productDiscountType,
        ]);
        DB::table('carts')->insert([
            'customer_id' => $customer->id, 'is_guest' => false, 'cart_group_id' => 'group-sar', 'product_id' => 1, 'product_type' => 'physical',
            'quantity' => 1, 'price' => $subtotal, 'discount' => 0, 'seller_id' => null, 'seller_is' => 'admin', 'is_checked' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $customer;
    }

    /** A coupon that gives 10 SAR off a cart of at least 100 SAR, usable once, for every seller and every customer. */
    private function saudiCouponOfTenRiyals(array $overrides = []): void
    {
        DB::table('coupons')->insert($overrides + [
            'title' => 'Ten riyals off', 'code' => self::COUPON_CODE, 'coupon_type' => 'discount_on_purchase', 'discount_type' => 'amount',
            'discount' => self::DISCOUNT_SAR, 'min_purchase' => self::MINIMUM_SAR, 'max_discount' => 0,
            'start_date' => now()->subDay()->toDateString(), 'expire_date' => now()->addYear()->toDateString(), 'status' => 1,
            'added_by' => 'admin', 'coupon_bearer' => 'inhouse', 'seller_id' => 0, 'customer_id' => 0, 'limit' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * The api guard needs Passport keys. They are generated in memory for each test. BuildsApiAddressSchema::useThrowawayPassportKeys()
     * does the same but caches one pair per run; it is not composed here because that trait is not part of this storefront harness.
     */
    private function useThrowawayPassportKeys(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);

        config(['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']]);
    }

    /** @return array<string, string> */
    private function digestsOfLanguageFiles(): array
    {
        $digests = [];
        foreach (glob(base_path('resources/lang/*/*.php')) ?: [] as $file) {
            $digests[$file] = md5_file($file);
        }

        return $digests;
    }
}
