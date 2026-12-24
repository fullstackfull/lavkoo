<?php

namespace App\Services\Customer;

use App\Services\Loyalty\WhatAPointIsWorth;
use App\Utils\Convert;
use App\Utils\Helpers;

/**
 * What one write to a customer's wallet moves: an amount to credit, an amount to debit and a bonus, all in the currency the
 * balance is stored in, plus what the ledger row should say about them.
 *
 * This is where the shaping lives — "how much", given a transaction type and an amount. CustomerWalletWriter is where the
 * balance is read and written. They are apart on purpose: the lost update and the row that disagreed with the balance were both
 * in the writing, and keeping the arithmetic out of it means one locked writer serves every caller, whatever unit the caller holds
 * its figure in.
 *
 * ## One question decides the conversion: which unit is the amount in
 *
 * {@see of()} is for money in the store's own currency and divides it by the default currency's rate, once. {@see ofAStoredFigure()} and
 * {@see alreadyInTheStoredUnit()} are for a figure the platform keeps, which is in the balance's unit already and is not converted at
 * all. A caller that holds a stored figure and hands it to `of()` is wrong by the whole rate, and one that multiplies it first so that
 * the division undoes it loses whatever the multiplication rounded off. Which of the paths that hold one do which, and what each reading
 * of the setting makes of it, is {@see HowAStoredFigureReachesTheWallet} and nowhere else (e:396).
 *
 * Four near-identical copies of this write existed (App\Traits\CustomerTrait, App\Utils\OrderManager, App\Utils\CustomerManager
 * and App\Repositories\WalletTransactionRepository) and they did not agree. Every difference that any live caller could reach was
 * kept, and named, rather than quietly resolved. The one difference that was NOT kept is the choice between currencyConverter() and
 * Convert::usd() for the final conversion: they are the same formula (system default rate over the USD rate, dividing) and differ only
 * when that rate is zero, where currencyConverter() returns the amount unconverted and Convert::usd() raises DivisionByZeroError.
 * currencyConverter() is used throughout, as three of the four copies already did.
 */
