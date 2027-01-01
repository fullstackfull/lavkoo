<?php

namespace App\Services\Geography\Data;

/** One page of places. `next` is handed back unread to get the page after it; null is the end. */
final readonly class PlacePage
{
    /** @param list<Place> $places */
    public function __construct(public array $places, public ?string $next = null, public ?string $release = null)
    {
    }
}
