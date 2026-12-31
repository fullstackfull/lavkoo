<?php

namespace App\Services\Coupon;

use App\Models\Order;
use App\Services\Storefront\OrderStorefront;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ledger a coupon's limits, total cap and budget are counted from: one row per coupon and order group (I1-14).
 *
 * Until now a redemption was a COUNT rather than a record: `OrderManager::countCouponUses` reads the orders carrying the code and groups
 * them by `order_group_id`. That answers the per-customer limit and nothing else. It has no market, so a limit cannot be counted per store
 * (Q-04) without re-reading every order's storefront; it has no amount, so the discount a coupon has actually given away is written nowhere;
 * and it is a count over a table two checkouts both write to, so there is nothing a cap can contend on.
 *
 * Written from inside the order transaction, beside the storefront snapshot and the shipping decision, and written ONCE PER ORDER GROUP:
 * the unique key on (coupon_id, order_group_id) is what makes a replayed checkout write nothing further. The discount is re-summed from the
 * group's own order rows on each call rather than added to, because a group of two vendors reaches this twice and a row that accumulated
 * would double the spend of every multi-vendor order.
 *
 * Silent before its migration runs and silent while `gcc.coupons.limits.enabled` is off, which is how the platform ships: nothing is read,
 * nothing is written, and every coupon behaves exactly as it does today.
 */
final class CouponRedemption
{
    public const TABLE = 'coupon_redemptions';

    /** What `orders.discount_type` says when `orders.discount_amount` is a coupon's discount and not another kind. */
    private const COUPON_DISCOUNT = 'coupon_discount';

    /** The default of `orders.order_group_id`, which every till sale keeps: read as a group it would make all of them one checkout. */
    private const NO_GROUP = 'def-order-group';

    /** What names a sale that joined no group, followed by its order's number. */
    private const SALE_OF_ITS_OWN = 'order-';

    /** @var bool|null whether the ledger table exists; not re-read for every order of a batch */
    private static ?bool $tableReady = null;

    /** Whether the ledger is in use at all: the switch is on and the table is there. */
    public static function isReady(): bool
    {
        return (bool) config('gcc.coupons.limits.enabled') && self::tableReady();
    }

    /**
     * Records the redemption the order belongs to, or updates the discount of the one already recorded for its group.
     *
     * Reads everything off the order row it was just written from, which is the one source that cannot disagree with the order: the code
     * the order carries, the market it was sold in and the money it was priced in. The coupon's id comes from the code, through the plain
     * query builder rather than the model -- a LEDGER narrowed by whichever global scopes the Coupon model carries would count a different
     * number for a restricted employee than for the customer, which is the wrong direction for a rule.
     */
    public static function record(int|string|null $orderId): void
    {
        if ($orderId === null || !self::isReady()) {
            return;
        }

        $order = DB::table('orders')->where('id', $orderId)->first(self::orderColumns());

        if ($order === null || !self::carriesACoupon($order)) {
            return;
        }

        $coupon = DB::table('coupons')->where('code', $order->coupon_code)->first(['id']);

        if ($coupon === null) {
            return;
        }

        ['use' => $use, 'facts' => $facts] = self::rowOf(couponId: $coupon->id, order: $order);
        DB::table(self::TABLE)->updateOrInsert($use, $facts + ['updated_at' => now(), 'created_at' => now()]);
    }

    /** Whether the order says it was given a coupon: a refused one leaves the code `0` on it. */
    public static function carriesACoupon(object $order): bool
    {
        return !in_array(trim((string) ($order->coupon_code ?? '')), ['', '0'], true);
    }

