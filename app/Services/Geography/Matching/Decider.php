<?php

namespace App\Services\Geography\Matching;

/** The employee who decides. */
final readonly class Decider
{
    public function __construct(public ?int $id = null, public ?string $name = null)
    {
    }

    /** @return array<string, string> */
    public function forTheTrail(): array
    {
        return array_filter(['approved_by_name' => $this->name]);
    }
}
