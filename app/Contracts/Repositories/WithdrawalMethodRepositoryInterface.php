<?php

namespace App\Contracts\Repositories;

interface WithdrawalMethodRepositoryInterface extends RepositoryInterface
{

    /**
     * @param array $params
     * @param array $data
     * @return bool
     */
    /** @param array<string, string|null> $filters which rows are meant at all, before the ones that are left out */
    public function updateWhereNotIn(array $params, array $data, array $filters = []): bool;
}
