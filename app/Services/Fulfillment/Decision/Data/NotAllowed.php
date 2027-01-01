<?php

namespace App\Services\Fulfillment\Decision\Data;

use RuntimeException;

/** Something the owner asked for cannot be, and why. The sentence is for the person who asked. */
final class NotAllowed extends RuntimeException
{
    /** @param non-empty-list<Reason> $reasons */
    public function __construct(public readonly array $reasons)
    {
        parent::__construct(implode(' ', array_map(static fn (Reason $reason): string => $reason->text(), $reasons)));
    }
}
