<?php

namespace App\Services\Fulfillment\Decision\Contracts;

/**
 * For a connector whose company keeps or supplies goods in more than one account: in which of them each product lies, out of what is kept here. Without it, the
 * account is the one that stood before for the market of the product.
 */
interface TellsWhereItsGoodsLie
{
    /**
     * @param list<int> $productIds
     * @return array<int, int> the number of the account by product; a product it does not name is left to what stood before
     */
    public function accountsOfProducts(array $productIds): array;
}
