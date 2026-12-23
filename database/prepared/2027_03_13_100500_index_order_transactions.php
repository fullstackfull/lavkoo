<?php

use App\Services\Database\PreparedIndex;

/** The settlement of an order, and those of a period, are read without scanning the table. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'order_transactions';
    }

    protected function indexes(): array
    {
        return [
            'ot_order_idx' => ['order_id'],
            'ot_created_idx' => ['created_at'],
        ];
    }
};
