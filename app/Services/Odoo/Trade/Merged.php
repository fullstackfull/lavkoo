<?php

namespace App\Services\Odoo\Trade;

/** What one side should take of the other, what both hold now, and what a person must decide. */
final readonly class Merged
{
    /**
     * @param array<string, string|null> $take
     * @param array<string, string|null> $agreed the values both hold once `take` is taken
     * @param array<string, array{here: string|null, there: string|null, agreed: string|null}> $conflicts
     */
    public function __construct(public array $take, public array $agreed, public array $conflicts)
    {
    }

    /** @return list<string> the fields that only one side holds yet */
    public function changes(): array
    {
        return array_keys($this->take);
    }
}
