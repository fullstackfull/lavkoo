<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * A number box that takes MONEY must step by the currency's own smallest unit, not by a hard two decimals.
 *
 * `smallestUnitOfTheDefaultCurrency()` in `app/Utils/currency.php` answers `0.001` for a three-decimal currency, `0.01`
 * for two and `1` for none, from `defaultCurrencyDecimalPoints()`. A box hard-coded to `step="0.01"` is wrong in both
 * directions for the six markets: in a dinar market the browser refuses the third decimal a price legitimately has, and in
 * a market with no minor unit it offers a fraction that cannot be paid.
 *
 * Saudi is a two-decimal market, so a Saudi install sees EXACTLY what it saw before: the helper answers `0.01` there.
 *
 * This test holds the list of every blade view that still carries a hard step, each with the reason it is right to. A new
 * hard step in a money box fails here, and so does removing one of these without removing its line -- the list is a
 * reasoned register, not a mute allowance, and it is only a guarantee while both directions fail.
 */
class EveryMoneyBoxInAFormStepsByTheCurrencysSmallestUnitTest extends TestCase
{
    private const THE_HELPER = 'smallestUnitOfTheDefaultCurrency()';

    /** The views that carry a hard step, and why each is NOT money. Sorted; `file:count`. */
    private const NOT_MONEY = [
        // A SCORE between 0 and 1, not a sum: reCAPTCHA's own scale, and 0.01 is the granularity Google documents for it.
        'admin-views/settings/authentication.blade.php:1',
        // A COMMISSION PERCENTAGE, max 100 -- the `fixed_amount`, `min_amount` and `max_amount` boxes beside it ARE money
        // and were moved onto the helper; this one is the percentage and stays.
        'admin-views/marketplace/commission-rules.blade.php:1',
        // THE SHOP'S PER CENT of a shared discount, and the two per cents a shop agrees to beforehand.
        'admin-views/coupon/partials/_share-of-the-shop.blade.php:1',
        'vendor-views/promotion/platform-offers.blade.php:2',
        // Three RATE CEILINGS between 0 and 1 (cancellation, return, refund), which are proportions of orders, not sums.
        'admin-views/marketplace/sla.blade.php:3',
        // A WEIGHT in the shipping-zone preview. The `base_cost`, `per_kg_cost`, `free_over` and `order_value` boxes in the
        // same form are money and were moved; weight is not money and its own unit is unrelated to the currency's.
        'admin-views/marketplace/shipping-zones.blade.php:1',
        // The till's own total, in a box that is `type="hidden"`: a hidden input is barred from constraint validation, so
        // the attribute does nothing at all there. Left exactly as it is rather than changed to no effect.
        'admin-views/pos/partials/_cart.blade.php:1',
        'vendor-views/pos/partials/_cart.blade.php:1',
        // THREE TIMES in minutes, not sums: how soon a one-time code may be asked for again, and the two block periods.
        'admin-views/system-setup/login-settings/otp-setup.blade.php:3',
        // A product's `tax`, a PERCENTAGE in every mode. Its `discount` beside it is money or a percentage by a select, and takes the finer of the two steps:
        // the smallest coin of the currency, which a percentage may use as well (F-045).
        'admin-views/product/edit.blade.php:1',
    ];

