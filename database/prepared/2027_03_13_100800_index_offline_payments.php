<?php

use App\Services\Database\PreparedIndex;

/** The offline payment of an order is read without scanning the table. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'offline_payments';
    }

    protected function indexes(): array
    {
        return [
            'op_order_idx' => ['order_id'],
        ];
    }
};
