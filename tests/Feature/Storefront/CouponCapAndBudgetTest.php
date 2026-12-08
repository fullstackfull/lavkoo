<?php

namespace Tests\Feature\Storefront;

use App\Models\User;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponRedemption;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontResolver;
use App\Utils\OrderManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsCouponCheckoutWorld;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontCouponWorld;

/**
 * I1-14: a coupon has a total cap and a spending budget, its redemptions are recorded rather than counted, and its per-customer limit can
 * be counted within one market.
 *
 * `coupons.limit` is the PER-CUSTOMER limit and always has been, and a redemption was a COUNT over `orders` grouped by `order_group_id`
 * ({@see OrderManager::countCouponUses}). That count answers the per-customer limit and nothing else: it carries no market, so a
 * limit cannot be counted per store (Q-04) without re-reading every order's storefront; it carries no amount, so the discount a coupon has
 * given away is written nowhere; and nothing anywhere caps how many times a coupon may be redeemed in total, so a code that leaks costs
 * whatever the campaign's traffic decides.
 *
 * Everything here goes through the two real routes a customer reaches a coupon by -- the apply route and the checkout -- on the world
 * {@see CouponBehaviourPinsTest} pins today's behaviour on: one in-house product of 100, 25 of shipping, no storefront switch on.
 *
 * **The first test is the dormancy and it is the one that matters most**: with `gcc.coupons.limits.enabled` off, which is how this ships, a
 * coupon carrying a cap of 1 and a budget of 1 is redeemed again and again and no ledger row is written. The switch is what makes any of
 * the rest true.
 *
 * **What this file does not prove, and where it now IS proved.** The cap and the budget are read here where every other coupon refusal is
 * read -- the eligibility functions, before the order's money is computed -- so two checkouts that both read the last remaining use before
 * either records it would both be granted the discount by THIS read. The ledger's unique key makes the RECORDED count exact (the replay
 * case below), and `coupon_redemption_group_unique` is what two checkouts of ONE order group contend on; neither makes the grant atomic.
 * On the owner's decision of 2026-11-26 that is closed inside the order's transaction, under a lock on the coupon's row, by
 * {@see \App\Services\Coupon\CouponGrant}: the rules and the refusal reaching the customer are {@see CouponGrantIsAtomicTest}, and the
 * race itself -- two independent connections against MariaDB -- is {@see \Tests\Feature\Concurrency\CouponGrantConcurrencyTest}.
 */
