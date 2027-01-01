<?php

namespace App\Enums\DirectSupply;

/** How far a request to a supplier came. What Odoo says about its own document never moves it by itself. */
enum DirectOrderState: string
{
    case Draft = 'draft';
    /** Odoo sends the request, and has not said yet that it did. */
    case WaitsForOdoo = 'waits_for_odoo';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case CalledOff = 'called_off';

    /** Nobody asked the supplier yet, so nothing is owed to them. */
    public function isBeforeTheRequest(): bool
    {
        return $this === self::Draft || $this === self::WaitsForOdoo;
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => translate('direct_order_state_draft'),
            self::WaitsForOdoo => translate('direct_order_state_waits_for_odoo'),
            self::Sent => translate('direct_order_state_sent'),
            self::Accepted => translate('direct_order_state_accepted'),
            self::Shipped => translate('direct_order_state_shipped'),
            self::Delivered => translate('direct_order_state_delivered'),
            self::CalledOff => translate('direct_order_state_called_off'),
        };
    }

    /** The tone of `x-k.badge`. */
    public function tone(): string
    {
        return match ($this) {
            self::Draft, self::WaitsForOdoo => 'warning',
            self::Sent, self::Accepted, self::Shipped => 'info',
            self::Delivered => 'success',
            self::CalledOff => 'neutral',
        };
    }
}
