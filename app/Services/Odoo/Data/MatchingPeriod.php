<?php

namespace App\Services\Odoo\Data;

/** From the first to the last day, both within it, as the company of the scope counts its days. */
final readonly class MatchingPeriod
{
    public function __construct(public string $from, public string $until, public string $timezone)
    {
    }
}
