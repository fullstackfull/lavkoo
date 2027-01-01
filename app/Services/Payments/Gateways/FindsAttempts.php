<?php

namespace App\Services\Payments\Gateways;

use App\Services\Payments\Engine\Data\Attempt;

/**
 * Finds the attempt a provider writes about. Asked of the engine as `PaymentAttempts::ofId()` and `ofReference()`; until something answers this, the door
 * of notifications is closed, as it is on a shop without accounts of companies.
 */
interface FindsAttempts
{
    /** By our own reference, which is the id of the attempt. */
    public function ofId(string $id): ?Attempt;

    /** By the provider's reference, among the attempts of this one account: two merchants of one provider may be given the same reference. */
    public function ofReference(int $accountId, string $reference): ?Attempt;
}
