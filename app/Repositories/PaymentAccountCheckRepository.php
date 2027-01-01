<?php

namespace App\Repositories;

use App\Contracts\Repositories\PaymentAccountCheckRepositoryInterface;
use App\Models\PaymentAccountCheck;
use App\Services\Payments\Engine\Data\ConnectionCheck;

class PaymentAccountCheckRepository implements PaymentAccountCheckRepositoryInterface
{
    public function __construct(private readonly PaymentAccountCheck $check)
    {
    }

    public function keep(int $accountId, ConnectionCheck $check, ?int $adminId): PaymentAccountCheck
    {
        $kept = $this->check->newQuery()->firstOrNew(['merchant_account' => $accountId]);
        $kept->fill(['asked' => $check->asked, 'passed' => $check->passed, 'words' => mb_substr($check->words, 0, 191), 'admin_id' => $adminId]);
        // Looked at again with the same answer is still looked at now.
        $kept->updated_at = now();
        $kept->save();

        return $kept;
    }

    public function lastOf(array $accountIds): array
    {
        return $this->check->newQuery()->whereIn('merchant_account', $accountIds)->get()->keyBy('merchant_account')->all();
    }
}
