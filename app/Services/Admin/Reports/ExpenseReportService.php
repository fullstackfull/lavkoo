<?php

namespace App\Services\Admin\Reports;

use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\WhoBoreTheDiscounts;
use App\Services\Reports\TotalsInCurrencyBlocks;
use InvalidArgumentException;

/**
 * What a storefront's own discounts COST the party that bore them -- the one owner of every figure the expense report shows.
 *
 * This arithmetic was written five times: the operator's expense screen and its summary document, which shared
 * {@see \App\Http\Controllers\Admin\ExpenseTransactionReportController::getExpenseTransactionSummary()}; the vendor's
 * expense screen and the vendor's summary document, which shared nothing; and a whole fifth copy of the operator's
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
 * rows of their own. The five disjoint figures are the ones that sum to `total_expense`.
 *
 * A coupon and a set bought together can be shared by the platform and the shop, so each party is charged its own part of them, read from what the order
 * recorded ({@see WhoBoreTheDiscounts}). An in-house order is the platform's expense whoever its coupon names.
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

    public function __construct(private readonly WhoBoreTheDiscounts $whoBore)
    {
    }

    /**
     * @param iterable $orders delivered orders of the report's own filter, each with its `coupon` relation loaded
     * @param string $couponBearer `inhouse` for the platform's own expense, `seller` for one vendor's
     *
     * @return array{total_expense: float, free_delivery: float, free_delivery_coupon: float, coupon_discount: float, set_discount: float, free_over_amount_discount: float, referral_discount: float}
     */
    public function expenseBorneBy(iterable $orders, string $couponBearer): array
    {
        $freeDeliveryBearer = self::THE_FREE_DELIVERY_BEARER_OF[$couponBearer]
            ?? throw new InvalidArgumentException("No party bears a storefront's discounts under the name {$couponBearer}.");

        $party = array_search($couponBearer, DiscountTerms::BEARER_OF, true);
        $this->whoBore->read($orders);
        $freeDeliveryCoupon = 0.0;
        $couponDiscount = 0.0;
        $setDiscount = 0.0;
        $freeOverAmountDiscount = 0.0;
        $referralDiscount = 0.0;

        foreach ($orders as $order) {
            $borne = $party === DiscountTerms::PLATFORM ? $this->whoBore->asReported($order) : $this->whoBore->of($order);
            if (isset($order->coupon->coupon_type) && $order->coupon->coupon_type == 'free_delivery') {
                $freeDeliveryCoupon += $borne[DiscountTerms::COUPON][$party];
            } else {
                $couponDiscount += $borne[DiscountTerms::COUPON][$party];
            }
            $setDiscount += $borne[DiscountTerms::SET][$party];

            if ($order->is_shipping_free && $order->free_delivery_bearer == $freeDeliveryBearer) {
                $freeOverAmountDiscount += (float) $order->extra_discount;
            }

            if ($couponBearer === 'inhouse') {
                $referralDiscount += (float) $order->refer_and_earn_discount;
            }
        }

        return [
            'total_expense' => $freeDeliveryCoupon + $couponDiscount + $setDiscount + $freeOverAmountDiscount + $referralDiscount,
            'free_delivery' => $freeDeliveryCoupon + $freeOverAmountDiscount,
            'free_delivery_coupon' => $freeDeliveryCoupon,
            'coupon_discount' => $couponDiscount,
            'set_discount' => $setDiscount,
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
     * accumulated by the SAME four questions -- who bore the discount, the coupon's type, `is_shipping_free` with its bearer, and the
     * referral discount -- so neither answer can drift from the other. The one thing that is not shared is the addition itself,
     * and the four parts are disjoint by construction in both.
     *
     * Each block carries the currency as a pseudo-order (`currency_code` and `currency_rate`), which is what
     * {@see \App\Services\Storefront\StorefrontCurrency::withinOrderCurrency()} reads, so a block's caption and its figures
     * are read through one call path and cannot name different money. Which block an order belongs in, and the order the blocks
     * print in, is {@see TotalsInCurrencyBlocks::groupsOf()}'s, for this document, for the order summary and for the screens.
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

        return array_values(array_map(fn (array $sameCurrency): array => [
            'currency_code' => $sameCurrency['currency_code'],
            'currency_rate' => $sameCurrency['currency_rate'],
            'totals' => $this->expenseBorneBy(orders: $sameCurrency['rows'], couponBearer: $couponBearer),
        ], TotalsInCurrencyBlocks::groupsOf(rows: $orders)));
    }
}
