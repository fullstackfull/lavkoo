<?php

namespace App\Contracts\Repositories;

use App\Models\AdminWallet;
use App\Services\Marketplace\PlatformWalletChain;

interface AdminWalletRepositoryInterface extends RepositoryInterface
{
    /**
     * @param array $params
     * @param array $data
     * @return bool
     */
    public function updateWhere(array $params, array $data): bool;

    /**
     * The platform's own wallet of one chain: of the rows `$params` names, the one holding the money of the company and the currency the
     * chain names (E-17.3).
     *
     * The ACCOUNT is the caller's, passed as the `$params` it has always passed to `getFirstWhere()`, and the chain only narrows it
     * further -- to nothing at all while chains are not kept apart, so the statement issued is the caller's own, byte for byte. The reason
     * the account is not decided here is written out in {@see PlatformWalletChain::narrow()}.
     */
    public function getTheWalletOfTheChain(PlatformWalletChain $chain, array $params): ?AdminWallet;

    /**
     * Takes an amount off one total of that one chain's row, so a reader and a writer of the platform's money cannot name different rows. The database works
     * the total out, so nothing another session has added meanwhile is written over.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException for a chain that has no row to take it from
     */
    public function takeFromTheWalletOfTheChain(PlatformWalletChain $chain, array $params, string $total, string|float $amount): void;
}
