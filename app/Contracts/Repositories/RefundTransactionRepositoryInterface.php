<?php

namespace App\Contracts\Repositories;

use Illuminate\Support\Collection as SupportCollection;

interface RefundTransactionRepositoryInterface extends RepositoryInterface
{

    /**
     * @param array $params
     * @param array $data
     * @return bool
     */
    public function updateWhere(array $params, array $data): bool;

    /**
     * What the same search and payment method answer, added up by day, currency and payment method.
     *
     * @return SupportCollection<int, object{currency_code: ?string, currency_rate: mixed, payment_method: ?string, day: string, amount: mixed, refunds: int}>
     */
    public function getSumsByDay(?string $searchValue = null, array $filters = []): SupportCollection;
}
