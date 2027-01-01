<?php

namespace App\Services\Fulfillment\Decision\Rules;

final readonly class VersionOfTheRules
{
    /** @param list<OwnersRule> $rules */
    public function __construct(public int $number, public array $rules)
    {
    }
}
