<?php

namespace App\Services\Payments\Settlements\Enums;

/** The accounts a payment passes through. They are named here and chosen by the accountant; none has a default. */
enum Book: string
{
    case Receipts = 'receipts';
    case Clearing = 'clearing';
    case Wallet = 'wallet';
    case Bank = 'bank';
    case BankJournal = 'bank_journal';
    case Fee = 'fee';
    case FeeTax = 'fee_tax';
    case Held = 'held';
    case Refund = 'refund';
    case Dispute = 'dispute';
    case Exchange = 'exchange';

    public function inWords(): string
    {
        return translate('settlement_book_' . $this->value);
    }
}
