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
     * The platform's own wallet of one chain: the row holding the money of the company and the currency the chain names (E-17.3). While
     * chains are not kept apart, that is the one row this table has always had.
     */
    public function getTheWalletOfTheChain(PlatformWalletChain $chain): ?AdminWallet;

    /** Writes these figures onto the row of that one chain, so a reader and a writer of the platform's money cannot name different rows. */
    public function updateTheWalletOfTheChain(PlatformWalletChain $chain, array $data): bool;
}
