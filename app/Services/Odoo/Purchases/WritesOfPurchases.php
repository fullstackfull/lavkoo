<?php

namespace App\Services\Odoo\Purchases;

use App\Services\Odoo\Contracts\DeclaresOdooWrites;

/** Every write this part may make in Odoo, for the engine to refuse all others. */
class WritesOfPurchases implements DeclaresOdooWrites
{
    public function operations(): array
    {
        return PurchaseWrite::operations();
    }
}
