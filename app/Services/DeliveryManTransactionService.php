<?php

namespace App\Services;

use Ramsey\Uuid\Uuid;

class DeliveryManTransactionService
{

    /**
     * One row of a delivery man's ledger.
     *
     * `$userId` names who collected when the caller already knows: the seller app signs its seller in with a bearer token rather than the
     * `seller` guard, so asking the guard there recorded the collection against user 0.
     *
     * @return array<string, mixed>
     */
    public function getDeliveryManTransactionData(float $amount, string $addedBy, string|int $id, string $transactionType, int|string|null $userId = null): array
    {
        return [
            'delivery_man_id' => $id,
            'user_id' => $userId ?? ($addedBy == 'seller' ? auth('seller')->id() : 0),
            'user_type' => $addedBy,
            'credit' => $amount,
            'transaction_id' => Uuid::uuid4(),
            'transaction_type' => $transactionType,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
