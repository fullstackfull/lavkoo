<?php

namespace App\Services\Odoo\Documents\Register;

/** What a reader of the register asks of one kind of event beside its decision: whose it is, in which company and currency, on which days, and what takes it back. */
final readonly class EventFacts
{
    public function __construct(
        public string $part,
        public string $company,
        public string $currency,
        public string $dates,
        public string $takenBackBy,
    ) {
    }
}
