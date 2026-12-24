<?php

namespace App\Services\Loyalty;

use App\Services\Customer\CustomerPointsWriter;
use App\Services\Refund\RefundClaims;
use App\Services\Storefront\LedgerOrigin;
use Illuminate\Support\Facades\DB;

/**
 * What a delivery does about its customer's points, for every channel that delivers an order (e:352, e:353).
 *
 * The admin panel, the vendor panel, the three sites of the seller APIs and the courier's app each hand over the order they have just
 * moved, and this gathers the facts, asks {@see WhenADeliveryEarnsPoints} whether the channel earns, and credits. Five of them carried a
 * copy of it and the sixth had none, so whether an order earned, and how much, was a matter of who pressed the button.
 *
 * How many points is one of three answers. With {@see PointsRecordedOnTheLines} in force it is what the order's lines record. Otherwise,
 * under the one rule, it is {@see LoyaltyEarning::pointsOfTheOrder()}, the same for every channel. And as the platform ships it is each
 * channel's own conversion, kept to the digit: the panels floor the money at the default currency's decimals and the seller APIs round it
 * to two, so an order of 99.996 at 10% earns 9 points or 10.
 */
final class PointsOfADelivery
{
    public function __construct(
        private readonly TheOrdersLoyaltyReward $reward,
        private readonly PointsRecordedOnTheLines $recorded,
        private readonly LoyaltyEarning $earning,
        private readonly RefundClaims $claims,
    ) {
    }

    /**
     * @param object $order the order as the channel left it: its money and its payment are read after the move and not before it
     * @param string $surface the caller, for the log line of a store that holds no rate to count points from
     */
    public function credit(string $channel, object $order, bool $isDelivered, string $surface): void
    {
        $record = $this->reward->rowFor(orderId: $order['id']);

        if (!WhenADeliveryEarnsPoints::earns(channel: $channel, facts: $this->factsOf(order: $order, isDelivered: $isDelivered, record: $record))) {
            return;
        }

        if (PointsRecordedOnTheLines::areInForce()) {
            $this->recorded->creditTheDelivery(order: $order, surface: $surface);

            return;
        }

        $oneRule = WhenADeliveryEarnsPoints::reading() === WhenADeliveryEarnsPoints::ONE_RULE;
        $countedFrom = $oneRule ? 0.0 : $this->theOrdersMoneyAsItsChannelConvertsIt(channel: $channel, order: $order, surface: $surface);
        $points = $oneRule ? $this->earning->pointsOfTheOrder(order: $order, surface: $surface) : null;

        if ($countedFrom === null || ($oneRule && $points === null)) {
            return;
        }

        $credit = static fn (): bool => CustomerPointsWriter::write(
            customerId: $order['customer_id'],
            reference: (string) $order['id'],
            amount: $countedFrom,
            transactionType: 'order_place',
            origin: LedgerOrigin::order(id: $order['id']),
            pointsOfTheOrder: $points,
        );

        // IDEM-08: the record is claimed before its points are credited and inside the transaction that credits them, so of two deliveries
        // of one order one is paid, and a credit that fails gives the claim back.
        WhenADeliveryEarnsPoints::claimsTheRewardRow(channel: $channel)
            ? DB::transaction(fn (): bool => $this->claims->claimRewardDelivered($record->id) && $credit())
            : $credit();
    }

    private function factsOf(object $order, bool $isDelivered, ?object $record): DeliveryEarnFacts
    {
        $platformsProgramme = getWebConfig(name: 'loyalty_point_status');

        return new DeliveryEarnFacts(
            statusIsDelivered: $isDelivered,
            isGuest: (bool) $order['is_guest'],
            paymentIsPaid: $order['payment_status'] == 'paid',
            walletIsOn: getWebConfig(name: 'wallet_status') == 1,
            programmeIsOn: WhenADeliveryEarnsPoints::reading() === WhenADeliveryEarnsPoints::ONE_RULE
                ? $this->earning->programmeIsOn(origin: LedgerOrigin::order(id: $order['id']))
                : $platformsProgramme == 1,
            pointsForEachOrder: (getWebConfig(name: 'loyalty_point_for_each_order') ?? $platformsProgramme) == 1,
            rewardIsClaimable: $this->reward->isClaimable(row: $record),
            hasSeller: $order['seller_id'] != null,
        );
    }

    private function theOrdersMoneyAsItsChannelConvertsIt(string $channel, object $order, string $surface): ?float
    {
        $beforeConversion = $order['order_amount'] - $order['shipping_cost'];

        return in_array($channel, [WhenADeliveryEarnsPoints::ADMIN_PANEL, WhenADeliveryEarnsPoints::VENDOR_PANEL], true)
            ? WhatPointsAreCountedFrom::theOrdersMoneyAsAPanelConvertsIt(orderId: $order['id'], beforeConversion: $beforeConversion, surface: $surface)
            : WhatPointsAreCountedFrom::theOrdersMoney(orderId: $order['id'], beforeConversion: $beforeConversion, surface: $surface);
    }
}
