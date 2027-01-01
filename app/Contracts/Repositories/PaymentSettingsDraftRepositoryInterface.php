<?php

namespace App\Contracts\Repositories;

use App\Models\PaymentSettingsDraft;

interface PaymentSettingsDraftRepositoryInterface
{
    public function ofAdmin(int $adminId): ?PaymentSettingsDraft;

    /** @param array<string, mixed> $content */
    public function keep(int $adminId, int $basedOn, array $content): PaymentSettingsDraft;

    public function forget(int $adminId): void;
}