class CouponCapAndBudgetTest extends ApiAddressTestCase
{
    use BuildsCouponCheckoutWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCouponCheckoutWorld();
        (require database_path('migrations/2027_01_08_100000_create_coupon_redemptions_table.php'))->up();
        (require database_path('migrations/2027_01_08_100100_add_cap_and_budget_to_coupons_table.php'))->up();
        CouponAllowance::forget();
    }

    protected function tearDown(): void
    {
        // Built from its real migration, so it is put back: a table a class drops or leaves behind is taken from every class after it.
        Schema::dropIfExists('coupon_redemptions');
        CouponAllowance::forget();
        CouponCountry::flush();

        parent::tearDown();
    }

    // ---- dormancy --------------------------------------------------------------------------------------------------------------------

    public function test_with_the_switch_off_a_cap_and_a_budget_are_not_read_and_no_redemption_is_recorded(): void
    {
        $this->giveCoupon(code: 'CAPPED', country: null, attributes: ['discount' => 5, 'total_uses_limit' => 1, 'budget' => 1]);

        $this->redeemItOnce($this->makeCustomer(), 'CAPPED');
        $this->redeemItOnce($this->makeCustomer(), 'CAPPED');
        $this->redeemItOnce($this->makeCustomer(), 'CAPPED');

        $this->assertSame(3, DB::table('orders')->where('coupon_code', 'CAPPED')->count(), 'every one of them took the coupon');
        $this->assertSame(0, DB::table('coupon_redemptions')->count(), 'and the ledger is empty, because nothing writes it');
    }

    /** And a coupon that names no cap and no budget is unlimited WITH the switch on, which is every coupon that exists. */
    public function test_a_coupon_with_no_cap_and_no_budget_is_unlimited_with_the_switch_on(): void
    {
        $this->switchTheLimitsOn();
        $this->giveCoupon(code: 'OPEN', country: null, attributes: ['discount' => 5]);

        $this->redeemItOnce($this->makeCustomer(), 'OPEN');
        $this->redeemItOnce($this->makeCustomer(), 'OPEN');

        $this->assertSame(2, DB::table('orders')->where('coupon_code', 'OPEN')->count());
        $this->assertSame(2, DB::table('coupon_redemptions')->count(), 'the redemptions are recorded even where nothing limits them');
    }

    // ---- the ledger ------------------------------------------------------------------------------------------------------------------

    public function test_a_redemption_records_the_coupon_the_group_the_customer_and_the_discount(): void
    {
        $this->switchTheLimitsOn();
        $couponId = $this->giveCoupon(code: 'FIVE', country: null, attributes: ['discount' => 5]);
        $customer = $this->makeCustomer();

        $this->redeemItOnce($customer, 'FIVE');

        $row = DB::table('coupon_redemptions')->first();
        $this->assertSame($couponId, (int) $row->coupon_id);
        $this->assertSame('FIVE', $row->coupon_code);
        $this->assertSame($customer->id, (int) $row->customer_id);
        $this->assertSame(DB::table('orders')->value('order_group_id'), $row->order_group_id);
        $this->assertEqualsWithDelta(5.0, (float) $row->discount, 0.000001);
        // The VALUE and not its spelling: SQLite answers a SUM over decimal(18,12) as a number and MariaDB as '5.000000000000'.
        $this->assertEqualsWithDelta(5.0, (float) CouponRedemption::spent($couponId), 0.000001);
    }

    /**
     * A GUEST's redemption is the coupon's and nobody's: the ledger's `customer_id` is the column the per-customer limit is counted on, and
     * a guest order's `orders.customer_id` is an id from `guest_users`' own counter, whose floor is 1 exactly as the customers' is. Writing
     * it here would spend the allowance of whichever registered customer happens to hold the same number.
     *
     * The record is taken as the order's own transaction takes it, on an order the real checkout wrote and a guest copy of it, because
     * there is no guest route in this world; what the guest checkout decides is `is_guest`, and that is the column being read.
     */
    public function test_a_guests_redemption_records_no_customer_and_leaves_the_allowance_of_the_customer_whose_id_it_shares(): void
    {
        $this->switchTheLimitsOn();
        $couponId = $this->giveCoupon(code: 'FIVE', country: null, attributes: ['discount' => 5, 'limit' => 1]);
        $stranger = $this->makeCustomer();
        $this->redeemItOnce($stranger, 'FIVE');
        $customer = $this->makeCustomer();

        $guestOrderId = $this->aGuestsOrderUnder(customerId: $customer->id, copyOf: (int) DB::table('orders')->value('id'), couponCode: 'FIVE');
        CouponRedemption::record($guestOrderId);

        $guestGroup = DB::table('orders')->where('id', $guestOrderId)->value('order_group_id');
        $this->assertNull(DB::table('coupon_redemptions')->where('order_group_id', $guestGroup)->value('customer_id'), 'a guest checkout has no customer, so the redemption records none');
        $this->assertSame(0, CouponRedemption::usesByCustomer(customerId: $customer->id, couponCode: 'FIVE'), 'and it counts against the personal limit of nobody');
        $this->assertSame(2, CouponRedemption::totalUses($couponId), 'while the coupon itself is two redemptions nearer whatever cap it is given');
        $this->assertEqualsWithDelta(10.0, (float) CouponRedemption::spent($couponId), 0.000001, 'and its discount is money the coupon has given away');

        $this->fillTheCart($customer, self::IN_HOUSE_PRODUCT);
        $this->applyTheCoupon(customer: $customer, code: 'FIVE')->assertOk();
    }

    /** One order GROUP is one redemption, so a checkout of two vendors writes one row -- and its discount is the group's, not one order's. */
    public function test_a_checkout_of_two_vendors_is_one_redemption_carrying_the_whole_groups_discount(): void
    {
        $this->switchTheLimitsOn();
        $couponId = $this->giveCoupon(code: 'BOTH', country: null, attributes: ['discount' => 5, 'coupon_type' => 'discount_on_purchase', 'seller_id' => 0]);
        $customer = $this->makeCustomer();
        $this->fillTheCart($customer, self::IN_HOUSE_PRODUCT, self::VENDOR_PRODUCT);
        $this->applyTheCoupon(customer: $customer, code: 'BOTH')->assertOk();
        $this->placeTheOrder(customer: $customer, code: 'BOTH')->assertOk();

        $this->assertSame(2, DB::table('orders')->where('coupon_code', 'BOTH')->count(), 'two orders under one group');
        $this->assertSame(1, DB::table('coupon_redemptions')->count(), 'and one redemption');
        $this->assertEqualsWithDelta(
            (float) DB::table('orders')->where('coupon_code', 'BOTH')->sum('discount_amount'),
            (float) CouponRedemption::spent($couponId),
            0.000001,
            'the spend is the whole group\'s discount, counted once',
        );
    }

    /**
     * A replayed order group writes nothing further.
     *
     * MEASURED, and recorded rather than claimed: what this proves is the PHP guard in `updateOrInsert`, which reads the pair and then
     * inserts or updates. Replacing the unique key with a plain index in the migration leaves this case GREEN, because one process never
     * contends with itself. The KEY is what two concurrent writers contend on, and that is the test below.
     */
    public function test_recording_the_same_order_group_again_writes_nothing_further(): void
    {
        $this->switchTheLimitsOn();
        $couponId = $this->giveCoupon(code: 'ONCE', country: null, attributes: ['discount' => 5]);
        $this->redeemItOnce($this->makeCustomer(), 'ONCE');
        $spent = CouponRedemption::spent($couponId);

        CouponRedemption::record(DB::table('orders')->value('id'));
        CouponRedemption::record(DB::table('orders')->value('id'));

        $this->assertSame(1, DB::table('coupon_redemptions')->count());
        $this->assertSame($spent, CouponRedemption::spent($couponId), 'and the spend did not grow');
    }

    /**
     * The live key, asserted on the table the migration built, because the replay case above cannot: two writers that have not seen each
     * other's row both insert, and the only thing that can refuse the second is the database.
     *
     * The rows are inserted directly, which is the one place in this file that does not go through a route -- there is no way to make two
     * processes race from inside one test, and a second `insert()` of the same pair is what the loser of such a race does.
     */
    public function test_the_ledgers_own_key_refuses_a_second_row_for_the_same_coupon_and_order_group(): void
    {
        $row = ['coupon_id' => 1, 'coupon_code' => 'RACE', 'order_group_id' => 'one-group', 'discount' => 5, 'created_at' => now(), 'updated_at' => now()];
        DB::table('coupon_redemptions')->insert($row);

        try {
            DB::table('coupon_redemptions')->insert($row);
            $this->fail('the second insert was accepted: the unique key of coupon_redemptions is not there');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(1, DB::table('coupon_redemptions')->count(), 'one redemption per coupon and order group, enforced by the database');
        }

        // The same pair for ANOTHER coupon is a different redemption and is accepted, or the key would be refusing the wrong thing.
        DB::table('coupon_redemptions')->insert(['coupon_id' => 2] + $row);
        $this->assertSame(2, DB::table('coupon_redemptions')->count());
    }

    // ---- the total cap ---------------------------------------------------------------------------------------------------------------

    public function test_a_coupon_with_a_total_cap_refuses_the_next_redemption_whoever_asks(): void
    {
        $this->switchTheLimitsOn();
        $this->giveCoupon(code: 'TWO', country: null, attributes: ['discount' => 5, 'total_uses_limit' => 2]);
        $this->redeemItOnce($this->makeCustomer(), 'TWO');
        $this->redeemItOnce($this->makeCustomer(), 'TWO');

        $third = $this->makeCustomer();
        $this->fillTheCart($third, self::IN_HOUSE_PRODUCT);
        $this->assertCouponRefused(message: $this->fullyRedeemed(), response: $this->applyTheCoupon(customer: $third, code: 'TWO'));
        $this->placeTheOrder(customer: $third, code: 'TWO')->assertOk();

        $order = DB::table('orders')->where('customer_id', $third->id)->first();
        $this->assertSame('0', (string) $order->coupon_code, 'the order is placed without the coupon, as a refused coupon always is');
        $this->assertEqualsWithDelta(0.0, (float) $order->discount_amount, 0.000001);
        $this->assertSame(2, DB::table('coupon_redemptions')->count(), 'and no third redemption was recorded');
    }

    /** The cap counts every customer's redemptions, which is what makes it a TOTAL cap and not a second per-customer limit. */
    public function test_the_cap_is_reached_by_one_customer_as_well_as_by_several(): void
    {
        $this->switchTheLimitsOn();
        $this->giveCoupon(code: 'ONE', country: null, attributes: ['discount' => 5, 'total_uses_limit' => 1, 'limit' => 9]);
        $customer = $this->makeCustomer();
        $this->redeemItOnce($customer, 'ONE');

        $this->fillTheCart($customer, self::IN_HOUSE_PRODUCT);
        $this->assertCouponRefused(message: $this->fullyRedeemed(), response: $this->applyTheCoupon(customer: $customer, code: 'ONE'));
    }

    // ---- the budget ------------------------------------------------------------------------------------------------------------------

    public function test_a_coupon_stops_when_the_discounts_it_has_given_reach_its_budget(): void
    {
        $this->switchTheLimitsOn();
        $this->giveCoupon(code: 'BUDGET', country: null, attributes: ['discount' => 5, 'budget' => 10]);
        $this->redeemItOnce($this->makeCustomer(), 'BUDGET');
        $this->redeemItOnce($this->makeCustomer(), 'BUDGET');

        $third = $this->makeCustomer();
        $this->fillTheCart($third, self::IN_HOUSE_PRODUCT);
        $this->assertCouponRefused(message: $this->budgetSpent(), response: $this->applyTheCoupon(customer: $third, code: 'BUDGET'));
        $this->assertSame(2, DB::table('coupon_redemptions')->count());
    }

    /**
     * A budget counts MONEY and not redemptions, so a discount that would overshoot what is left is refused while a smaller one would not
     * be. 7 of a budget of 8 leaves 1, and the 5 this coupon gives does not fit.
     */
    public function test_a_discount_that_would_overshoot_what_is_left_of_the_budget_is_refused(): void
    {
        $this->switchTheLimitsOn();
        $couponId = $this->giveCoupon(code: 'TIGHT', country: null, attributes: ['discount' => 5, 'budget' => 8]);
        $this->redeemItOnce($this->makeCustomer(), 'TIGHT');

        $this->assertEqualsWithDelta(5.0, (float) CouponRedemption::spent($couponId), 0.000001, 'five of the eight are gone');
        $second = $this->makeCustomer();
        $this->fillTheCart($second, self::IN_HOUSE_PRODUCT);
        $this->assertCouponRefused(message: $this->budgetSpent(), response: $this->applyTheCoupon(customer: $second, code: 'TIGHT'));
    }

    /** What the administrator is shown beside the coupon: what it has given away against what it was allowed to, in its storefront's money. */
    public function test_the_spend_is_readable_for_the_administrator_in_the_storefronts_money(): void
    {
        $this->switchTheLimitsOn();
        $this->giveCoupon(code: 'SPEND', country: null, attributes: ['discount' => 5, 'budget' => 20, 'total_uses_limit' => 4]);
        $this->redeemItOnce($this->makeCustomer(), 'SPEND');

        $spend = CouponAllowance::spendOf(DB::table('coupons')->where('code', 'SPEND')->first());

        $this->assertIsArray($spend);
        $this->assertSame([1, 4], [$spend['uses'], $spend['cap']]);
        $this->assertStringContainsString('5', $spend['spent']);
        $this->assertStringContainsString('20', $spend['budget']);
        $this->assertNull(CouponAllowance::spendOf(DB::table('coupons')->where('code', 'SPEND')->first(['id'])), 'a coupon with no budget has no spend to read against one');
    }

    // ---- the per-store count (Q-04) --------------------------------------------------------------------------------------------------

    /**
     * Q-04's two readings, measured rather than argued. The same two orders are counted differently by the same coupon: over every market
     * the customer has used it twice and is at the limit; within one market they have used it once in each and are not.
     *
     * It is the ORDER's market that counts, not the request's, which is why the two orders are given different markets and the count is
     * taken while a KUWAITI storefront is being served.
     */
    public function test_the_per_customer_limit_counts_every_market_by_default_and_one_market_when_the_owner_asks_for_it(): void
    {
        $this->switchTheLimitsOn();
        $this->giveCoupon(code: 'TWICE', country: null, attributes: ['discount' => 5, 'limit' => 2]);
        $customer = $this->makeCustomer();
        $this->redeemItOnce($customer, 'TWICE');
        $this->redeemItOnce($customer, 'TWICE');
        DB::table('coupon_redemptions')->orderBy('id')->limit(1)->update(['storefront_country' => 'SA']);
        DB::table('coupon_redemptions')->orderByDesc('id')->limit(1)->update(['storefront_country' => 'KW']);

        $this->assertSame(2, OrderManager::countCouponUses(customerId: $customer->id, couponCode: 'TWICE'), 'every market: at the limit');

        config(['gcc.coupons.limits.per_store' => true, 'gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        StorefrontCatalog::flush();
        StorefrontResolver::fromConfig()->context(explicitChoice: 'KW')->serve(function () use ($customer): void {
            $this->assertSame('KW', CouponAllowance::marketOfTheCount());
            $this->assertSame(1, OrderManager::countCouponUses(customerId: $customer->id, couponCode: 'TWICE'), 'one market: one of the two');
        });
    }

    /**
     * The other half of Q-04's sentence: a FIRST ORDER counted within one market.
     *
     * `limit` and `first_order` are two different questions about the same customer, and only the first was covered. A `first_order`
     * coupon is refused once the customer has any order AT ALL, over every market -- so a customer who has bought in Saudi Arabia is not
     * a first-time customer in Kuwait, which with six markets is not the same coupon the owner may have meant.
     *
     * The market the count reads is the ORDER's own record and not the request's, which is the part worth a test of its own: a customer's
     * first order in Kuwait is a first order there whichever storefront they happen to be looking at now. The refusal half goes through
     * the real apply route; the per-store half asks the rule's own question of the rows, because `customerHasOrderedBefore` is private and
     * a coupon of the default storefront is not FOUND in Kuwait at all (I1-13), so driving it through the route there would be measuring
     * the coupon's own market rather than the count's.
     */
    public function test_the_first_order_rule_counts_every_market_by_default_and_one_market_when_the_owner_asks_for_it(): void
    {
        $this->switchTheLimitsOn();
        $this->giveCoupon(code: 'FIRST', country: null, attributes: ['coupon_type' => 'first_order', 'discount' => 5, 'limit' => 0]);
        $customer = $this->makeCustomer();

        $this->redeemItOnce($customer, 'FIRST');
        DB::table('orders')->where('customer_id', $customer->id)->update(['storefront_country' => 'SA']);

        $this->assertCouponRefused(
            translate('sorry_this_coupon_is_not_valid_for_this_user') . '!',
            $this->applyTheCoupon(customer: $customer, code: 'FIRST'),
        );

        config(['gcc.coupons.limits.per_store' => true, 'gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        StorefrontCatalog::flush();
        CouponCountry::flush();

        // A coupon of the Kuwaiti market, because a coupon of the default storefront is not FOUND in Kuwait at all (I1-13) and applying one
        // there would measure the coupon's own market rather than the count's.
        $this->giveCoupon(code: 'FIRSTKW', country: 'KW', attributes: ['coupon_type' => 'first_order', 'discount' => 5, 'limit' => 0]);
        $this->fillTheCartFrom($customer, 'KW', 3);

        $applied = $this->asTheApp($customer, 'KW')->getJson(self::APPLY_ROUTE . '?code=FIRSTKW');
        $this->flushHeaders();

        $applied->assertOk();
        self::assertSame(
            'first_order',
            $applied->json('coupon_type'),
            'the customer has bought in Saudi Arabia and never in Kuwait, so counted per store this is still their first order there',
        );
        self::assertEqualsWithDelta(5, $applied->json('coupon_discount'), 0.000001);
    }

    // ---- the world -------------------------------------------------------------------------------------------------------------------

    private function switchTheLimitsOn(): void
    {
        config(['gcc.coupons.limits.enabled' => true, 'gcc.coupons.limits.per_store' => false]);
        CouponAllowance::forget();
    }

    private function redeemItOnce(User $customer, string $code): void
    {
        $this->fillTheCart($customer, self::IN_HOUSE_PRODUCT);
        $this->applyTheCoupon(customer: $customer, code: $code)->assertOk();
        $this->placeTheOrder(customer: $customer, code: $code)->assertOk();
    }

    private function fullyRedeemed(): string
    {
        return translate(CouponAllowance::CAP_REACHED) . '!';
    }

    private function budgetSpent(): string
    {
        return translate(CouponAllowance::BUDGET_SPENT) . '!';
    }
}
