<?php

namespace App\Services\Orders\Reconciliation;

/** Rows this report counts and does not judge: some another report judges, some nobody can from the rows that exist. */
enum NotJudged: string
{
    case CashOnDelivery = 'paid in cash at the door: no payment row is written for it';
    case OfflineTransfer = 'paid by a transfer an operator accepted: no payment row is written for it';
    case Wallet = 'paid from the wallet: wallet:reconcile matches the debit';
    case Till = 'sold at a till: the counter keeps no payment row and no transaction row for cash or card';
    case Marketplace = 'sold and paid on a marketplace: its settlement is reconciled with the channel statements';
    case WalletTopUp = 'a payment that filled a wallet: wallet:reconcile judges the balance it fed';
    case NoLines = 'an order that costs nothing and has no line: there is nothing to add up';
    case ChargedInAnotherCurrency = 'an order that names no currency, charged in one that is not the base: the rate it was charged at was not kept';
    case UnknownPurpose = 'a captured payment that says neither what it paid for nor which order';
    case UnnamedWalletRefund = 'a refund to the wallet from before a credit named its refund';

    /** Whether nobody judges it, so that a person has to look. */
    public function needsAPerson(): bool
    {
        return in_array($this, [self::NoLines, self::ChargedInAnotherCurrency, self::UnknownPurpose, self::UnnamedWalletRefund], true);
    }
}
