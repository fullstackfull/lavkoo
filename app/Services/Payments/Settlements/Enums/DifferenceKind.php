<?php

namespace App\Services\Payments\Settlements\Enums;

/** In what two sides differ. Each is a row of its own, so that one does not hide another. */
enum DifferenceKind: string
{
    case Amount = 'amount';
    case Rate = 'rate';
    case Fee = 'fee';
    case FeeTax = 'fee_tax';
    case Adjustment = 'adjustment';
    case Currency = 'currency';
    case Late = 'late';
    case ToldTwice = 'told_twice';
    case NoSuchPayment = 'no_such_payment';
    case OfNoPayment = 'of_no_payment';
    case StillOwed = 'still_owed';
    case TransferShort = 'transfer_short';
    case TransferTooMuch = 'transfer_too_much';
    case TransferLate = 'transfer_late';

    public function inWords(): string
    {
        return translate('settlement_differs_in_' . $this->value);
    }
}