final readonly class WalletPosting
{
    /** Money given back on an order: the word the row is written with, and the one a reader has to look for to find it. */
    public const ORDER_REFUND = 'order_refund';

    /** The ledger row's `balance` is the balance the account ends with, so a posting may not carry a bonus the balance would not. */
    private function __construct(
        public string $transactionType,
        public float $credit,
        public float $debit,
        public float $bonus,
        public ?string $reference,
        public ?string $paymentMethod,
        public bool $settlesBalancesToTwoPlaces = false,
    ) {
    }

    /**
     * The posting for an amount in the store's own currency, which the default currency's rate divides into the unit the balance is kept in.
     *
     * @param array<string, mixed>|object $paymentData the payment it belongs to: an array, or the payment row itself
     */
    public static function of(string $transactionType, float $amount, ?string $reference = null, array|object $paymentData = []): self
    {
        [$credit, $debit, $bonus] = self::movementOf(transactionType: $transactionType, amount: $amount, amountIsAlreadyStored: false);

        return self::converted(
            transactionType: $transactionType,
            credit: $credit,
            debit: $debit,
            bonus: $bonus,
            reference: $reference,
            paymentData: $paymentData,
        );
    }

    /**
     * The posting for a caller that already holds the amount in the unit the balance is stored in, and so converts nothing.
     *
     * One live caller: the checkout's wallet payment (`OrderManager::placeOrder`), which has the cart's total in the stored unit
     * already and passed `$amountInUsd: true` to `CustomerManager::create_wallet_transaction` to say so. Converting such a figure a
     * second time would debit the wrong amount, and reading the bonus bands with a twice-converted figure would read the wrong band.
     *
     * The two places are part of the same shape and not a rounding of convenience: that path settles both balances to the cent, which
     * is what it did before and what every figure it is handed already is ({@see $settlesBalancesToTwoPlaces}).
     *
     * @param array<string, mixed>|object $paymentData the payment it belongs to: an array, or the payment row itself
     */
    public static function alreadyInTheStoredUnit(string $transactionType, float $amount, ?string $reference = null, array|object $paymentData = []): self
    {
        return self::unconverted(
            transactionType: $transactionType,
            amount: $amount,
            reference: $reference,
            paymentData: $paymentData,
            settlesBalancesToTwoPlaces: true,
        );
    }

    /**
     * The posting for a figure the platform STORES -- what a payment is worth, what an order edit owes or gives back, a refund request's
     * amount -- which is already in the unit the balance is kept in (e:396).
     *
     * It converts nothing, like {@see alreadyInTheStoredUnit()}, and it leaves the balance at the precision the figure arrives in, which
     * that one does not. Settling the balance to the cent is a property of the CHECKOUT, whose every figure is already at the cent; on
     * any other path it would round whatever the customer held, so a dinar balance of 10.005 would lose five fils to a credit that had
     * nothing to do with them.
     *
     * @param array<string, mixed>|object $paymentData the payment it belongs to: an array, or the payment row itself, which is what the top-up hands over
     */
    public static function ofAStoredFigure(string $transactionType, float $amount, ?string $reference = null, array|object $paymentData = []): self
    {
        return self::unconverted(
            transactionType: $transactionType,
            amount: $amount,
            reference: $reference,
            paymentData: $paymentData,
            settlesBalancesToTwoPlaces: false,
        );
    }

    /**
     * The posting that gives a customer back what an order took from them, to the digit (e:331).
     *
     * It converts nothing, like {@see ofAStoredFigure()}, and it is the one credit that is not counted in a market's unit either. What was
     * taken has already been counted in it, by the checkout that took it. Counting it again would happen where the money is given back, which
     * is a panel, and a panel serves no storefront: with `gcc.wallet.credits_in_the_markets_minor_unit` on, a dinar debit of 10.015 would
     * come back as 10.02.
     */
    public static function givingBackWhatWasTaken(float $amount, string $reference): self
    {
        return new self(
            transactionType: self::ORDER_REFUND,
            credit: $amount,
            debit: 0.0,
            bonus: 0.0,
            reference: $reference,
            paymentMethod: null,
        );
    }

    /**
     * The same movement for a credit that is exact as it stands: the share of a payment an order's customer is given back, in the unit of the
     * account it goes into ({@see \App\Services\Refund\HowAReturnReachesTheWallet}). It is converted and rounded no more, for the reason
     * {@see givingBackWhatWasTaken()} gives, and what the row says of the movement stays what its path says.
     */
    public function withCredit(float $credit): self
    {
        return new self(
            transactionType: $this->transactionType,
            credit: $credit,
            debit: $this->debit,
            bonus: $this->bonus,
            reference: $this->reference,
            paymentMethod: $this->paymentMethod,
        );
    }

    /**
     * One posting whose amount is in the stored unit as it stands. Private, because the one thing the two factories above differ in is
     * the one thing a caller must name rather than pass as a flag.
     *
     * @param array<string, mixed>|object $paymentData
     */
    private static function unconverted(string $transactionType, float $amount, ?string $reference, array|object $paymentData, bool $settlesBalancesToTwoPlaces): self
    {
        [$credit, $debit, $bonus] = self::movementOf(transactionType: $transactionType, amount: $amount, amountIsAlreadyStored: true);

        return new self(
            transactionType: $transactionType,
            // One unit for the credit, whichever of the writers is asked (E-16). Off as it ships: the amount is handed straight back.
            credit: WalletMinorUnit::credited($credit),
            debit: $debit,
            bonus: $bonus,
            reference: $reference,
            paymentMethod: $paymentData['payment_method'] ?? null,
            settlesBalancesToTwoPlaces: $settlesBalancesToTwoPlaces,
        );
    }

    /**
     * Which way an amount moves for a transaction type, and what bonus it earns: the one shaping every factory above reads.
     *
     * An unrecognised type credits and debits nothing and still writes a row, which is what all four copies did with one. A points
     * conversion is a credit like the others once the points have been turned into money; the count of points is never an amount here.
     *
     * @return array{0: float, 1: float, 2: float} credit, debit, bonus
     */
    private static function movementOf(string $transactionType, float $amount, bool $amountIsAlreadyStored): array
    {
        if ($transactionType === 'add_fund') {
            // The bonus bands (`add_fund_bonus_categories.min_add_money_amount`) are kept in the platform's own money, so an amount
            // that is not in it yet is taken there to read the band, and one that already is is read as it stands.
            return [$amount, 0.0, (float) Helpers::add_fund_to_wallet_bonus($amountIsAlreadyStored ? $amount : Convert::usd($amount))];
        }

        if (in_array($transactionType, ['add_fund_by_admin', 'order_refund', 'return_order_amount_by_admin', 'loyalty_point'], true)) {
            return [$amount, 0.0, 0.0];
        }

        if (in_array($transactionType, ['order_place', 'due_payment_for_order'], true)) {
            return [0.0, $amount, 0.0];
        }

        return [0.0, 0.0, 0.0];
    }

    /**
     * Points turned into wallet money the way the WEB controller has always turned them: through the session's exchange rate.
     *
     * This and loyaltyPointsConvertedInTheApi() give different answers for the same number of points, because the two copies
     * they come from did. Web went through loyaltyPointToLocalCurrency() and back out through localToDefaultCurrency(); the API
     * divided by the exchange-rate setting and multiplied by Convert::default(1). Under a single currency the web path divides
     * once more by session('currency_exchange_rate') and the API path does not. That disagreement is older than this class and
     * is not settled here: settling it would change what one of the two paths credits.
     *
     * Both formulas live in {@see WhatAPointIsWorth}, which hands each path its own until its setting names one rule for both.
     *
     * @param array<string, mixed>|object $paymentData the payment it belongs to: an array, or the payment row itself
     */
    public static function loyaltyPointsConvertedOnTheWeb(float $points, ?string $reference = null, array|object $paymentData = []): self
    {
        return self::ofPoints(points: $points, formula: WhatAPointIsWorth::WEB, reference: $reference, paymentData: $paymentData);
    }

    /**
     * Points turned into wallet money the way the API controllers have always turned them. See loyaltyPointsConvertedOnTheWeb()
     * for why there are two.
     *
     * @param array<string, mixed>|object $paymentData the payment it belongs to: an array, or the payment row itself
     */
    public static function loyaltyPointsConvertedInTheApi(float $points, ?string $reference = null, array|object $paymentData = []): self
    {
        return self::ofPoints(points: $points, formula: WhatAPointIsWorth::API, reference: $reference, paymentData: $paymentData);
    }

    /**
     * Points are a count until a rule says what one is worth. Where the rule in force names a stored figure they reach the wallet the way
     * every other stored figure does, and where it does not they are money in the store's own currency, which is divided like any other. In a
     * country with money of its own they are that money, whoever asks, and nothing is converted.
     *
     * @param array<string, mixed>|object $paymentData
     */
    private static function ofPoints(float $points, string $formula, ?string $reference, array|object $paymentData): self
    {
        $inTheMarketsOwnMoney = WhatAPointIsWorth::inTheMarketsOwnMoney($points);

        if ($inTheMarketsOwnMoney !== null) {
            return self::ofAStoredFigure(transactionType: 'loyalty_point', amount: $inTheMarketsOwnMoney, reference: $reference, paymentData: $paymentData);
        }

        $storedFigure = WhatAPointIsWorth::storedFigureOf($points);

        if ($storedFigure !== null) {
            return HowAStoredFigureReachesTheWallet::posting(
                path: HowAStoredFigureReachesTheWallet::LOYALTY_POINTS,
                transactionType: 'loyalty_point',
                storedFigure: $storedFigure,
                reference: $reference,
                paymentData: $paymentData,
            );
        }

        return self::of(
            transactionType: 'loyalty_point',
            amount: WhatAPointIsWorth::creditFor($points, $formula),
            reference: $reference,
            paymentData: $paymentData,
        );
    }

    /**
     * Puts the credit and debit into the currency the balance is stored in. The bonus is already in it: the bonus categories are
     * read with a converted amount and answer in store currency, so all four copies added it to the balance untouched.
     *
     * @param array<string, mixed>|object $paymentData the payment it belongs to: an array, or the payment row itself
     */
    private static function converted(string $transactionType, float $credit, float $debit, float $bonus, ?string $reference, array|object $paymentData): self
    {
        return new self(
            transactionType: $transactionType,
            // One unit for the credit, whichever of the callers is asked (E-16). Off as it ships: the amount is handed straight back.
            credit: WalletMinorUnit::credited(currencyConverter(amount: $credit)),
            debit: (float) currencyConverter(amount: $debit),
            bonus: $bonus,
            reference: $reference,
            paymentMethod: $paymentData['payment_method'] ?? null,
        );
    }
}
