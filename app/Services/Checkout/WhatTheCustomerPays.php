<?php

namespace App\Services\Checkout;

/**
 * What a checkout is paid with, for the groups {@see \App\Utils\OrderManager::processOrderGenerateData()} answers: the figure each order is
 * written with. The discount of an invited customer comes off after the tax, so `order_amount_with_tax` alone is not it: a card and a wallet
 * were charged that while the order, and a customer who paid in cash, had the discount.
 */
final class WhatTheCustomerPays
{
    /** @param array<string, mixed> $group */
    public static function ofAnOrder(array $group): float
    {
        return $group['order_amount_with_tax'] - ($group['refer_and_earn_discount'] ?? 0);
    }

    /** @param iterable<array<string, mixed>> $groups */
    public static function ofTheOrders(iterable $groups): float
    {
        return (float) collect($groups)->sum(self::ofAnOrder(...));
    }
}
