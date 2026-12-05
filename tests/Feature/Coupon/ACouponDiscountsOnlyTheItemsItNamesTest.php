<?php

namespace Tests\Feature\Coupon;

use App\Models\User;
use App\Services\Coupon\CouponEligibleItems;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsCouponCheckoutWorld;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontCouponWorld;

/**
 * I1-13: a coupon limited to chosen products, categories or brands discounts only those lines.
 *
 * **What `coupons` could say, and what it could not.** `seller_id` is the only eligibility a coupon has ever carried -- null for the
 * shop's own goods, 0 for every seller, an id for one seller. So the eligible subtotal `OrderManager::getTotalCouponAmount()` works a
 * discount out of was EVERY line of the matching seller, whatever was in the basket: a campaign for one brand discounted the whole cart,
 * and the plan's rule that each store has its own eligible items had nowhere to be written down at all.
 *
 * The cart these cases use is the shop's own 100 and a vendor's 60, with a coupon of 10 per cent that every seller's lines pass, so the
 * SELLER rule narrows nothing and every figure below is attributable to the item rule alone: 16 for the whole cart, 10 for the shop's
 * line, 6 for the vendor's.
 *
 * **Three kinds, read as a union.** A coupon naming a brand and a product covers a line of either, which is what an operator who names
 * two things means. A category is matched at every level a product is filed under, because `products.category_ids` carries the category,
 * the sub-category and the sub-sub-category, and an operator who chooses a top-level category means the products beneath it.
 *
 * **The dormancy is the first test and the one that matters most**: with `gcc.coupons.eligible_items.enabled` off -- which is how the
 * platform ships -- a coupon carrying a rule discounts exactly what it discounts today, and a Saudi cart's figure does not move by a
 * halala. An empty rule is not an empty coupon either: no rule, a rule naming nothing, and a rule nobody can decode all cover every line
 * the seller rule already covered, because a decode failure must not stop a discount somebody was promised.
 *
 * NOT built here, and not claimed: the admin screen that WRITES the rule. The column is additive and nothing in the panel fills it yet,
 * so the only way a coupon carries a rule today is for an operator or a migration to put one there.
 *
 * Engines: SQLite (PHP 8.3) and MariaDB 10.11.14 (`phpunit.mysql.xml`, database `pharmacy_testing_id`).
 */
class ACouponDiscountsOnlyTheItemsItNamesTest extends ApiAddressTestCase
{
    use BuildsCouponCheckoutWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;

    private const CODE = 'BRAND10';

    private const BRAND_OF_THE_SHOPS_PRODUCT = 4;

    private const CATEGORY_OF_THE_SHOPS_PRODUCT = 11;

    private const SUB_CATEGORY_OF_THE_SHOPS_PRODUCT = 12;

    /** Ten per cent of the whole cart: the shop's 100 and the vendor's 60. */
    private const WHOLE_CART = 16.0;

    /** Ten per cent of the shop's line alone. */
    private const THE_SHOPS_LINE = 10.0;

