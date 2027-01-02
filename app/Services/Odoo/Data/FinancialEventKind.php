<?php

namespace App\Services\Odoo\Data;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;

/** One kind of event that moves an amount, a balance, a debt or a tax, and what is decided about it. */
final readonly class FinancialEventKind
{
    /**
     * @param string $source the table or ledger that is the one source of its amount here
     * @param string $why why it is decided so, and what keeps it from being counted twice
     */
    public function __construct(
        public string $code,
        public OdooDomain $domain,
        public string $source,
        public FinancialDecision $decision,
        public ?string $odooModel,
        public string $why,
    ) {
    }
}
