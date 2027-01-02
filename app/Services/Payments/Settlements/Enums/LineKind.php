<?php

namespace App\Services\Payments\Settlements\Enums;

/** What a line of a statement of a gateway is. Held money is no fee, and a transfer only moves what was owed already. */
enum LineKind: string
{
    case Receipt = 'receipt';
    case Refund = 'refund';
    case Fee = 'fee';
    /** What the shop carries of a customer's instalments. */
    case InstalmentShare = 'instalment_share';
    case FeeTax = 'fee_tax';
    case RefundFee = 'refund_fee';
    case DisputeFee = 'dispute_fee';
    case TransferFee = 'transfer_fee';
    case ConversionFee = 'conversion_fee';
    case Dispute = 'dispute';
    case DisputeWon = 'dispute_won';
    case Held = 'held';
    case Released = 'released';
    case Adjustment = 'adjustment';
    case BroughtForward = 'brought_forward';
    case Transfer = 'transfer';
    case Unnamed = 'unnamed';

    public function inWords(): string
    {
        return translate('gateway_line_' . $this->value);
    }

    public function isFee(): bool
    {
        return in_array($this, [self::Fee, self::InstalmentShare, self::RefundFee, self::DisputeFee, self::TransferFee, self::ConversionFee], true);
    }

    /** The payment itself, before anything was taken off. */
    public function isPrincipal(): bool
    {
        return in_array($this, [self::Receipt, self::Refund, self::Dispute, self::DisputeWon], true);
    }

    public function isHeldMoney(): bool
    {
        return in_array($this, [self::Held, self::Released], true);
    }

    /** It changes what the provider owes. */
    public function isOwed(): bool
    {
        return $this !== self::Transfer;
    }
}
