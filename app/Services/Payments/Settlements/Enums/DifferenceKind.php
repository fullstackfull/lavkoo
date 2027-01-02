<?php

namespace App\Services\Payments\Settlements\Enums;

/** In what two sides differ. Each is a row of its own, so that one does not hide another. */
enum DifferenceKind: string
{
    case Amount = 'amount';
    case Rate = 'rate';
    case Fee = 'fee';
    case InstalmentShare = 'instalment_share';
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

    // What a customer may have to get back. No statement shows any of these as wrong.
    case PaidTwice = 'paid_twice';
    case PaidAfterCancelling = 'paid_after_cancelling';
    case PaidAfterTheHold = 'paid_after_the_hold';
    case RefundRefused = 'refund_refused';
    case OwedToTheCustomer = 'owed_to_the_customer';

    public function inWords(): string
    {
        return translate('settlement_differs_in_' . $this->value);
    }
}
