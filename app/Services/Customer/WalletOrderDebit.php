<?php

namespace App\Services\Customer;

/**
 * What a wallet order debits: its stored amount rounded half up, once, at the unit a wallet debit is counted in. The balance check and the
 * debit both use that unit, so the wallet is never checked against, or debited by, a different amount than the order's (E-16).
 *
 * **The unit was TWO places, unconditionally**, which is the riyal's and the dollar's. `gcc.storefronts.currency.decimals` says the Kuwaiti
 * dinar, the Bahraini dinar and the Omani rial have THREE -- ISO 4217 -- so in those three markets two places is a unit ten times coarser
 * than the smallest coin the currency has, and an order of 10.015 was charged as 10.02: the customer paid a figure their own money cannot
 * express and the ledger row was not the order's amount. The places are read from `StorefrontCurrency::decimalsOf()`, the one authority on
 * how many places a currency has and the same one the Odoo postings and the gateway list read, and **never** from
 * `decimal_point_settings`, which is a display choice whose own admin field allows 0.
 *
 * `gcc.wallet.debit_in_the_markets_minor_unit` is the switch and it ships OFF: while it is off this rounds at two places exactly as it
 * always has, for every market, and not one query is made. With it on, a market selling in its own currency rounds at that currency's
 * places and every other request still rounds at two -- which is Saudi Arabia, the United Arab Emirates and Qatar whatever the switch says,
 * because SAR, AED and QAR have two.
 *
 * **What this deliberately does NOT do, because none of the three is this class's to answer** (E-16, tracker):
 *
 *  - the point-of-sale tills (admin, vendor, seller app) debit `currencyConverter(the server-computed sale total)` UNROUNDED and do not
 *    come through here. Two things in that sentence were stale and are corrected here: the POSTED figure stopped deciding it when
 *    `PosSaleTotal` landed, and the tills do not disagree with EACH OTHER -- two writers apply the one rule, `Pos\TillSaleWriter` for both
 *    panels and `RestAPI/v3/seller/POSController` for the app. What they disagree with is this class. Measured in
 *    `WalletDebitBoundaryCharacterizationTest::test_a_till_sale_and_a_checkout_of_one_stored_amount_currently_debit_two_figures`: under
 *    the multi-currency model a stored 10.01 is debited 10.008 at a till and 10.01 here, because the till converts into the store's money
 *    to charge it -- floored, 37.53 and not 37.54 -- and the posting converts that back, while the checkout never leaves the stored unit.
 *    Under the single-currency model, which is every installation today, the two are the same figure. Whether the tills follow the
 *    checkout's rule is half of D18;
 *  - how the figures the OTHER paths hold reach the wallet: what an order edit gives back or is still owed, a refund, the referral reward,
 *    points. That was a conversion of each path's own and is one class and one setting now, {@see HowAStoredFigureReachesTheWallet}. A
 *    top-up is no longer converted twice under any setting: what the payment is worth goes in as it is;
 *  - WHAT a point is worth, which is still two formulas: LF-1 and LF-2 are pinned, not settled ({@see \App\Services\Loyalty\WhatAPointIsWorth}).
 *    The UNIT the credits are counted in is no longer each writer's own -- {@see WalletMinorUnit::credited()} is the one helper the
 *    wallet's one writer rounds every credit through, and `placesUnder()` below is this class's own arithmetic, moved there so the credit
 *    side and the debit side cannot disagree about a market's smallest coin.
 *
 * Naming them here rather than leaving them implicit is the point: a class that says it is "the one unit" while three money paths do not
 * come through it would be the most expensive kind of comment.
 */
final class WalletOrderDebit
{
    /** The switch. Off as it ships: every market's wallet debit rounds at two places, exactly as it always has. */
    public const MARKET_MINOR_UNIT_SWITCH = 'gcc.wallet.debit_in_the_markets_minor_unit';

    /** What a wallet debit has always been rounded at, and what the riyal, the dirham, the dollar and the Qatari riyal have. */
    public const TWO_PLACES = WalletMinorUnit::TWO_PLACES;

    private function __construct(
        private readonly float $usdAmount,
        private readonly int $places,
    ) {
    }

    public static function forOrderAmount(float|int|string $orderAmountInUsd): self
    {
        $places = self::places();

        return new self(usdAmount: round((float) $orderAmountInUsd, $places), places: $places);
    }

    /**
     * The places a wallet debit is rounded at for the request being served.
     *
     * Two unless the switch is on AND the storefront being served sells in a currency of its own: a request that serves no storefront -- a
     * queue worker, a panel, a console command, and every request while the storefronts are off -- is not a claim about any market's money,
     * so it rounds where it always did.
     */
    public static function places(): int
    {
        return WalletMinorUnit::placesUnder(self::MARKET_MINOR_UNIT_SWITCH);
    }

    public function amountInUsd(): float
    {
        return $this->usdAmount;
    }

    /** The balance is read at the same unit as the debit, so the check and the balance written after it agree. */
    public function isCoveredBy(float|int|string|null $walletBalanceInUsd): bool
    {
        return round((float) $walletBalanceInUsd, $this->places) >= $this->usdAmount;
    }
}