    /** Ten per cent of the vendor's line alone. */
    private const THE_VENDORS_LINE = 6.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCouponCheckoutWorld();
        (require database_path('migrations/2027_01_21_100001_add_eligible_items_to_coupons_table.php'))->up();
        CouponEligibleItems::forget();
        $this->fileTheShopsProductUnderABrandAndACategory();
    }

    protected function tearDown(): void
    {
        CouponEligibleItems::forget();

        parent::tearDown();
    }

    // ---- dormancy ---------------------------------------------------------------------------------------------------------------------

    public function test_the_switch_ships_off(): void
    {
        self::assertFalse(CouponEligibleItems::isOn());
        self::assertFalse(CouponEligibleItems::applies());
    }

    public function test_with_it_off_a_coupon_that_names_one_product_still_discounts_the_whole_cart(): void
    {
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::PRODUCTS => [self::IN_HOUSE_PRODUCT]]);

        $this->assertCouponApplied(self::WHOLE_CART, $this->applyTheCoupon($customer, self::CODE));
    }

    public function test_with_it_off_the_rule_is_not_even_read(): void
    {
        $this->aCouponFor([CouponEligibleItems::PRODUCTS => [self::IN_HOUSE_PRODUCT]]);
        $coupon = DB::table('coupons')->where('code', self::CODE)->first();

        self::assertNull(CouponEligibleItems::ruleOf($coupon));
        self::assertNull(CouponEligibleItems::coveredProductIds($coupon, [self::IN_HOUSE_PRODUCT, self::VENDOR_PRODUCT]));
    }

    // ---- the three kinds --------------------------------------------------------------------------------------------------------------

    public function test_a_coupon_that_names_one_product_discounts_only_that_line(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::PRODUCTS => [self::IN_HOUSE_PRODUCT]]);

        $this->assertCouponApplied(self::THE_SHOPS_LINE, $this->applyTheCoupon($customer, self::CODE));
    }

    public function test_a_coupon_that_names_one_brand_discounts_only_the_lines_of_that_brand(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::BRANDS => [self::BRAND_OF_THE_SHOPS_PRODUCT]]);

        $this->assertCouponApplied(self::THE_SHOPS_LINE, $this->applyTheCoupon($customer, self::CODE));
    }

    public function test_a_coupon_that_names_one_category_discounts_only_the_lines_filed_under_it(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::CATEGORIES => [self::CATEGORY_OF_THE_SHOPS_PRODUCT]]);

        $this->assertCouponApplied(self::THE_SHOPS_LINE, $this->applyTheCoupon($customer, self::CODE));
    }

    public function test_a_category_is_matched_at_every_level_a_product_is_filed_under(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::CATEGORIES => [self::SUB_CATEGORY_OF_THE_SHOPS_PRODUCT]]);

        // A product carries its sub-category too, and an operator who chooses one means the products beneath it.
        $this->assertCouponApplied(self::THE_SHOPS_LINE, $this->applyTheCoupon($customer, self::CODE));
    }

    public function test_the_other_sellers_line_can_be_the_one_that_is_named(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::PRODUCTS => [self::VENDOR_PRODUCT]]);

        $this->assertCouponApplied(self::THE_VENDORS_LINE, $this->applyTheCoupon($customer, self::CODE));
    }

    public function test_the_three_kinds_are_a_union_and_not_an_intersection(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([
            CouponEligibleItems::PRODUCTS => [self::VENDOR_PRODUCT],
            CouponEligibleItems::BRANDS => [self::BRAND_OF_THE_SHOPS_PRODUCT],
        ]);

        // A line of EITHER is covered, which is what an operator who names two things means.
        $this->assertCouponApplied(self::WHOLE_CART, $this->applyTheCoupon($customer, self::CODE));
    }

    // ---- a rule that covers nothing, and a rule that is no rule ------------------------------------------------------------------------

    public function test_a_coupon_whose_items_are_not_in_the_cart_is_refused_rather_than_discounting_nothing_silently(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::PRODUCTS => [9999]]);

        $this->applyTheCoupon($customer, self::CODE)->assertStatus(202);
        self::assertSame(0.0, (float) session('coupon_discount'), 'nothing in the cart is eligible, so nothing is discounted');
    }

    public function test_a_coupon_with_no_rule_discounts_every_line_as_it_always_did(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor(null);

        $this->assertCouponApplied(self::WHOLE_CART, $this->applyTheCoupon($customer, self::CODE));
    }

    public function test_a_rule_that_names_nothing_and_a_rule_nobody_can_decode_both_cover_every_line(): void
    {
        $this->askTheItemRule();

        foreach ([json_encode([CouponEligibleItems::PRODUCTS => []]), '{not json', '', 'null'] as $stored) {
            DB::table('coupons')->where('code', self::CODE)->delete();
            $this->aCouponFor(null);
            DB::table('coupons')->where('code', self::CODE)->update([CouponEligibleItems::COLUMN => $stored]);

            $customer = $this->aShopperWithBothLines();

            // A stored rule of [$stored] must not stop a discount somebody was promised.
            $this->assertCouponApplied(self::WHOLE_CART, $this->applyTheCoupon($customer, self::CODE));
        }
    }

    // ---- the figure that is written onto the ORDER ------------------------------------------------------------------------------------

    public function test_the_order_the_checkout_writes_carries_the_narrowed_discount(): void
    {
        $this->askTheItemRule();
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::PRODUCTS => [self::IN_HOUSE_PRODUCT]]);

        $this->placeTheOrder($customer, self::CODE)->assertOk();

        $given = array_sum(array_map(static fn (object $order): float => (float) $order->discount_amount, $this->ordersOf($customer)));

        self::assertEqualsWithDelta(
            self::THE_SHOPS_LINE,
            $given,
            0.000001,
            'the function whose answer is written onto the order asks the same rule as the one that quoted it',
        );
    }

    public function test_with_the_switch_off_the_same_checkout_writes_the_figure_it_writes_today(): void
    {
        $customer = $this->aShopperWithBothLines();
        $this->aCouponFor([CouponEligibleItems::PRODUCTS => [self::IN_HOUSE_PRODUCT]]);

        $this->placeTheOrder($customer, self::CODE)->assertOk();

        $given = array_sum(array_map(static fn (object $order): float => (float) $order->discount_amount, $this->ordersOf($customer)));

        self::assertEqualsWithDelta(self::WHOLE_CART, $given, 0.000001);
    }

    // ---- the migration ----------------------------------------------------------------------------------------------------------------

    public function test_the_rollback_is_refused_while_a_coupon_says_what_it_applies_to(): void
    {
        $this->aCouponFor([CouponEligibleItems::PRODUCTS => [self::IN_HOUSE_PRODUCT]]);

        $this->expectExceptionMessage('Coupons name the items they apply to');
        (require database_path('migrations/2027_01_21_100001_add_eligible_items_to_coupons_table.php'))->down();
    }

    // ---- the world --------------------------------------------------------------------------------------------------------------------

    private function askTheItemRule(): void
    {
        config([CouponEligibleItems::SETTING => true]);
        CouponEligibleItems::forget();
    }

    private function aShopperWithBothLines(): User
    {
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, self::IN_HOUSE_PRODUCT, self::VENDOR_PRODUCT);

        return $customer;
    }

    /** @param array<string, list<int>>|null $rule */
    private function aCouponFor(?array $rule): void
    {
        $attributes = [
            'coupon_type' => 'discount_on_purchase',
            'discount_type' => 'percentage',
            'discount' => 10,
            'max_discount' => 1000,
            'min_purchase' => 5,
            'seller_id' => 0,
            'limit' => 5,
        ];

        if ($rule !== null) {
            $attributes[CouponEligibleItems::COLUMN] = json_encode($rule);
        }

        $this->giveCoupon(self::CODE, null, $attributes);
    }

    /** The shop's own product gets a brand and a category tree; the vendor's keeps neither, so a rule about either names one line. */
    private function fileTheShopsProductUnderABrandAndACategory(): void
    {
        /*
         * Two things the catalogue needs before a product may carry a brand at all, and both are about `Product::active()` rather than
         * about coupons. With the `product_brand` setting OFF that scope answers `whereNull('brand_id')` -- a product that names a brand
         * is not in the catalogue AT ALL -- and with it on, the brand's own row has to exist and be active. This world ships with the
         * setting unset and with no `brands` table, so without both of these a brand id would take the product out of the catalogue and
         * these cases would measure an empty cart rather than a narrowed discount.
         */
        $this->setSetting(type: 'product_brand', value: '1');

        if (!Schema::hasTable('brands')) {
            Schema::create('brands', static function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('slug')->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        DB::table('brands')->updateOrInsert(['id' => self::BRAND_OF_THE_SHOPS_PRODUCT], ['name' => 'The brand', 'slug' => 'the-brand', 'status' => 1]);

        DB::table('products')->where('id', self::IN_HOUSE_PRODUCT)->update([
            'brand_id' => self::BRAND_OF_THE_SHOPS_PRODUCT,
            'category_ids' => json_encode([
                ['id' => (string) self::CATEGORY_OF_THE_SHOPS_PRODUCT, 'position' => 1],
                ['id' => (string) self::SUB_CATEGORY_OF_THE_SHOPS_PRODUCT, 'position' => 2],
            ]),
        ]);
    }
}
