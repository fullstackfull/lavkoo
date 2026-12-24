<?php

use App\Services\Database\PreparedIndex;

/** The paid orders of a period are read directly and not through a sample. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'orders';
    }

    protected function indexes(): array
    {
        return [
            'idx_orders_payment_status_created_at' => ['payment_status', 'created_at'],
        ];
    }
};
