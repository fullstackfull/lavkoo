<?php

use App\Services\Database\PreparedIndex;

/** The refunds of an order, and those of a period, are read without scanning the table. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'refund_transactions';
    }

    protected function indexes(): array
    {
        return [
            'rt_created_idx' => ['created_at'],
            'rt_order_idx' => ['order_id'],
        ];
    }
};
