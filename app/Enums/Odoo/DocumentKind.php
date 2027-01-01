<?php

namespace App\Enums\Odoo;

enum DocumentKind: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
    case Payment = 'payment';
    case Refund = 'refund';
    case WalletEntry = 'wallet_entry';
    case TillSession = 'till_session';
    case TillTicket = 'till_ticket';
    case SellerSettlement = 'seller_settlement';
    case CreatorStatement = 'creator_statement';
    case Payout = 'payout';
    case SellerEarning = 'seller_earning';
    case Entry = 'entry';
}