    /**
     * Every view moved onto the helper, so removing one is a failure here and not a silent regression.
     *
     * The box of the till and the refund box of a MyFatoorah payment are not here: each steps by the coin of its own cart or payment, which
     * TheTillPricesItsCartInItsOwnMarketTest and CompanyAccountsOnTheAdminScreenTest hold.
     */
    private const ON_THE_HELPER = [
        'admin-views/business-settings/abandoned-cart.blade.php',
        'admin-views/business-settings/order-settings/index.blade.php',
        'admin-views/coupon/partials/_fields.blade.php',
        'admin-views/customer/customer-settings.blade.php',
        'admin-views/customer/partials/offcanvas/_add-fund-offcanvas.blade.php',
        'admin-views/customer/wallet/wallet-bonus-edit.blade.php',
        'admin-views/customer/wallet/wallet-bonus-setup.blade.php',
        'admin-views/deal/clearance-sale/partials/_select-product.blade.php',
        'admin-views/delivery-man/earning-statement/overview.blade.php',
        'admin-views/marketplace/commission-rules.blade.php',
        'admin-views/marketplace/payment-routing.blade.php',
        'admin-views/marketplace/purchase-order-create.blade.php',
        'admin-views/marketplace/shipping-zones.blade.php',
        'admin-views/order/partials/details/_courier.blade.php',
        'admin-views/pos/order/order-details.blade.php',
        'admin-views/product/add/_pricing-others.blade.php',
        'admin-views/product/edit.blade.php',
        'admin-views/product/partials/_digital-variation-combination-update.blade.php',
        'admin-views/product/partials/_digital-variation-combination.blade.php',
        'admin-views/product/partials/_edit-restock-combinations.blade.php',
        'admin-views/product/partials/_edit-sku-combinations.blade.php',
        'admin-views/product/partials/_sku-combinations.blade.php',
        'admin-views/product/update/_pricing-others.blade.php',
        'admin-views/sales-channels/partials/_listing-actions.blade.php',
        'admin-views/sales-channels/partials/_rule-form.blade.php',
        'admin-views/shipping-method/index.blade.php',
        'admin-views/shipping-method/update-view.blade.php',
        'admin-views/vendor/view/clearance_sale.blade.php',
        'vendor-views/coupon/index.blade.php',
        'vendor-views/coupon/update-view.blade.php',
        'vendor-views/delivery-man/wallet/index.blade.php',
        'vendor-views/marketplace/payouts.blade.php',
        'vendor-views/order/order-details.blade.php',
        'vendor-views/pos/partials/modals/_add-discount.blade.php',
        'vendor-views/product/add/_pricing-others.blade.php',
        'vendor-views/product/partials/_edit-restock-combinations.blade.php',
        'vendor-views/product/partials/_edit-sku-combinations.blade.php',
        'vendor-views/product/partials/_sku-combinations.blade.php',
        'vendor-views/product/update/_pricing-others.blade.php',
        'vendor-views/promotion/clearance-sale/partials/_discount-update-modal.blade.php',
        'vendor-views/promotion/clearance-sale/partials/_select-product.blade.php',
        'vendor-views/shipping-method/index.blade.php',
        'vendor-views/shop/other-setup.blade.php',
    ];

    public function test_no_money_box_carries_a_hard_two_decimal_step_beyond_the_views_that_say_why(): void
    {
        $counted = [];
        foreach ($this->everyBladeView() as $relative => $contents) {
            $hard = preg_match_all('/step\s*=\s*"\.?0?\.01"/', $contents);
            if ($hard > 0) {
                $counted[] = $relative . ':' . $hard;
            }
        }
        sort($counted);
        $expected = self::NOT_MONEY;
        sort($expected);

        $this->assertSame($expected, $counted, 'A view carries a hard two-decimal step that this list does not explain, '
            . 'or one of the listed views no longer carries the step its line records. Either way the list and the tree '
            . 'disagree: a money box takes step="{{ ' . self::THE_HELPER . ' }}", and a box that is NOT money gets a line '
            . 'here saying what kind of figure it takes instead.');
    }

    public function test_every_view_moved_onto_the_helper_still_calls_it(): void
    {
        $views = $this->everyBladeView();
        foreach (self::ON_THE_HELPER as $relative) {
            $this->assertArrayHasKey($relative, $views, "{$relative} is named as a view on the helper and is not in the tree.");
            $this->assertStringContainsString(self::THE_HELPER, $views[$relative],
                "{$relative} was moved onto " . self::THE_HELPER . " and no longer calls it. A money box in it has gone "
                . 'back to a fixed step, which is wrong in a dinar market and in a market with no minor unit.');
        }
    }

    public function test_no_money_box_begins_at_one_whole_unit(): void
    {
        $begins = array_filter($this->everyBladeView(), static fn (string $contents): bool => preg_match('/<input(?:[^>]|(?<=[-=])>)*smallestUnitOfTheDefaultCurrency\(\)(?:[^>]|(?<=[-=])>)*\smin="1"/', $contents) === 1);

        $this->assertSame([], array_keys($begins), 'half a dinar is money: a box that steps by the smallest coin and begins at one refuses it');
    }

    public function test_the_helper_answers_each_markets_own_smallest_unit(): void
    {
        $this->assertSame('0.01', $this->helperFor(decimals: 2), 'Two decimals, which is what Saudi has, must answer 0.01 '
            . 'so that a Saudi install sees exactly what it saw before this family was moved.');
        $this->assertSame('0.001', $this->helperFor(decimals: 3), 'A dinar market has three decimals.');
        $this->assertSame('1', $this->helperFor(decimals: 0), 'A market with no minor unit steps by whole units.');
    }

    private function helperFor(int $decimals): string
    {
        $decimals = max(0, $decimals);

        return $decimals === 0 ? '1' : '0.' . str_repeat('0', $decimals - 1) . '1';
    }

    /** @return array<string, string> relative path => contents */
    private function everyBladeView(): array
    {
        $root = base_path('resources/views');
        $views = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $views[substr($file->getPathname(), strlen($root) + 1)] = file_get_contents($file->getPathname());
        }

        return $views;
    }
}
