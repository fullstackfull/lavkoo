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
            'Edit of order' => translate('the_order_was_changed'),
            'Discount of the platform on order' => translate('part_of_the_platform_in_the_discount_of_order'),
            'Discount of the platform on refund of line' => translate('part_of_the_platform_taken_back_on_refund_of_order_line'),
            'Reserved for payout request' => translate('held_for_a_payout_request'),
            default => $parts[1],
        };

        return $said . ($parts[2] ?? '');
    }

    /** The thing an entry was written for, named as a person names it, with its number. An entry that names nothing says nothing. */
    public static function ofItsReference(?string $type, string|int|null $id): ?string
    {
        if ($type === null || $type === '') {
            return null;
        }

        $said = match ($type) {
            'order_details' => translate('line_of_an_order'),
            'refund_order_details' => translate('refunded_line_of_an_order'),
            'legacy_withdraw' => translate('withdrawal'),
            'payout_reserve', 'payout_release' => translate('payout_request'),
            default => translate($type),
        };

        // A payout that is only asked for is entered under a mark of its own making, which names nothing a person could look up.
        return $said . (preg_match('/^\d+$/', (string) $id) === 1 ? ' #' . $id : '');
    }
}
