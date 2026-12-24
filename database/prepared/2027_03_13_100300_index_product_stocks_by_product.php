<?php

use App\Services\Database\PreparedIndex;

/** The stock of one product is read without scanning the table. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'product_stocks';
    }

    protected function indexes(): array
    {
        return [
            'ps_product_idx' => ['product_id'],
        ];
    }
};
