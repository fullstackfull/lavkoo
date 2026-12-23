<?php

use App\Services\Database\PreparedIndex;

/** The movements of a period are read without scanning the history. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'stock_movements';
    }

    protected function indexes(): array
    {
        return [
            'sm_time_idx' => ['created_at'],
        ];
    }
};
