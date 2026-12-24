<?php

use App\Services\Database\PreparedIndex;

/**
 * The newest products of ONE storefront are found without stepping over another country's.
 *
 * NOT for a shop whose products are all Saudi: with this index and the storefront flag on, a seller's product list was measured up to fifteen
 * times slower on MySQL 8.0.46. Read the plans on a copy of the real data first (docs/gcc/STOREFRONT_FLAG_RUNBOOK.md, "The column has no index").
 */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'products';
    }

    protected function indexes(): array
    {
        return [
            'products_storefront_id_idx' => ['storefront_country', 'id'],
        ];
    }
};
