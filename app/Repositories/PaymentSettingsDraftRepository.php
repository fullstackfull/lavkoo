<?php

namespace App\Repositories;

use App\Contracts\Repositories\PaymentSettingsDraftRepositoryInterface;
use App\Models\PaymentSettingsDraft;

class PaymentSettingsDraftRepository implements PaymentSettingsDraftRepositoryInterface
{
    public function __construct(private readonly PaymentSettingsDraft $draft)
    {
    }

    public function ofAdmin(int $adminId): ?PaymentSettingsDraft
    {
        return $this->draft->newQuery()->where('admin_id', $adminId)->first();
    }

    public function keep(int $adminId, int $basedOn, array $content): PaymentSettingsDraft
    {
        return $this->draft->newQuery()->updateOrCreate(['admin_id' => $adminId], ['based_on' => $basedOn, 'content' => $content]);
    }

    public function forget(int $adminId): void
    {
        $this->draft->newQuery()->where('admin_id', $adminId)->delete();
    }
}
