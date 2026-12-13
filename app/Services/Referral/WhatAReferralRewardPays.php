<?php

namespace App\Services\Referral;

/**
 * What the first-order referral reward pays, when five writers disagree about the unit (E-16, finding R-039).
 *
 * `ref_earning_exchange_rate` is stored in USD: the admin screen labels the field in the DEFAULT currency
 * (`resources/views/admin-views/customer/customer-settings.blade.php`), shows `Convert::default($stored)` and saves
 * `currencyConverter($posted)`, which divides by the default currency's rate. The wallet ledger is stored in USD too, and
 * every wallet writer converts what it is handed with `Convert::usd()`, which divides by that same rate.
 *
 * So what reaches the ledger depends on what each site hands the writer, and five sites hand it two different things.
 * Measured on 2026-12-13 with the setting at 10 and a SAR default of 3.75 per USD:
 *
 * | site | hands the writer | the ledger stores |
 * |---|---|---|
 * | `OrderManager::generateReferBonusForFirstOrder`, the shared writer | `usdToDefaultCurrency(10)` = 37.50 | **10.00** |
 * | `Vendor\Order\OrderController::updateStatus` | `floatval(10)` | **2.67** |
 * | `RestAPI\v3\seller\OrderController::order_detail_status` | `floatval(10)` | **2.67** |
 * | `RestAPI\v3\seller\OrderController::updateOrderDetails` | `floatval(10)` | **2.67** |
 * | `RestAPI\v2\delivery_man\DeliveryManController::update_order_status` | `floatval(10)` | **10.00**, not its own: see below |
 *
 * The referrer is therefore paid the reward, or a little over a quarter of it, according to which surface marked the order
 * delivered -- for the same order, the same referrer and the same setting. On a single-currency store the rate is 1 and the
 * five agree, which is why this has never shown on the shipped configuration or in Saudi Arabia.
 *
 * Two of those routes call BOTH writers, and `ReferralRewardService::creditOnce` allows one grant row per referral, so in those
 * two **whichever call comes first pays and the other is dead code**. Seller API v3's `order_detail_status` has its inline credit
 * ABOVE `generateReferBonusForFirstOrder`, so the seller app pays 2.67 and the shared writer's call there is the dead one. The
 * courier's app has it BELOW, so the shared writer pays 10.00 and the inline credit is the dead one -- and the courier's
 * conditions are narrower than the shared writer's in every other respect (it adds `wallet_status` and `payment_status == 'paid'`
 * and reads the same saved `order_status`), so there is no order it pays and the shared writer does not. The same two calls, in
 * the opposite order, pay a referrer two different amounts.
 *
 * The courier's site is wired here all the same, because what makes it dead is the order of two calls in one method and nothing
 * holds that order still; wired, it cannot come back to life paying the figure nobody chose.
 *
 * Which of the two figures is right is a question about the unit a wallet credit is stored in, which is E-16 and the owner's:
 * docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 11. So both readings live here and the default is the platform exactly as it
 * runs today, site by site, to the halalah -- no referrer's wallet moves while the question is open. An unrecognised value is
 * read as the default.
 *
 *   'as_each_writer_does_today'      the default: the table above, unchanged
 *   'one_figure_for_every_writer'    every site hands the writer what the shared writer hands it, so the ledger stores the
 *                                    setting itself on every surface
 *
 * **The one figure is the shared writer's and not the other four's**, and that is the owner's to confirm rather than this
 * class's to assume: it is the reading the admin panel, seller API v2 and the website have always had, it is the only one that
 * pays what the admin screen's own label says it set, and it pays MORE than four of the five sites do today. It is adopted by
 * the setting and not by shipping.
 */
final class WhatAReferralRewardPays
{
    public const SETTING = 'gcc.referral.what_a_referral_reward_pays';

    public const AS_EACH_WRITER_DOES_TODAY = 'as_each_writer_does_today';

    public const ONE_FIGURE_FOR_EVERY_WRITER = 'one_figure_for_every_writer';

    /** The site that hands the writer the figure in the default currency, which is the one the ledger stores unchanged. */
    public const SHARED_WRITER = 'shared_writer';

    public const VENDOR_PANEL = 'vendor_panel';

    public const DELIVERY_MAN_APP = 'delivery_man_app';

    public const SELLER_API_V3_ORDER_DETAIL_STATUS = 'seller_api_v3_order_detail_status';

    public const SELLER_API_V3_UPDATE_ORDER_DETAILS = 'seller_api_v3_update_order_details';

    /** @var list<string> */
    private const READINGS = [self::AS_EACH_WRITER_DOES_TODAY, self::ONE_FIGURE_FOR_EVERY_WRITER];

    /**
     * The four sites that hand the writer the stored figure unconverted, which the writer then divides by the rate again.
     *
     * Three of them reach the ledger. The fourth, the courier's app, is unreachable today for the reason in the class docblock,
     * and is listed because its figure must stay the one it has if the order of calls in that method ever changes.
     */
    private const PAY_THE_STORED_FIGURE_TODAY = [
        self::VENDOR_PANEL,
        self::DELIVERY_MAN_APP,
        self::SELLER_API_V3_ORDER_DETAIL_STATUS,
        self::SELLER_API_V3_UPDATE_ORDER_DETAILS,
    ];

    public static function reading(): string
    {
        $chosen = (string) config(self::SETTING, self::AS_EACH_WRITER_DOES_TODAY);

        return in_array($chosen, self::READINGS, true) ? $chosen : self::AS_EACH_WRITER_DOES_TODAY;
    }

    /**
     * The amount this site hands its wallet writer, from the stored setting.
     *
     * A site this class does not know is paid what the shared writer is paid, because a new path that credits a referrer has
     * no history to preserve and the shared writer's figure is the one the admin screen's label promises.
     */
    public static function amountFor(string $site, float|int|string|null $setting): float
    {
        $stored = (float) $setting;

        if (self::reading() === self::AS_EACH_WRITER_DOES_TODAY && in_array($site, self::PAY_THE_STORED_FIGURE_TODAY, true)) {
            return $stored;
        }

        return (float) usdToDefaultCurrency(amount: $stored);
    }
}
