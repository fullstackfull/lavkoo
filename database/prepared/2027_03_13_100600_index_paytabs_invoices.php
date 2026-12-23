<?php

use App\Services\Database\PreparedIndex;

/** The invoices of an order, and those of a period, are read without scanning the table. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'paytabs_invoices';
    }

    protected function indexes(): array
    {
        return [
            'pti_created_idx' => ['created_at'],
            'pti_order_idx' => ['order_id'],
        ];
    }
};
