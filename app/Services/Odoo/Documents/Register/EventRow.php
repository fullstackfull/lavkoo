<?php

namespace App\Services\Odoo\Documents\Register;

use App\Enums\Odoo\FinancialDecision;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\FinancialEventKind;

/** One line of the register as it is written down in code. */
final readonly class EventRow
{
    public FinancialEventKind $kind;

    public EventFacts $facts;

    public function __construct(
        string $code,
        OdooDomain $domain,
        string $source,
        FinancialDecision $decision,
        ?string $odooModel,
        string $why,
        string $company,
        string $currency,
        string $dates,
        string $takenBackBy,
        string $part = 'documents',
    ) {
        $this->kind = new FinancialEventKind(code: $code, domain: $domain, source: $source, decision: $decision, odooModel: $odooModel, why: $why);
        $this->facts = new EventFacts(part: $part, company: $company, currency: $currency, dates: $dates, takenBackBy: $takenBackBy);
    }
}
