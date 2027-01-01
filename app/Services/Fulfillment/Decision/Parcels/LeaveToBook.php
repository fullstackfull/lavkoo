<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Models\WhoShipsDecision;

/** What the rules say about one shipment a moment before it is booked. */
final readonly class LeaveToBook
{
    /** @param array{0: string, 1: string|null}|null $hold why it waits, as the dispatcher writes it down; null where it may go */
    public function __construct(public WhoShipsDecision $decision, public ?array $hold, public bool $isGiven)
    {
    }
}
