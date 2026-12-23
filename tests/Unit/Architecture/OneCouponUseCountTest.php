<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MethodSource;
use Tests\TestCase;

/**
 * How often a customer has used a coupon is ONE question, and the four methods that each counted it themselves now ask it (A2-10, I1-14).
 *
 * Those copies had drifted apart, and each was wrong in the same way and in ways of its own:
 *
 *  - every one of them matched `orders.customer_id` alone. A guest checkout files its order under an id from `guest_users`' own
 *    auto-increment counter, whose floor is 1 exactly as the customers' is, so a stranger's guest order spent a registered customer's
 *    allowance. `Order::ownedByCustomer()` is the one scope that knows the difference, and `OrderManager` is where it is asked;
 *  - the seller app's check-coupon and both tills counted order ROWS, so one checkout of three vendors spent three of the customer's
 *    uses, while the customer API's own count groups on `order_group_id` and spends one;
 *  - those same three filtered on `customer_type = 'customer'`, which reads like the guest filter and is not one: every writer of that
 *    column -- `OrderManager`, `OrderService`, `ChannelOrderMaterializer` and the seller's own till -- writes that same word for a guest
 *    order too, so the filter excluded nothing.
 *
 * A fifth count, in the customer API's plain coupon list, counted nothing at all: it declared its `withCount` and then selected the
 * table's columns, which dropped the subquery, so `order_count` never reached the answer. It is gone rather than scoped, and that the
 * answer carries no such key is pinned on the answer itself by {@see \Tests\Feature\Storefront\StorefrontCouponCustomerViewTest}.
 *
 * What each count does with the number is still its own: the customer API compares it with `coupons.limit` in PHP, the seller app inside
 * the query's `where`, the tills through the coupon repository's own filter. Only the counting is shared.
 *
 * The behaviour of the shared rule is proved through the real routes, not here: the apply route and the checkout in
 * {@see \Tests\Feature\Storefront\CouponBehaviourPinsTest}, the seller app's check-coupon in
 * {@see \Tests\Feature\Security\SellerAppCouponOwnershipTest}, the app's coupon list in
 * {@see \Tests\Feature\Storefront\StorefrontCouponCustomerViewTest}, the redemption ledger in
 * {@see \Tests\Feature\Storefront\CouponCapAndBudgetTest} and both till routes in
 * {@see \Tests\Feature\Pos\TheTwoTillsTakeACouponAlikeTest}. This file is what stops the next copy being written.
 *
 * The two tills no longer hold a count each to scope, because they no longer hold a coupon method each: the admin and vendor
 * `getCouponDiscount()` bodies were the same method twice, and both are one line into `App\Services\Pos\TillCart::applyCoupon()` now,
 * which is where the shared rule is asked. The seller app's check-coupon does not hold one either: its rule moved whole into
 * `App\Services\Pos\SellerAppTillCoupon`, so that the sale the app posts afterwards asks the same one. So the former copies read here are
 * those two service methods, and the three routes are read for the opposite statement: that they ask the service and have grown no count
 * back.
 */
class OneCouponUseCountTest extends TestCase
{
    /** The one file that may count a customer's coupon uses or ask whether they have ordered before. */
    private const THE_ONE_RULE = 'app/Utils/OrderManager.php';

    /** The customer API's coupon controller, whose applicable list leaves out every coupon the customer has used up. */
    private const THE_APPS_COUPONS = 'app/Http/Controllers/RestAPI/v1/CouponController.php';

    /** The rules it holds, and the scope each must ask so that a guest's order is not read as the customer's. */
    private const THE_RULES = ['countCouponUses', 'couponUsesOfEach', 'customerHasOrderedBefore'];

    /**
     * The screens that held a copy of the count, and the method in each that now asks for it.
     *
     * The METHOD and not the file: both till controllers also place orders and read carts in the same class, and a rule read over the
     * whole file would be answered by another method's query.
     *
     * @var array<string, string> file => the method that used to count the orders itself
     */
    private const THE_FORMER_COPIES = [
        'app/Services/Pos/SellerAppTillCoupon.php' => 'validToday',
        'app/Services/Pos/TillCart.php' => 'applyCoupon',
    ];

