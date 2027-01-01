<?php

namespace App\Contracts\Repositories;

use App\Models\PaymentAccountCheck;
use App\Services\Payments\Engine\Data\ConnectionCheck;

interface PaymentAccountCheckRepositoryInterface
{
    public function keep(int $accountId, ConnectionCheck $check, ?int $adminId): PaymentAccountCheck;

    /**
     * @param list<int> $accountIds
     * @return array<int, PaymentAccountCheck> the last check of each, by account
     */
    public function lastOf(array $accountIds): array;
}