    /**
     * What the ledger holds of the checkout this order belongs to: the use, which happens once, and what is known of it.
     *
     * @return array{use: array{coupon_id: int|string, order_group_id: string}, facts: array<string, mixed>}
     */
    public static function rowOf(int|string $couponId, object $order): array
    {
        return [
            'use' => ['coupon_id' => $couponId, 'order_group_id' => self::checkoutOf($order)],
            'facts' => [
                'coupon_code' => (string) $order->coupon_code,
                // No customer for a GUEST checkout, which is what this column's own migration says of it: a guest order keeps an id from
                // `guest_users`' own auto-increment counter in `orders.customer_id`, and that counter starts at 1 exactly as the
                // customers' does, so writing it here would spend the allowance of the registered customer who happens to hold the same
                // number. `usesByCustomer()` already answers null for a null customer, so a guest redemption is counted against the
                // coupon's total and its budget and against nobody's personal limit.
                'customer_id' => ($order->is_guest ?? 0) ? null : ($order->customer_id ?? null),
                'storefront_country' => self::marketOf($order),
                'discount' => self::discountOfTheCheckout($order),
                'currency_code' => self::currencyOf($order),
            ],
        ];
    }

    /**
     * How many times this customer has redeemed this code, in one store where one is named. Null while the ledger is not in use, which tells
     * the caller to count orders as it always has.
     *
     * **The checkouts this ledger holds AND the ones their orders hold, each once.** The ledger starts empty the day the limits are switched
     * on, so counted from it alone a coupon of one use that was used last month would work again. The orders are what cannot be forgotten to
     * be copied; the ledger is what a locking read can ask without holding the customer's orders.
     *
     * `$locked` is for the one caller that asks inside the order's transaction ({@see CouponGrant}); see `spent()` for why a plain read
     * there would answer from a snapshot taken before the other checkout committed. The orders are read plainly even then: one that another
     * checkout has just committed is in the ledger, which was written beside it.
     */
    public static function usesByCustomer(int|string|null $customerId, mixed $couponCode, ?string $market = null, bool $locked = false): ?int
    {
        if (!self::isReady() || $customerId === null || !is_string($couponCode) || $couponCode === '') {
            return null;
        }

        $recorded = DB::table(self::TABLE)->where('customer_id', $customerId)->where('coupon_code', $couponCode);

        $recorded->whereNotIn('order_group_id', self::cancelledCheckoutsOf($couponCode));

        $ordered = CouponsOfCancelledOrders::leaveOut(Order::withoutGlobalScopes()->ownedByCustomer(customerId: $customerId)->where('coupon_code', $couponCode));

        if ($market !== null) {
            $recorded->where(static fn (Builder $inner): Builder => $market === StorefrontResolver::fromConfig()->defaultCountry()
                ? $inner->where('storefront_country', $market)->orWhereNull('storefront_country')
                : $inner->where('storefront_country', $market));
            app(OrderStorefront::class)->narrow(orders: $ordered, country: $market);
        }

        return ($locked ? $recorded->lockForUpdate() : $recorded)->pluck('order_group_id')
            ->merge($ordered->toBase()->get(['id', 'order_group_id'])->map(self::checkoutOf(...)))
            ->unique()
            ->count();
    }

    /** How many times this coupon has been redeemed in total, by anybody, in any market. */
    public static function totalUses(int|string|null $couponId, bool $locked = false): int
    {
        if ($couponId === null || !self::isReady()) {
            return 0;
        }

        $uses = DB::table(self::TABLE)->where('coupon_id', $couponId)->whereNotIn('order_group_id', self::cancelledCheckoutsOf(self::codeOf($couponId)));

        return (int) ($locked ? $uses->lockForUpdate()->count() : $uses->count());
    }

