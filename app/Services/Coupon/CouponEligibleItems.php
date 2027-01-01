<?php

namespace App\Services\Coupon;

use App\Services\Wholesale\WholesalePrices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a coupon applies to: chosen products, categories or brands, and only those lines (I1-13, GCC-17).
 *
 * `coupons` has carried `seller_id` since it was written -- null for the shop's own goods, 0 for every seller, an id for one seller -- and
 * nothing else. So a coupon limited to a product, a category or a brand could not be expressed, and the eligible subtotal
 * `OrderManager::getTotalCouponAmount()` works a discount out of was every line of the matching SELLER, whatever was in the basket. A
 * campaign for one brand discounted the whole cart.
 *
 * **The rule is read whole and compared in PHP, once per application.** `eligible_items` holds `{"products":[…],"categories":[…],
 * "brands":[…]}`, and this turns it into the set of PRODUCT IDS of the cart that the coupon covers -- one query over the lines' own
 * products, and only when a coupon actually carries a rule. The three kinds are a UNION, not an intersection: a coupon for brand 4 and
 * product 9 covers a line of either, which is how an operator who names two things means them.
 *
 * **An empty rule is not an empty coupon.** A coupon with no `eligible_items`, with a rule that names nothing, or with a rule nobody can
 * decode covers every line the seller rule already covered -- which is what every coupon on this platform does now. The opposite reading
 * would make a decode failure stop a discount somebody was promised, and a malformed value is a configuration fault, not a decision.
 *
 * **IT ANSWERS "EVERY LINE" UNTIL IT IS SWITCHED ON** (`gcc.coupons.eligible_items.enabled`, which ships false) and before its migration
 * has run. Off, it costs one config read, asks the database nothing, and no coupon's discount moves by a halala. Turning it on changes
 * what a coupon gives away, which is a commercial decision and the owner's.
 */
final class CouponEligibleItems
{
    public const COLUMN = 'eligible_items';

    public const SETTING = 'gcc.coupons.eligible_items.enabled';

    public const PRODUCTS = 'products';

    public const CATEGORIES = 'categories';

    public const BRANDS = 'brands';

    /** @var bool|null whether the column exists; not re-read for every coupon of a page */
    private static ?bool $columnReady = null;

    public static function isOn(): bool
    {
        return CouponSwitches::isOn(CouponSwitches::CHOSEN_ITEMS);
    }

    /** Whether a coupon can carry a rule at all, and whether anything should read one. */
    public static function applies(): bool
    {
        if (!self::isOn()) {
            return false;
        }

        return self::$columnReady ??= Schema::hasTable('coupons') && Schema::hasColumn('coupons', self::COLUMN);
    }

    public static function forget(): void
    {
        self::$columnReady = null;
    }

    /**
     * The rule a coupon carries, with each kind a list of integer ids, or null when it carries none that could narrow anything.
     *
     * @return array{products: list<int>, categories: list<int>, brands: list<int>}|null
     */
    public static function ruleOf(object|array|null $coupon): ?array
    {
        if (!self::applies() || $coupon === null) {
            return null;
        }

        $stored = is_array($coupon) ? ($coupon[self::COLUMN] ?? null) : ($coupon->{self::COLUMN} ?? null);
        $decoded = is_string($stored) ? json_decode($stored, associative: true) : (is_array($stored) ? $stored : null);

        if (!is_array($decoded)) {
            return null;
        }

        $rule = [
            self::PRODUCTS => self::ids($decoded[self::PRODUCTS] ?? null),
            self::CATEGORIES => self::ids($decoded[self::CATEGORIES] ?? null),
            self::BRANDS => self::ids($decoded[self::BRANDS] ?? null),
        ];

        return $rule[self::PRODUCTS] === [] && $rule[self::CATEGORIES] === [] && $rule[self::BRANDS] === [] ? null : $rule;
    }

    /**
     * The product ids of this cart that the coupon covers, or NULL meaning every line of it.
     *
     * Null rather than the whole list, deliberately: the callers' condition is "no rule, or this line is covered", and a null that means
     * "no rule" keeps them from paying for a lookup, and from narrowing a cart whose products could not be read.
     *
     * @param list<int> $productIds the products the cart's lines name
     * @return list<int>|null
     */
    public static function coveredProductIds(object|array|null $coupon, array $productIds): ?array
    {
        $rule = self::ruleOf($coupon);

        if ($rule === null || $productIds === []) {
            return null;
        }

        $covered = [];
        foreach (self::productsOf($productIds) as $product) {
            if (self::isCovered($product, $rule)) {
                $covered[] = (int) $product->id;
            }
        }

        return $covered;
    }

    /** Whether this line is one the coupon discounts. A covered set of null is "every line", which is what no rule means. */
    public static function covers(?array $coveredProductIds, mixed $cartItem): bool
    {
        if (app(WholesalePrices::class)->isPassedByOfCoupons(line: $cartItem)) {
            return false;
        }

        if ($coveredProductIds === null) {
            return true;
        }

        $productId = is_array($cartItem) ? ($cartItem['product_id'] ?? null) : ($cartItem->product_id ?? null);

        return $productId !== null && in_array((int) $productId, $coveredProductIds, true);
    }

    /** Whether any line of this group is one the coupon discounts: what decides a free-delivery coupon, whose discount is of a parcel and not of a line. */
    public static function coversAnyOf(?array $coveredProductIds, iterable $cartItems): bool
    {
        foreach ($cartItems as $cartItem) {
            if (self::covers($coveredProductIds, $cartItem)) {
                return true;
            }
        }

        return $coveredProductIds === null && collect($cartItems)->isEmpty();
    }

    /** @param array{products: list<int>, categories: list<int>, brands: list<int>} $rule */
    private static function isCovered(object $product, array $rule): bool
    {
        if (in_array((int) $product->id, $rule[self::PRODUCTS], true)) {
            return true;
        }

        if ($product->brand_id !== null && in_array((int) $product->brand_id, $rule[self::BRANDS], true)) {
            return true;
        }

        return array_intersect(self::categoriesOf($product), $rule[self::CATEGORIES]) !== [];
    }

    /**
     * The categories a product is in, out of the `category_ids` the catalogue writes: a JSON list of `{id, position}`.
     *
     * Every level is read, not only the one the operator typed at: a product carries its category, its sub-category and its
     * sub-sub-category in that list, so a coupon for a top-level category reaches a product filed three levels down -- which is what an
     * operator who chooses a category means.
     *
     * @return list<int>
     */
    private static function categoriesOf(object $product): array
    {
        $decoded = json_decode((string) ($product->category_ids ?? ''), associative: true);

        if (!is_array($decoded)) {
            return [];
        }

        $ids = [];
        foreach ($decoded as $entry) {
            $id = is_array($entry) ? ($entry['id'] ?? null) : $entry;

            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * The products of these lines, read with the QUERY BUILDER.
     *
     * `Product` carries `StaffCountryProductScope`, so a staff member restricted to one market would narrow which lines a coupon covers --
     * and a discount that depends on who is serving the request is worse than no discount.
     *
     * @param list<int> $productIds
     * @return list<object>
     */
    private static function productsOf(array $productIds): array
    {
        if (!Schema::hasTable('products')) {
            return [];
        }

        return DB::table('products')
            ->whereIn('id', $productIds)
            ->get(['id', 'brand_id', 'category_ids'])
            ->all();
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $ids = [];
        foreach ($value as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }
}
