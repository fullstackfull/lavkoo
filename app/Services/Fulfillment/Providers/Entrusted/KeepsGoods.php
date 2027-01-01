<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Services\Fulfillment\Support\ProviderConfig;

/** A company in whose warehouse goods of the shop stand. Making a product there says what it is called; no unit of it has been received by that. */
interface KeepsGoods
{
    /**
     * @return array{rows: list<array{sku: string, title: string|null}>, is_last: bool}
     * @throws EntrustedRefusal where it does not answer
     */
    public function listed(ProviderConfig $account, int $page): array;

    /** @param array{sku: string, title: string, description: string, image: string, price: float, cost: float|null, weight_grams: int|null} $good */
    public function make(ProviderConfig $account, array $good): CompanyAnswer;

    /** How many SKUs one question about stock may name. */
    public function skusAtOnce(): int;

    /**
     * @param list<string> $skus
     * @return list<array<string, mixed>> columns of `entrusted_stock`; a kind it does not tell of is null
     * @throws EntrustedRefusal where it does not answer
     */
    public function stockOf(ProviderConfig $account, array $skus): array;
}
