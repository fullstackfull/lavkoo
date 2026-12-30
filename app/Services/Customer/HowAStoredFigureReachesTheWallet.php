<?php

namespace App\Services\Customer;

use App\Services\Loyalty\WhatAPointIsWorth;
use App\Services\Money\MoneyRules;

/**
 * How a figure the platform STORES reaches a customer's wallet, answered once for every path that holds one (e:396, e:397).
 *
 * `users.wallet_balance` is kept in the platform's own money, and so is what each of these paths starts from: the two amounts an order
 * edit leaves behind, a refund request's amount, the referral reward, and what points are worth while the rule in force counts them in
 * dollars. A figure that is in the wallet's unit already has nothing to be converted into. Every path converted it all the same, each in
 * its own way, because the writer divides what it is handed by the default currency's rate ({@see WalletPosting::of()}):
 *
 * | path | what it hands the writer | 40 stored, the riyal at 3.75 | 33.3355 stored, one currency, 2 decimals shown |
 * |---|---|---|---|
 * | an order edit gives money back | the figure itself | **10.67**, and the seller's earning loses 40 | 33.3355 |
 * | an order edit's due, paid from the wallet | the figure itself | **10.67**, and the platform books 40 | 33.3355 |
 * | the refund desk, the referral reward | times the rate, FLOORED at the decimals the shop shows | 40 | **33.33** |
 * | points, while a rate of them buys a dollar | times the rate as the currency's own places round it | 40 | 33.3355 |
 *
 * The first two are divided and were never multiplied, so a customer is paid a little over a quarter of what they are owed and charged a
 * little over a quarter of what they owe. The others multiply first and the division undoes it, all but what the floor took on the way --
 * and, in the third row, all but a move of the rate: `usdToDefaultCurrency()` multiplies by the rate the session first read and the writer
 * divides by the row, so a panel that was open while the riyal went from 3.75 to 4.00 credits 37.50 for 40.
 *
 *   'as_each_path_does_today'  the table above, to the digit
 *   'order_edits_as_stored'    what ships: the two movements of an order edit go in as stored and every other path converts as today. In a
 *                              store that sells in one currency the rate is one and the two readings are one figure, so nothing moves
 *                              there; in any other store the first two rows are simply wrong
 *   'every_path_as_stored'     every path goes in as stored, so the points, refund and referral credits come out of one helper. It does
 *                              not ship, because a store of one currency takes the floor too: there an amount finer than the decimals
 *                              shown is credited whole, which is up to one unit of the last of those decimals more than today
 *
 * An unrecognised value is read as `as_each_path_does_today`: a typo must not carry a decision.
 *
 * **Money that is not a stored figure does not come through here, and is divided once by the writer:** what an administrator types; what a
 * till takes; a refund that gives back the original payment ({@see \App\Services\Storefront\RefundPayout}); points under the other two
 * rules of {@see WhatAPointIsWorth}; and a referral reward at the sites that hand over the raw setting, for as long as
 * {@see \App\Services\Referral\WhatAReferralRewardPays} is told to keep them apart -- that is its own setting and this one never
 * overrides it. A top-up is not here either: what a payment is worth goes in as stored under every reading, because it is the same figure.
 * And a CANCELLED order gives back what was taken for it, as it stands and under every reading ({@see \App\Services\Refund\CancellationRefund}).
 */
final class HowAStoredFigureReachesTheWallet
{
    public const SETTING = 'gcc.wallet.how_a_stored_figure_reaches_the_wallet';

    /** Every path converts as it always has. */
    public const AS_EACH_PATH_DOES_TODAY = 'as_each_path_does_today';

    /** What ships: the two movements of an order edit go in as stored, and every other path as today. */
    public const ORDER_EDITS_AS_STORED = 'order_edits_as_stored';

    /** Every path goes in as stored, through this one helper. */
    public const EVERY_PATH_AS_STORED = 'every_path_as_stored';

    /** An edited order costs less than was paid for it, and the difference goes back into the wallet. */
    public const ORDER_EDIT_RETURN = 'order_edit_return';

    /** An edited order costs more than was paid for it, and the customer pays the difference from the wallet. */
    public const ORDER_EDIT_DUE = 'order_edit_due';

    /** The refund request's own amount, where no record of the original payment answers instead. */
    public const REFUND_DESK = 'refund_desk';

    public const REFERRAL_REWARD = 'referral_reward';

    /** Points, where the rule in force says how many dollars they are worth. */
    public const LOYALTY_POINTS = 'loyalty_points';

    /** @var array<string, list<string>> each reading, and the paths that hand their figure over as it is stored under it */
    private const READINGS = [
        self::AS_EACH_PATH_DOES_TODAY => [],
        self::ORDER_EDITS_AS_STORED => [self::ORDER_EDIT_RETURN, self::ORDER_EDIT_DUE],
        self::EVERY_PATH_AS_STORED => [
            self::ORDER_EDIT_RETURN,
            self::ORDER_EDIT_DUE,
            self::REFUND_DESK,
            self::REFERRAL_REWARD,
            self::LOYALTY_POINTS,
        ],
    ];

    /** Whether the installation chose the whole figure on every path, whatever its owner decided since. */
    public static function isEveryPathInTheEnvironment(): bool
    {
        return config(self::SETTING) === self::EVERY_PATH_AS_STORED;
    }

    public static function reading(): string
    {
        if (MoneyRules::isOn(rule: MoneyRules::WHOLE_AMOUNTS_REACH_THE_WALLET)) {
            return self::EVERY_PATH_AS_STORED;
        }

        $chosen = (string) config(self::SETTING, self::AS_EACH_PATH_DOES_TODAY);

        // Switched on in the environment and off by the owner: what is left of it is what ships.
        return match (true) {
            $chosen === self::EVERY_PATH_AS_STORED => self::ORDER_EDITS_AS_STORED,
            array_key_exists($chosen, self::READINGS) => $chosen,
            default => self::AS_EACH_PATH_DOES_TODAY,
        };
    }

    /**
     * The posting that moves this stored figure, whichever way its path has it reach the wallet.
     *
     * @param array<string, mixed>|object $paymentData the payment it belongs to: an array, or the payment row itself
     */
    public static function posting(
        string $path,
        string $transactionType,
        float $storedFigure,
        ?string $reference = null,
        array|object $paymentData = [],
    ): WalletPosting {
        if (in_array($path, self::READINGS[self::reading()], true)) {
            return WalletPosting::ofAStoredFigure(
                transactionType: $transactionType,
                amount: $storedFigure,
                reference: $reference,
                paymentData: $paymentData,
            );
        }

        return WalletPosting::of(
            transactionType: $transactionType,
            amount: self::asThePathHandsItOverToday(path: $path, storedFigure: $storedFigure),
            reference: $reference,
            paymentData: $paymentData,
        );
    }

    /** No default arm: a path nobody named has no conversion of its own to keep, and guessing one here would move money. */
    private static function asThePathHandsItOverToday(string $path, float $storedFigure): float
    {
        return match ($path) {
            self::ORDER_EDIT_RETURN, self::ORDER_EDIT_DUE => $storedFigure,
            self::REFUND_DESK, self::REFERRAL_REWARD => (float) usdToDefaultCurrency(amount: $storedFigure),
            self::LOYALTY_POINTS => WhatAPointIsWorth::dollarsInTheStoresMoney($storedFigure),
        };
    }
}
