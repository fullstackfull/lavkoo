<?php

namespace App\Services\DirectSupply\Support;

use DomainException;

/** Something that is not done, with a code instead of a sentence: the page says it in the language of its reader. */
final class SupplyRefusal extends DomainException
{
    public function __construct(public readonly string $why)
    {
        parent::__construct('Refused: ' . $why);
    }

    public function said(): string
    {
        return SupplyWords::of('supply_refused_' . $this->why);
    }
}
