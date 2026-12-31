<?php

namespace App\Services\Commerce;

use App\Services\Customer\WhatACustomerBought;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the shop knows of a customer from their orders, read the same way for one customer and for all of them at once.
 *
 * An order that was cancelled, failed or came back is no purchase. Money of two currencies is never added up: what a customer spent is the most they spent in any one
 * of them (an order that names none was paid in the shop's own), so a rule "at least 500" holds for whoever reached 500 of one currency, and for nobody who only reaches it with riyals and dinars together.
 */
final class OrdersThatCount
{
    /** @return Builder one row for each customer: customer_id, orders_count, last_order_at, total_spent */
    public static function byCustomer(?int $customerId = null): Builder
    {
        $inOneMoney = self::kept(orders: DB::table('orders'))
            ->where('is_guest', 0)
            ->when($customerId !== null, static fn (Builder $orders): Builder => $orders->where('customer_id', $customerId))
            ->groupBy('customer_id', 'money')
            ->selectRaw("COALESCE(NULLIF(currency_code, ''), ?) as money", [app(StorefrontCurrency::class)->platformCurrencyCode() ?? ''])
            ->selectRaw('customer_id, COUNT(*) as orders_count, MAX(created_at) as last_order_at, COALESCE(SUM(order_amount), 0) as spent');

        return DB::query()->fromSub($inOneMoney, 'in_one_money')
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(orders_count) as orders_count, MAX(last_order_at) as last_order_at, MAX(spent) as total_spent');
    }

    public static function kept(Builder $orders): Builder
    {
        return $orders->whereNotIn('orders.order_status', WhatACustomerBought::LEFT);
    }
}
