<?php

use App\Services\Database\PreparedIndex;

/** An order is looked up in its status history without reading the whole history. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'order_status_histories';
    }

    protected function indexes(): array
    {
        return [
            'osh_order_created_idx' => ['order_id', 'created_at'],
        ];
    }
};
