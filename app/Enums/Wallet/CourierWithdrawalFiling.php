<?php

namespace App\Enums\Wallet;

/**
 * What came of a delivery man's attempt to file a withdrawal request. Anything but `Filed` means NOTHING was written: no request row and
 * no reservation on the wallet.
 *
 * The courier app has two refusals of its own wording for this, so the outcome is told apart rather than returned as a bare false: the
 * balance one names the balance, and the other is the app's generic invalid-request answer. Deciding which to send used to mean reading
 * the wallet a second time in the controller, outside the lock that actually decides.
 */
enum CourierWithdrawalFiling: string
{
    /** The request row was written and its amount reserved on the wallet, in one transaction. */
    case Filed = 'filed';

    /** The wallet, read under its own lock, does not cover the amount -- or there is no wallet to reserve against at all. */
    case BalanceDoesNotCover = 'balance_does_not_cover';

    /**
     * Nothing to file: an amount that is not a positive number, or one this store cannot convert into the wallet's currency, which
     * `WithdrawRequestService::getWithdrawAmountInWalletCurrency()` refuses rather than convert at an invented 1:1 rate.
     */
    case NotAnAmount = 'not_an_amount';

    /** No currency was named and there is nothing to withdraw in the platform's own money, only in another currency, which has to be named. */
    case NameTheCurrency = 'name_the_currency';

    public function wasFiled(): bool
    {
        return $this === self::Filed;
    }
}
