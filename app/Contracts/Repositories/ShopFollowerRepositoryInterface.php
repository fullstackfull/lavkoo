<?php

namespace App\Contracts\Repositories;

interface ShopFollowerRepositoryInterface extends RepositoryInterface
{
    /** Every customer counts once, however often the follow was written down. */
    public function countOfShop(int $shopId): int;
}
