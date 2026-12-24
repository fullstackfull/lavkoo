<?php

namespace App\Enums\Wallet;

/**
 * What came of an attempt to take cash off a delivery man's `cash_in_hand`. Anything but `Collected` means NOTHING was written: no ledger
 * row and no change to the wallet.
 *
 * The three screens that collect cash -- the admin panel, the vendor panel and the seller app -- each have their own wording for a
 * refusal, and two of them tell apart "that is more cash than they hold" from "that is not your delivery man". So the outcome is told
 * apart here rather than returned as a bare false, and each screen keeps the message it already showed.
 */
enum CourierCashCollection: string
{
    /** The ledger row was written and the same amount taken off `cash_in_hand`, in one transaction. */
    case Collected = 'collected';

    /** The wallet, read under its own lock, holds less cash than was asked for -- or there is no wallet at all. */
    case MoreThanCashInHand = 'more_than_cash_in_hand';

    /** The delivery man the wallet belongs to does not work for the shop that asked, so this is not their cash to collect. */
    case NotThisSellersCourier = 'not_this_sellers_courier';

    /** Nothing to collect: an amount that is not a positive number. */
    case NotAnAmount = 'not_an_amount';

    /** No currency was named and the rider holds none of the platform's own money, only another currency's, which has to be named to be collected. */
    case NameTheCurrency = 'name_the_currency';

    public function wasCollected(): bool
    {
        return $this === self::Collected;
    }
}
