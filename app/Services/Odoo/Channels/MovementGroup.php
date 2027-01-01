<?php

namespace App\Services\Odoo\Channels;

/** What a movement does to the shop's books. A transfer is never a sale, and what is held back is never a fee. */
enum MovementGroup: string
{
    case Sale = 'sale';
    case Discount = 'discount';
    case Refund = 'refund';
    case Fee = 'fee';
    case Tax = 'tax';
    case Correction = 'correction';
    case Held = 'held';
    case Transfer = 'transfer';

    public function inWords(): string
    {
        return match ($this) {
            self::Discount, self::Refund, self::Transfer => MovementKind::from($this->value)->inWords(),
            self::Held => translate('held_back'),
            default => translate('money_group_' . $this->value),
        };
    }
}
