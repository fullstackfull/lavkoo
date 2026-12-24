<?php

use App\Services\Database\PreparedIndex;

/** A payment is found by its id, by the gateway's reference and by its time. */
return new class extends PreparedIndex
{
    protected function table(): string
    {
        return 'payment_requests';
    }

    protected function indexes(): array
    {
        return [
            'pr_id_idx' => ['id'],
            'pr_created_idx' => ['created_at'],
            'pr_transaction_idx' => ['transaction_id'],
            'pr_paid_created_idx' => ['is_paid', 'created_at'],
        ];
    }
};