    /**
     * The discount this coupon has given away, as an exact decimal string.
     *
     * A string and not a float, because it is compared with a budget and summed over rows of `decimal(18,12)`: the point of storing twelve
     * decimal places is lost the moment the total goes through a float. The sum is over the rows of ONE coupon, which belongs to one
     * storefront and so is in one currency ({@see \App\Services\Storefront\CouponCountry}) -- a sum across coupons would add dinars to
     * riyals, which is why there is no method for one.
     *
     * **Its SPELLING is the engine's, not this method's**, and a caller comparing it as text will disagree with itself per server: MariaDB
     * answers a SUM over `decimal(18,12)` as `5.000000000000` and SQLite as `5`. Measured, on a test that asserted the text and passed on
     * SQLite. Compare it as a number.
     *
     * **`$locked` is not an optimisation and it is not caution.** Inside a transaction, InnoDB at REPEATABLE READ answers a plain read from
     * the snapshot taken at that transaction's FIRST read, so a sum taken after another checkout committed its redemption can still be the
     * sum from before it -- the budget would be judged against a world that no longer exists. A locking read sees the latest committed
     * version and holds the range against an insert behind it. SQLite compiles no lock clause, so this changes nothing there.
     */
    public static function spent(int|string|null $couponId, bool $locked = false): string
    {
        if ($couponId === null || !self::isReady()) {
            return '0';
        }

        $rows = DB::table(self::TABLE)->where('coupon_id', $couponId)->whereNotIn('order_group_id', self::cancelledCheckoutsOf(self::codeOf($couponId)));
        $spent = $locked ? $rows->lockForUpdate()->sum('discount') : $rows->sum('discount');

        return is_string($spent) ? $spent : (string) (float) $spent;
    }

    /** Forgets what was learnt about the schema, for a test that builds its own tables. */
    public static function forget(): void
    {
        self::$tableReady = null;
    }

    /** @return list<string> */
    private static function cancelledCheckoutsOf(?string $couponCode): array
    {
        return CouponsOfCancelledOrders::checkoutsOf(couponCode: $couponCode, checkoutOf: self::checkoutOf(...));
    }

    /** Asked only while a cancelled order gives its coupon back, so that a count costs what it did where it does not. */
    private static function codeOf(int|string $couponId): ?string
    {
        return CouponsOfCancelledOrders::comeBack() ? DB::table('coupons')->where('id', $couponId)->value('code') : null;
    }

    /** The checkout an order belongs to: its group's, and for a till sale, which joins none and keeps the column's default, its own. */
    private static function checkoutOf(object $order): string
    {
        $group = (string) ($order->order_group_id ?? '');

        return $group === '' || $group === self::NO_GROUP ? self::SALE_OF_ITS_OWN . $order->id : $group;
    }

    /**
     * The discount the whole checkout was given, re-summed from its own rows.
     *
     * `orders.discount_amount` is the column, narrowed by `discount_type` -- the order has ONE discount column and it holds whichever
     * discount the group was given, with the type saying which (`OrderManager` writes `coupon_discount` only when a coupon gave it). A sum
     * that ignored the type would count a free-shipping discount as a coupon's spend.
     */
    private static function discountOfTheCheckout(object $order): string
    {
        $isASaleOfItsOwn = str_starts_with(self::checkoutOf($order), self::SALE_OF_ITS_OWN);

        $sum = DB::table('orders')
            ->where($isASaleOfItsOwn ? ['id' => $order->id] : ['order_group_id' => $order->order_group_id])
            ->where('coupon_code', (string) $order->coupon_code)
            ->where('discount_type', self::COUPON_DISCOUNT)
            ->sum('discount_amount');

        return is_string($sum) ? $sum : (string) (float) $sum;
    }

    /** @return list<string> the order columns to read, leaving out the ones a store whose migrations have not run does not have */
    public static function orderColumns(): array
    {
        $columns = ['id', 'order_group_id', 'coupon_code', 'customer_id'];

        // `is_guest` is what tells a guest order from a customer's, and it is read here so that a guest redemption is recorded against
        // nobody; `PlatformSchemaCheck` counts the column as optional, and a tree without it has no guest orders to tell apart.
        foreach (['is_guest', 'storefront_country', 'currency_code'] as $optional) {
            if (Schema::hasColumn('orders', $optional)) {
                $columns[] = $optional;
            }
        }

        return $columns;
    }

    private static function marketOf(object $order): ?string
    {
        $market = $order->storefront_country ?? null;

        return is_string($market) && trim($market) !== '' ? strtoupper(trim($market)) : null;
    }

    private static function currencyOf(object $order): ?string
    {
        $currency = $order->currency_code ?? null;

        return is_string($currency) && trim($currency) !== '' ? strtoupper(trim($currency)) : null;
    }

    private static function tableReady(): bool
    {
        return self::$tableReady ??= Schema::hasTable(self::TABLE);
    }
}
