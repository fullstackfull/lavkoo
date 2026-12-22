<?php

namespace App\Services\Wallet;

use App\Services\Storefront\LedgerOrigin;

/**
 * The money one movement of a customer's wallet is in, as the pair the money helpers read of an order.
 *
 * A movement records its currency and no rate beside it (E-05), and `orderMoney()` honours a currency only at the rate of one, so a movement handed to it as it
 * stands would always be printed in the platform's own money. Its rate is one: the currency was copied from the order or the refund behind the movement, whose
 * amounts are in the currency they name, or taken from the market the movement was made in, which trades in that currency.
 *
 * A gateway top-up is the exception. The currency it names is the one the GATEWAY took, and a platform that converts from a base currency divides the payment by
 * its rate on the way in ({@see \App\Services\Payments\WhatAPaymentIsWorth}): 100 riyals are kept as 26.67, and printing that figure as riyals would tell a
 * customer they were credited a quarter of what they paid. There, and for a movement that records no currency, the pair is empty and the movement is printed the
 * way every movement always was.
 */
final class WalletRowMoney
{
    /**
     * @param object|array<string, mixed>|null $movement a row of `wallet_transactions`
     *
     * @return array{currency_code: ?string, currency_rate: ?int}
     */
    public static function of(object|array|null $movement): array
    {
        $wasConvertedOnTheWayIn = data_get($movement, 'source_type') === LedgerOrigin::PAYMENT && getWebConfig(name: 'currency_model') === MULTI_CURRENCY;
        $code = $wasConvertedOnTheWayIn ? null : data_get($movement, 'currency_code');

        return ['currency_code' => $code, 'currency_rate' => $code === null ? null : 1];
    }

    /**
     * Whether every one of these movements is printed in the platform's own money, which is when a list of them may name that money once, at its head.
     *
     * @param iterable<object|array<string, mixed>> $movements
     */
    public static function isThePlatformsForEvery(iterable $movements): bool
    {
        foreach ($movements as $movement) {
            if (orderCurrencyCode(order: self::of($movement)) !== getCurrencyCode()) {
                return false;
            }
        }

        return true;
    }
}
