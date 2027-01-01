<?php

namespace App\Services\Geography\Editing;

/** What hangs on a place, counted before it is merged, moved, divided or put away. `mark` says what was seen: a decision over other figures is asked again. */
final readonly class PlaceEffect
{
    /** @param array<string, int> $uses who keeps the number of the place => how many, its own places below included */
    public function __construct(public int $under, public int $names, public int $postcodes, public array $uses)
    {
    }

    public function isFelt(): bool
    {
        return $this->under > 0 || $this->uses !== [];
    }

    public function mark(): string
    {
        return substr(hash('sha256', json_encode([$this->under, $this->uses])), 0, 16);
    }
}
