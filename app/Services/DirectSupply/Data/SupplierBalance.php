<?php

namespace App\Services\DirectSupply\Data;

use App\Services\OperationalCosts\Support\Money;

/** What stands between us and a supplier. The three figures are told apart and never netted: a claim is not money until the supplier credits it. */
final readonly class SupplierBalance
{
    public function __construct(
        public int $supplierId,
        public ?int $companyId,
        public string $currency,
        /** Approved bills less credit notes less what was paid of them. */
        public Money $owed,
        /** Money of ours at the supplier that no bill has used. */
        public Money $held,
        /** What we ask back and no credit note covers yet. */
        public Money $claimed,
        public int $claimsWithoutAFigure,
    ) {
    }
}
