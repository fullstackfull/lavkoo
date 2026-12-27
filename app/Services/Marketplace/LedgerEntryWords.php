<?php

namespace App\Services\Marketplace;

/** What a ledger entry says about itself, in the reader's language. The entry keeps the words it was written with. */
final class LedgerEntryWords
{
    public static function of(string $description): string
    {
        if (preg_match('/^(.*?)(\s#\d+)?$/', $description, $parts) !== 1) {
            return $description;
        }

        $said = match ($parts[1]) {
            'Order' => translate('order'),
            'legacy_seller_percentage' => translate('legacy_seller_percentage'),
            'Refund on order line' => translate('refund_on_order_line'),
            'Commission reversed on refund of line' => translate('commission_returned_on_refund_of_order_line'),
            'Withdrawal' => translate('withdrawal'),
            default => $parts[1],
        };

        return $said . ($parts[2] ?? '');
    }
}
