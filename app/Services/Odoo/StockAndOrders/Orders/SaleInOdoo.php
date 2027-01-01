<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\StockAndOrders\Support\RemoteValue;

/** A sale as Odoo holds it, and what of it we wrote. */
final readonly class SaleInOdoo
{
    public const FIELDS = ['state', 'origin', 'amount_total', 'currency_id'];

    public function __construct(public RemoteRecord $record)
    {
    }

    /** The mark of the lines we wrote last, kept where a person reads the number of the order. */
    public static function originOf(SaleOfTheShop $sale): string
    {
        return $sale->number . ' #' . $sale->sign();
    }

    /** Null for a sale that somebody else made and that was tied to ours: it is never written over. */
    public function sign(): ?string
    {
        return preg_match('/ #([0-9a-f]{10})$/', (string) RemoteValue::text($this->record->values['origin'] ?? null), $found) === 1 ? $found[1] : null;
    }

    public function isConfirmed(): bool
    {
        return in_array($this->record->values['state'], ['sale', 'done'], true);
    }

    public function isCancelled(): bool
    {
        return $this->record->values['state'] === 'cancel';
    }

    public function total(): string
    {
        return (string) $this->record->values['amount_total'];
    }

    public function currency(): ?string
    {
        return RemoteValue::name($this->record->values['currency_id'] ?? null);
    }
}
