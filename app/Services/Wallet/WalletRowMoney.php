<?php

namespace App\Services\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Storefront\LedgerOrigin;

/**
 * The money one movement of a customer's wallet is in, as the pair the money helpers read of an order.
 *
 * A movement records its currency and no rate beside it (E-05), and `orderMoney()` honours a currency only at the rate of one, so a movement handed to it as it
 * stands would always be printed in the platform's own money. What it records is the currency of the MARKET it was made in, which is not always the unit of its
 * figures: a reward for a referral is ten of the platform's riyals whatever the referred customer bought, and the row still names the dinars of that order. So the
 * currency is honoured for the figures known to be counted in it and for no other, and every other figure gets the empty pair, which prints it the way it always was:
 *
 *  - the amount of a sale, of what was given back for one, and of a gateway top-up, whose currency is the one the order or the gateway took ({@see of()});
 *  - nothing else, until the market keeps its customers' balances itself ({@see MarketBalanceAuthority}). Such a balance is in the market's money, and whatever was
 *    added to it was added as that money. Every other balance is one number over every market, and its last movement does not say what it is counted in.
 *
 * A platform that converts from a base currency divides what the wallet's writer is handed by a rate on the way in: a top-up of 100 riyals is kept as 26.67 and a
 * return of 5.505 dinars as 1.468, and either would be told as a quarter of itself. There only the wallet's payment for a checkout is known to be kept as it was sold
 * ({@see \App\Services\Customer\WalletPosting::alreadyInTheStoredUnit()}).
 */
final class WalletRowMoney
{
    /** The movements whose amount is taken from an order, or from the payment of a top-up. A list and not an exception: a type nobody has read prints as before. */
    private const TYPES_WITH_THE_AMOUNT_OF_THEIR_SALE = ['order_place', 'due_payment_for_order', 'order_refund', 'return_order_amount_by_admin', 'add_fund'];

    /**
     * The money of the credit and the debit of one movement.
     *
     * @param object|array<string, mixed>|null $movement a row of `wallet_transactions`
     *
     * @return array{currency_code: ?string, currency_rate: ?int}
     */
    public static function of(object|array|null $movement): array
    {
        $isInTheRecordedCurrency = self::thePlatformConverts()
            ? data_get($movement, 'source_type') === LedgerOrigin::ORDER_GROUP
            : in_array(data_get($movement, 'transaction_type'), self::TYPES_WITH_THE_AMOUNT_OF_THEIR_SALE, true)
                || self::theMarketKeepsItsOwnBalance(movement: $movement);

        return self::recordedCurrency(movement: $movement, isHonoured: $isInTheRecordedCurrency);
    }

    /**
     * The money of the balance one movement leaves, and of a bonus the platform adds to it, which is worked out of figures the platform keeps in its own money.
     *
     * @param object|array<string, mixed>|null $movement a row of `wallet_transactions`
     *
     * @return array{currency_code: ?string, currency_rate: ?int}
     */
    public static function ofTheBalance(object|array|null $movement): array
    {
        return self::recordedCurrency(
            movement: $movement,
            isHonoured: !self::thePlatformConverts() && self::theMarketKeepsItsOwnBalance(movement: $movement),
        );
    }

    /**
     * Whether every one of these movements is printed in the platform's own money, which is when a list of them may name that money once, at its head.
     *
     * A balance is in another money only where the amount beside it is too, so the amounts answer for both.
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

    private static function thePlatformConverts(): bool
    {
        return getWebConfig(name: 'currency_model') === MULTI_CURRENCY;
    }

    private static function theMarketKeepsItsOwnBalance(object|array|null $movement): bool
    {
        return app(MarketBalanceAuthority::class)->appliesTo(data_get($movement, MarketBalanceKind::MARKET_COLUMN));
    }

    /** @return array{currency_code: ?string, currency_rate: ?int} */
    private static function recordedCurrency(object|array|null $movement, bool $isHonoured): array
    {
        $code = $isHonoured ? data_get($movement, 'currency_code') : null;

        return ['currency_code' => $code, 'currency_rate' => $code === null ? null : 1];
    }
}
