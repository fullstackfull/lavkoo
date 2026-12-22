<?php

namespace App\Services\Admin\Reports;

use InvalidArgumentException;

/**
 * What a storefront's own discounts COST the party that bore them -- the one owner of every figure the expense report shows.
 *
 * This arithmetic was written five times: the operator's expense screen and its summary document, which share
 * {@see \App\Http\Controllers\Admin\ExpenseTransactionReportController::getExpenseTransactionSummary()}; the vendor's
 * expense screen and the vendor's summary document, which share nothing; and a whole fifth copy of the operator's
 * report in {@see \App\Http\Controllers\Admin\TransactionReportController}, which no route reaches. The four
 * divergences below were measured over the same orders before they were collapsed here.
 *
 * ONE DEFECT THE PLATFORM'S OWN REPORT SHOWS TODAY. The routed operator summary adds its four parts to make the total,
 * but counts a free-delivery coupon in two of them: once as the free delivery it paid for, and again in the coupon
 * discount, which asked only who bore the coupon. So a 60 free-delivery coupon it bore is published as 120 of expense,
 * and the screen's own cards do not add up to the total printed beside them. The unreachable fifth copy counted it once.
 * Here the two coupon figures are disjoint by construction, so the four parts sum to the total.
 *
 * THREE DIVERGENCES BETWEEN THE VENDOR'S SCREEN AND THE VENDOR'S DOCUMENT, of which one is reachable from orders this
 * code writes:
 *
 *   - REACHABLE: the document asked whether a coupon was a free-delivery coupon without asking who bore it, so an
 *     in-house-borne free-delivery coupon of 80 -- which the vendor's own expense query admits, because it also looks
 *     for the vendor's free shipping -- was published to the vendor as 80 of free delivery they had paid for, while
 *     their screen showed 0 and the operator's report charged the same 80 to the platform;
 *   - the document counted the free shipping over an order amount without asking `is_shipping_free`, and the screen
 *     only when it was set;
 *   - the document put that free shipping in its own row only, where the screen counts it as free delivery.
 *
 * The last two cannot differ on orders written by {@see \App\Utils\OrderManager::getVendorWiseCartList()} or
 * {@see \App\Traits\OrderEditManager}: both set `is_shipping_free` in the same breath as the `extra_discount` and the
 * `free_delivery_bearer` that a report matches on, and the till paths that write an `extra_discount` of their own set
 * no bearer and no `default_type`, so no expense report reads them. They are a divergence in the code, reachable from a
 * row some other writer -- an import, a correction by hand -- could leave behind, and they are closed here by asking
 * the question once.
 *
 * WHAT EACH SURFACE SHOWS, now from one answer: both screens show `free_delivery`, the free delivery the party paid for
 * however it arose; both documents print its two halves, `free_delivery_coupon` and `free_over_amount_discount`, as
 * rows of their own. The four disjoint figures are the ones that sum to `total_expense`.
 *
 * THE BEARER IS THE ROLE, AND IS NOT NORMALISED HERE. `coupon_discount_bearer` says `inhouse` where
 * `free_delivery_bearer` says `admin` for the same party; that is the platform's own naming, written into every order
 * since the columns were added, and a report is not the place to rename it.
 */
class ExpenseReportService
{
    /** The word `free_delivery_bearer` uses for the party `coupon_discount_bearer` calls by its own name. */
    private const THE_FREE_DELIVERY_BEARER_OF = [
        'inhouse' => 'admin',
        'seller' => 'seller',
    ];

    /**
     * @param iterable $orders delivered orders of the report's own filter, each with its `coupon` relation loaded
     * @param string $couponBearer `inhouse` for the platform's own expense, `seller` for one vendor's
     *
     * @return array{total_expense: float, free_delivery: float, free_delivery_coupon: float, coupon_discount: float, free_over_amount_discount: float, referral_discount: float}
     */
    public function expenseBorneBy(iterable $orders, string $couponBearer): array
    {
        $freeDeliveryBearer = self::THE_FREE_DELIVERY_BEARER_OF[$couponBearer]
            ?? throw new InvalidArgumentException("No party bears a storefront's discounts under the name {$couponBearer}.");

        $freeDeliveryCoupon = 0.0;
        $couponDiscount = 0.0;
        $freeOverAmountDiscount = 0.0;
        $referralDiscount = 0.0;

        foreach ($orders as $order) {
            if ($this->isBorneBy(order: $order, couponBearer: $couponBearer)) {
                if (isset($order->coupon->coupon_type) && $order->coupon->coupon_type == 'free_delivery') {
                    $freeDeliveryCoupon += (float) $order->discount_amount;
                } else {
                    $couponDiscount += (float) $order->discount_amount;
                }
            }

            if ($order->is_shipping_free && $order->free_delivery_bearer == $freeDeliveryBearer) {
                $freeOverAmountDiscount += (float) $order->extra_discount;
            }

            if ($couponBearer === 'inhouse') {
                $referralDiscount += (float) $order->refer_and_earn_discount;
            }
        }

        return [
            'total_expense' => $freeDeliveryCoupon + $couponDiscount + $freeOverAmountDiscount + $referralDiscount,
            'free_delivery' => $freeDeliveryCoupon + $freeOverAmountDiscount,
            'free_delivery_coupon' => $freeDeliveryCoupon,
            'coupon_discount' => $couponDiscount,
            'free_over_amount_discount' => $freeOverAmountDiscount,
            'referral_discount' => $referralDiscount,
        ];
    }

