<?php

namespace App\Enums\Odoo;

enum TaxDirection: string
{
    case Sale = 'sale';
    case Purchase = 'purchase';
    case Import = 'import';

    /** Tax of a sale is owed to the authority; of a purchase or an import it was paid, and a part of it may be taken back. */
    public function isInput(): bool
    {
        return $this !== self::Sale;
    }
}
