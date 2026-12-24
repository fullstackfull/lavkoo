<?php

namespace App\Services\Marketplace;

/** Who decided a change of a seller's markets, and why: what makes it a change and not a report. */
final readonly class SellerMarketDecision
{
    public function __construct(public int $adminId, public string $reason)
    {
    }
}
