<?php

namespace App\Services\Referral;

use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Customer\WalletPosting;

/**
 * What the first-order referral reward pays, when five writers disagreed about the unit (E-16, finding R-039).
 *
 * `ref_earning_exchange_rate` is stored in USD: the admin screen labels the field in the DEFAULT currency
 * (`resources/views/admin-views/customer/customer-settings.blade.php`), shows `Convert::default($stored)` and saves
 * `currencyConverter($posted)`, which divides by the default currency's rate. The wallet ledger is stored in USD too, and
 * every wallet writer divided what it was handed by that same rate.
 *
 * So what reached the ledger depended on what each site handed the writer, and five sites handed it two different things.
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
 * The referrer was therefore paid the reward, or a little over a quarter of it, according to which surface marked the order
 * delivered -- for the same order, the same referrer and the same setting. On a single-currency store the rate is 1 and the
 * five agree on every reward the shop's displayed decimals can hold, which is why this has never shown on the shipped
 * configuration or in Saudi Arabia.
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
 * Which of the two figures is right was a question about the unit a wallet credit is stored in, and it is financial decision 11 of
 * docs/gcc/DECISIONS.md. Both readings live here:
 *
 *   'one_figure_for_every_writer'    what ships: every site pays the shared writer's figure, so the ledger stores the setting itself
 *                                    whichever surface marked the order delivered
 *   'as_each_writer_does_today'      the table above, site by site. An unrecognised value is read as this one: a typo must not carry
 *                                    a decision
 *
 * **The one figure is the shared writer's and not the other four's**: it is the reading the admin panel, seller API v2 and the website
 * have always had, and the only one that pays what the admin screen's own label says it set.
 *
 * The one figure is a STORED figure, so how it reaches the wallet is {@see HowAStoredFigureReachesTheWallet}'s to say. The other is not:
 * a site that hands the raw setting over has no pair of conversions to drop, only the writer's own division, and dropping that would be
 * this class's other reading under another setting's name. So it keeps paying what this setting says it pays, whatever that one says.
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
     * The posting this site pays the referrer with, from the stored setting.
     *
     * A site this class does not know is paid what the shared writer is paid, because a new path that credits a referrer has
     * no history to preserve and the shared writer's figure is the one the admin screen's label promises.
     */
    public static function postingFor(string $site, float|int|string|null $setting, string $reference): WalletPosting
    {
        $stored = (float) $setting;

        if (self::reading() === self::AS_EACH_WRITER_DOES_TODAY && in_array($site, self::PAY_THE_STORED_FIGURE_TODAY, true)) {
            return WalletPosting::of(transactionType: 'add_fund_by_admin', amount: $stored, reference: $reference);
        }

        return HowAStoredFigureReachesTheWallet::posting(
            path: HowAStoredFigureReachesTheWallet::REFERRAL_REWARD,
            transactionType: 'add_fund_by_admin',
            storedFigure: $stored,
            reference: $reference,
        );
    }
}
