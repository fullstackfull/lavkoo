<?php

namespace App\Repositories;

use App\Contracts\Repositories\PaymentAccountSwitchesRepositoryInterface;
use App\Models\PaymentAccountSwitches;

class PaymentAccountSwitchesRepository implements PaymentAccountSwitchesRepositoryInterface
{
    public function __construct(private readonly PaymentAccountSwitches $switches)
    {
    }

    public function ofVersion(int $version): ?array
    {
        $kept = $this->switches->newQuery()->where('version', $version)->first()?->accounts;

        return $kept === null ? null : array_map(boolval(...), $kept);
    }

    public function keep(int $version, array $accounts): void
    {
        // A list would lose the numbers of the accounts where they happen to start at nought.
        $this->switches->newQuery()->updateOrCreate(['version' => $version], ['accounts' => (object) $accounts]);
    }
}