    /**
     * The coupon route of each of the three tills, and the call each body has to be.
     *
     * Read for the same forbidden forms as a former copy, because a till controller is where a seventh copy would be pasted: a body that
     * counts for itself again has stopped asking the service even if the delegation line is still above it.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const THE_TILL_DELEGATIONS = [
        'app/Http/Controllers/Admin/POS/POSController.php' => ['getCouponDiscount', '$this->tillCart->applyCoupon('],
        'app/Http/Controllers/Vendor/POS/POSController.php' => ['getCouponDiscount', '$this->tillCart->applyCoupon('],
        'app/Http/Controllers/RestAPI/v3/seller/CouponController.php' => ['check_coupon', 'SellerAppTillCoupon::atTheCounter('],
    ];

    /**
     * What a screen that has stopped counting for itself may not contain again. Each is a piece of one of the three faults, so a body
     * that has grown one back has stopped asking the shared rule -- which is the only way this consolidation is undone quietly.
     *
     * @var array<string, string> the form => why it may not be here
     */
    private const NO_CALLER_MAY_HOLD = [
        "'customer_type'" => "filters orders on customer_type, which every writer sets to 'customer' for a guest order too, so it excludes nothing",
        'Order::where(' => 'counts the orders itself, by a customer id a guest order shares',
        'orderRepo->getListWhere(' => 'counts order ROWS itself, so one checkout of several vendors spends several of the uses',
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function theFormerCopies(): array
    {
        $cases = [];
        foreach (self::THE_FORMER_COPIES as $file => $method) {
            $cases[$file] = [$file, $method];
        }

        return $cases;
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function theTillDelegations(): array
    {
        $cases = [];
        foreach (self::THE_TILL_DELEGATIONS as $file => [$method, $call]) {
            $cases[$file] = [$file, $method, $call];
        }

        return $cases;
    }

    /** @return array<string, array{0: string}> */
    public static function theRules(): array
    {
        return array_combine(self::THE_RULES, array_map(static fn (string $rule): array => [$rule], self::THE_RULES));
    }

    /**
     * Each rule asks the one scope that tells a customer's order from a guest's.
     *
     * Asked of the method body with its comments taken out: both docblocks describe the matching on `customer_id` they replaced, and a
     * rule that read the prose would be answered by the description of the defect.
     */
    #[DataProvider('theRules')]
    public function test_the_one_rule_asks_only_the_customers_own_orders(string $rule): void
    {
        $body = MethodSource::withoutComments(MethodSource::bodyOf(self::THE_ONE_RULE, $rule));

        $this->assertNotSame('', trim($body), self::THE_ONE_RULE . " has no {$rule}() to read: the rule has been renamed or removed.");
        $this->assertStringContainsString(
            'ownedByCustomer(',
            $body,
            self::THE_ONE_RULE . "::{$rule}() reads orders without the scope that tells a guest's order from the customer's.",
        );
    }

    /** Each former copy asks for the count and keeps none of the counting. */
    #[DataProvider('theFormerCopies')]
    public function test_every_former_copy_asks_the_one_rule_and_counts_nothing_itself(string $file, string $method): void
    {
        $body = MethodSource::withoutComments(MethodSource::bodyOf($file, $method));

        $this->assertNotSame('', trim($body), "{$file} has no {$method}() to read: the caller has been renamed or removed.");
        $this->assertStringContainsString(
            'OrderManager::countCouponUses(',
            $body,
            "{$file}::{$method}() no longer asks the one rule how often the customer has used the coupon.",
        );

        foreach (self::NO_CALLER_MAY_HOLD as $form => $why) {
            $this->assertStringNotContainsString($form, $body, "{$file}::{$method}() {$why}.");
        }
    }

    /** Each till asks its service for its coupon and keeps no counting of its own. */
    #[DataProvider('theTillDelegations')]
    public function test_every_till_asks_the_one_service_and_counts_nothing_itself(string $file, string $method, string $call): void
    {
        $body = MethodSource::withoutComments(MethodSource::bodyOf($file, $method));

        $this->assertNotSame('', trim($body), "{$file} has no {$method}() to read: the till's coupon route has been renamed or removed.");
        $this->assertStringContainsString(
            $call,
            $body,
            "{$file}::{$method}() no longer asks {$call}) for the counter's coupon.",
        );

        foreach (self::NO_CALLER_MAY_HOLD as $form => $why) {
            $this->assertStringNotContainsString($form, $body, "{$file}::{$method}() {$why}.");
        }

        $this->assertStringNotContainsString(
            'OrderManager::countCouponUses(',
            $body,
            "{$file}::{$method}() counts the customer's uses beside the service it delegates to.",
        );
    }

    /**
     * The customer API's applicable list asks the one rule how often each coupon it lists was used, and whether the customer has ordered
     * before.
     *
     * It drops a coupon whose uses have reached its limit. It used to count the coupon's order ROWS over every store, so one checkout of
     * several sellers, or one in another country, took a coupon off the list that the apply route would still have accepted.
     */
    public function test_the_applicable_list_asks_the_one_rule_for_its_counts(): void
    {
        $body = MethodSource::withoutComments(MethodSource::bodyOf(self::THE_APPS_COUPONS, 'applicable_list'));

        $this->assertNotSame('', trim($body), self::THE_APPS_COUPONS . ' has no applicable_list() to read: the list has been renamed or removed.');
        $this->assertStringContainsString(
            'OrderManager::couponUsesOfEach(',
            $body,
            self::THE_APPS_COUPONS . "::applicable_list() does not ask the one rule how often the customer has used each coupon.",
        );
        $this->assertStringNotContainsString("withCount(['order'", $body, self::THE_APPS_COUPONS . '::applicable_list() counts order rows itself.');
        $this->assertStringContainsString(
            'OrderManager::customerHasOrderedBefore(',
            $body,
            self::THE_APPS_COUPONS . '::applicable_list() judges a first-order coupon by a count of its own.',
        );
    }
}
