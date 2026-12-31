<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\FinancialEventKind;

/** Names the financial events of one part of the shop, each with its decision. Tag: `odoo.financial_events`. */
interface DeclaresFinancialEvents
{
    /** @return list<FinancialEventKind> */
    public function kinds(): array;
}
