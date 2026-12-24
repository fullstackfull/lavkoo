<?php

namespace App\Contracts\Repositories;

use Illuminate\Database\Eloquent\Model;

interface VendorWalletRepositoryInterface extends RepositoryInterface
{
    /**
     * @param array $params
     * @param array $data
     * @return bool
     */
    public function updateWhere(array $params, array $data): bool;

    /**
     * Reads the first matching wallet and holds a row lock on it until the surrounding transaction ends.
     *
     * @param array $params
     * @return Model|null
     */
    public function getFirstWhereForUpdate(array $params): ?Model;

    /**
     * Takes an amount off what a shop has earned. The database works the total out, so nothing another session has added meanwhile is written over.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException for a shop without a wallet, which would otherwise keep what it owes with nothing said
     */
    public function takeFromTheEarningsOf(int|string $sellerId, string|float $amount): void;
}
