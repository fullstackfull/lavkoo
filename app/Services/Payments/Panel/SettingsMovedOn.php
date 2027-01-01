<?php

namespace App\Services\Payments\Panel;

use RuntimeException;

/** Somebody else published while this draft was being written. Nothing was put in force. */
final class SettingsMovedOn extends RuntimeException
{
    public function __construct(public readonly int $basedOn, public readonly int $inForce)
    {
        parent::__construct(sprintf('The draft was begun on version %d and version %d is in force.', $basedOn, $inForce));
    }
}
