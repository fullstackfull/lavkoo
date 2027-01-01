<?php

namespace App\Events;

/** A statement of a shipping company was taken, or taken back. Told once it is saved; whoever keeps books elsewhere reads the statement by its number. */
final readonly class CarrierStatementChanged
{
    public function __construct(public int $statementId, public bool $isTaken)
    {
    }
}
