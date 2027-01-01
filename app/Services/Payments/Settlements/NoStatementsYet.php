<?php

namespace App\Services\Payments\Settlements;

use App\Services\Payments\Settlements\Contracts\ProviderStatements;

/** Until the general import is here nothing has been stated, so every payment waits for its evidence and none is called settled. */
final class NoStatementsYet implements ProviderStatements
{
    public function of(int $source): array
    {
        return [];
    }

    public function lines(string $statement): array
    {
        return [];
    }

    public function transfers(string $statement): array
    {
        return [];
    }
}
