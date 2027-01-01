<?php

namespace App\Contracts\Repositories;

interface PaymentAccountSwitchesRepositoryInterface
{
    /** @return array<int, bool>|null by account, null where nothing was kept beside this version */
    public function ofVersion(int $version): ?array;

    /** @param array<int, bool> $accounts by account */
    public function keep(int $version, array $accounts): void;
}
