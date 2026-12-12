<?php

namespace App\Services\Payments;

/**
 * Whether an order may be marked delivered while its money is not in (D1-11).
 *
 * Marking an order delivered is not only a status. Every one of the five channels that writes it also writes
 * `orders.payment_status = 'paid'` and `order_details.payment_status = 'paid'`, settles the shop and the platform's commission
 * (`OrderRepository::manageWalletOnOrderStatusChange` -> `DeliverySettlement`) and credits the courier. So a delivery written against an
 * order the gateway never captured books money nobody received AND removes the only record that it is owed: nothing afterwards says the
 * order is unpaid, because the delivery said it was paid.
 *
 * Five places decide this and they give three different answers. Measured on this tree, for a move to `delivered`:
 *
 * | | prepaid and unpaid | cash on delivery, unpaid | writes `payment_status` paid |
 * |---|---|---|---|
 * | admin panel (`Admin\Order\OrderController::updateStatus`) | **allowed** | allowed | yes |
 * | vendor panel (`Vendor\Order\OrderController::updateStatus`) | refused | allowed | yes |
 * | seller API v2 (`RestAPI\v2\seller\OrderController::order_detail_status`) | refused | **refused** | yes |
 * | seller API v3 (`RestAPI\v3\seller\OrderController::order_detail_status`) | **allowed** | allowed | yes |
 * | delivery man app (`RestAPI\v2\delivery_man\DeliveryManController::update_order_status`) | **allowed** | allowed | yes |
 *
 * Cash on delivery is unpaid until it is delivered, by definition, so a channel that refuses every unpaid order refuses every COD
 * delivery: that is seller API v2, and it is a workflow rather than an oversight -- its message is "Before delivered you need to make
 * payment status paid!" and the same app has `update-payment-status` to record the cash with. Nothing here loosens it.
 *
 * The three `allowed` cells in the first column are the ones that cost money, and they are the live admin panel and the live seller app.
 * The condition the vendor panel already applies -- a prepaid order whose payment is not paid may not be marked delivered -- is the one
 * rule, and it is NEVER more permissive than what a channel does today: the readings are
 *
 *   'as_each_channel_does_today'  the default: the table above, unchanged, to the condition
 *   'one_rule'                    each channel's own refusal, AND the vendor panel's prepaid-unpaid refusal on top of it
 *
 * It ships on the default, not because the default is right but because the one rule TAKES AWAY something an operator can do today: an
 * admin who has the money in hand and delivers before recording it is refused until they record it (`update-payment-status`, which both
 * the panel and the seller app already have), and a courier cannot record a payment at all, so a prepaid order the office left unpaid
 * sticks until somebody in the office clears it. Which of those an operator should meet is the owner's, in
 * `docs/gcc/OPEN-FINANCIAL-DECISIONS.md`; an unrecognised value is read as the default.
 */
final class WhenADeliveryNeedsItsMoneyFirst
{
    public const SETTING = 'gcc.payments.when_a_delivery_needs_its_money_first';

    public const AS_EACH_CHANNEL_DOES_TODAY = 'as_each_channel_does_today';

    public const ONE_RULE = 'one_rule';

    public const ADMIN_PANEL = 'admin_panel';

    public const VENDOR_PANEL = 'vendor_panel';

    public const SELLER_API_V2 = 'seller_api_v2';

    public const SELLER_API_V3 = 'seller_api_v3';

    public const DELIVERY_MAN_APP = 'delivery_man_app';

    /** The word the vendor panel has always answered a prepaid order whose money is not in. */
    public const PREPAID_UNPAID = 'Please_update_the_payment_status_first';

    /** Seller API v2's own word, which asks for every payment to be recorded first, cash included. */
    public const ANY_UNPAID = 'Before delivered you need to make payment status paid!';

    /** @var list<string> */
    private const READINGS = [self::AS_EACH_CHANNEL_DOES_TODAY, self::ONE_RULE];

    public static function reading(): string
    {
        $chosen = (string) config(self::SETTING, self::AS_EACH_CHANNEL_DOES_TODAY);

        return in_array($chosen, self::READINGS, true) ? $chosen : self::AS_EACH_CHANNEL_DOES_TODAY;
    }

    /**
     * The translation key of why this channel may not write the delivery yet, or null when it may.
     *
     * The caller answers in its own shape -- the panels a `status` 0 JSON body, the seller APIs a `success` 0 one, the courier's app its
     * own -- so the rule decides and never responds.
     */
    public static function refusalKey(string $channel, DeliveryMoneyFacts $facts): ?string
    {
        if (!$facts->statusIsDelivered || $facts->paymentIsPaid) {
            return null;
        }

        return self::asThisChannelDoesToday(channel: $channel, facts: $facts)
            ?? (self::reading() === self::ONE_RULE && !$facts->isCashOnDelivery() ? self::PREPAID_UNPAID : null);
    }

    private static function asThisChannelDoesToday(string $channel, DeliveryMoneyFacts $facts): ?string
    {
        return match ($channel) {
            self::VENDOR_PANEL => $facts->isCashOnDelivery() ? null : self::PREPAID_UNPAID,
            self::SELLER_API_V2 => self::ANY_UNPAID,
            default => null,
        };
    }
}