    /**
     * The same five figures, once per currency the period's orders were sold in -- or once in all, as today.
     *
     * This is the expense half of owner-register decision §3.7, whose order half is
     * {@see \App\Services\Admin\Reports\TransectionReportPdfService::totalsInBlocks()} and whose recorded reasoning is
     * `DECISIONS.md`, "Owner-register decision §3.7 -- how a labelled total over six currencies is printed". The two summary
     * documents had the same defect: the screen they summarise prints every row in the money its own order was sold in, and the
     * documents added riyals to dinars. **On the default reading this returns exactly one block whose currency is null**, which
     * the view renders through `orderMoney()` with a null currency -- byte for byte the expression the document has always used.
     * So the document does not move until the setting does.
     *
     * Grouping costs nothing here: `expenseBorneBy()` walks the orders once and this walks them once, and every figure is
     * accumulated by the SAME four questions -- `isBorneBy`, the coupon's type, `is_shipping_free` with its bearer, and the
     * referral discount -- so neither answer can drift from the other. The one thing that is not shared is the addition itself,
     * and the four parts are disjoint by construction in both.
     *
     * Each block carries the currency as a pseudo-order (`currency_code` and `currency_rate`), which is what
     * {@see \App\Services\Storefront\StorefrontCurrency::withinOrderCurrency()} reads, so a block's caption and its figures
     * are read through one call path and cannot name different money. The key upper-cases and trims because the renderer does,
     * and keys the RATE as recorded: one currency at two rates prints in two currencies and is therefore two blocks.
     *
     * @param iterable $orders delivered orders of the report's own filter, each with its `coupon` relation loaded
     * @param string $couponBearer `inhouse` for the platform's own expense, `seller` for one vendor's
     *
     * @return array<int, array{currency_code: ?string, currency_rate: float|int|string|null, totals: array<string, float>}>
     */
    public function expenseBorneByInBlocks(iterable $orders, string $couponBearer): array
    {
        if (!app(HowATotalOverManyCurrenciesIsPrinted::class)->aBlockPerCurrency()) {
            return [[
                'currency_code' => null,
                'currency_rate' => null,
                'totals' => $this->expenseBorneBy(orders: $orders, couponBearer: $couponBearer),
            ]];
        }

        $ordersByBlock = [];

        foreach ($orders as $order) {
            $ordersByBlock[$this->blockKeyOf($order)][] = $order;
        }

        ksort($ordersByBlock);

        $blocks = [];

        foreach ($ordersByBlock as $sameCurrency) {
            $blocks[] = [
                'currency_code' => $this->recordedCodeOf($sameCurrency[0]),
                'currency_rate' => $sameCurrency[0]->currency_rate ?? null,
                'totals' => $this->expenseBorneBy(orders: $sameCurrency, couponBearer: $couponBearer),
            ];
        }

        return $blocks ?: [[
            'currency_code' => null,
            'currency_rate' => null,
            'totals' => $this->expenseBorneBy(orders: [], couponBearer: $couponBearer),
        ]];
    }

    /**
     * Which block an order belongs in, and the order the blocks print in -- the same key the order summary uses.
     *
     * The leading band puts every recorded currency first, in code order, and the orders that record none last, so a reader
     * meets the money the platform could name before the money it could not. The whole key is a string so `ksort()` orders it
     * the same way on every engine and every PHP build; nothing here is sorted by the database.
     */
    private function blockKeyOf(object $order): string
    {
        $code = $this->recordedCodeOf($order);
        $rate = $order->currency_rate ?? null;

        return $code === null
            ? '2|'
            : '1|' . $code . '|' . (is_numeric($rate) ? (string) (float) $rate : '');
    }

    /** The currency code an order records, upper-cased and trimmed as the renderer reads it, or null where it records none. */
    private function recordedCodeOf(object $order): ?string
    {
        $code = $order->currency_code ?? null;

        return is_string($code) && trim($code) !== '' ? strtoupper(trim($code)) : null;
    }

    /**
     * The in-house shop's own order is the platform's expense whoever the coupon names as its bearer, which is the
     * question {@see TransactionReportService::getAdminCouponDiscount()} asks of the same column.
     */
    private function isBorneBy(object $order, string $couponBearer): bool
    {
        if ($couponBearer === 'inhouse') {
            return $order->coupon_discount_bearer == 'inhouse'
                || ($order->coupon_discount_bearer == 'seller' && $order->seller_is == 'admin');
        }

        return $order->coupon_discount_bearer == $couponBearer;
    }
}
