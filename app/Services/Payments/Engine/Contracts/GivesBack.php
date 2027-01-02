<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Refund;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Refund\NotHandedOver;
use DomainException;

/** Money of an attempt given back, through the account that took it. */
interface GivesBack
{
    /** What may still be given back, in the currency of the attempt. A refund that waits, or that nobody knows the end of, is not free to be given again. */
    public function leftOf(Attempt $attempt): string;

    /** @return list<Refund> the oldest first */
    public function refundsOf(Attempt $attempt): array;

    /**
     * Stored before it is asked for and sent to the provider once, however often this is called with the same key. One whose answer was lost is UNKNOWN and
     * is never sent again.
     *
     * @throws DomainException where it cannot be given back this way, or is more than what is left
     * @throws AmountNotExact where the provider has no unit for it
     */
    public function askRefund(Attempt $attempt, string $amount, string $idempotencyKey, ?string $reason = null, ?int $by = null, ?NotHandedOver $said = null): Refund;

    /** What a notification says of one that was asked for here. Null where nobody here asked for it: a person has to look at the provider. */
    public function hearRefund(Attempt $attempt, RefundAnswer $answer, string $idempotencyKey): ?Refund;
}
