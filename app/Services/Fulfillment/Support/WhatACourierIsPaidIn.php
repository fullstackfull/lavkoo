<?php

namespace App\Services\Fulfillment\Support;

use App\Models\Order;

/**
 * The currency a shipment is stamped with, and the one setting that settles which currency a courier is actually paid in
 * (C-15, finding E11-F02; decided in docs/gcc/DECISIONS.md, financial decision 2).
 *
 * As it ships every shipment carries the currency the configuration names, whatever market the order was sold in. The answer that was
 * chosen, `the_orders_market`, is one setting away: a Kuwaiti order is then a dinar shipment, stamped and stated in dinars.
 *
 * This class answers two questions and converts nothing: which currency a shipment is STAMPED with, and which currencies an account SETTLES
 * in. {@see ProviderCurrency} states the figures, and {@see \App\Services\Fulfillment\FulfillmentMoney::assess()} sends a shipment only where
 * the three agree. Neither carrier's order names a currency, so an amount means whatever its account settles in: five dinars of cash on an
 * account that settles in riyals would be collected as five riyals. Such a shipment is HELD, with the existing `hold_currency_unconvertible`,
 * which an operator already knows and which releases itself once the account can settle it.
 */
final class WhatACourierIsPaidIn
{
    /** The default: one currency for every provider, as the configuration names it and as the platform has always done. */
    public const AS_CONFIGURED_TODAY = 'as_configured_today';

    /** Option B, the one decided: the currency the customer was charged in, from the order's own storefront snapshot. */
    public const THE_ORDERS_MARKET = 'the_orders_market';

    /** Option C: the currency the provider account itself settles in. No amount is converted into it, so another currency's order is held. */
    public const THE_PROVIDER_ACCOUNT = 'the_provider_account';

    /** The setting of an account that lists the currencies it settles in. An account that keeps none settles in the configured one alone. */
    public const SETTLEMENT_CURRENCIES = 'settlement_currencies';

    /** Which rule is in force. An unrecognised value is read as the default, so a typo in the environment cannot move money. */
    public static function rule(): string
    {
        $named = (string) config('fulfillment.settlement_currency');

        return in_array($named, [self::THE_ORDERS_MARKET, self::THE_PROVIDER_ACCOUNT], true) ? $named : self::AS_CONFIGURED_TODAY;
    }

    /**
     * The ISO code a shipment of this order on this account is stamped with.
     *
     * Every answer falls back to the configured currency rather than to nothing: an order sold before the storefront snapshot
     * existed names no currency, and an account that has not been told which currency it settles in has not been
     * configured for one. Guessing in either case would stamp a label nobody chose.
     */
    public static function forOrder(?Order $order, ?ProviderConfig $account = null): string
    {
        $configured = CurrencyCode::provider();

        return match (self::rule()) {
            self::THE_ORDERS_MARKET => CurrencyCode::canonical($order?->currency_code) ?? $configured,
            self::THE_PROVIDER_ACCOUNT => $account === null ? $configured : self::settledBy($account)[0],
            default => $configured,
        };
    }

    /**
     * The currencies this account settles in: the ones it lists, and the configured one alone where it lists none.
     *
     * @return non-empty-list<string> ISO codes, whatever spelling the account was given
     */
    public static function settledBy(ProviderConfig $account): array
    {
        $listed = array_values(array_unique(array_filter(array_map(CurrencyCode::canonical(...), $account->list(self::SETTLEMENT_CURRENCIES)))));

        return $listed === [] ? [CurrencyCode::provider()] : $listed;
    }
}
