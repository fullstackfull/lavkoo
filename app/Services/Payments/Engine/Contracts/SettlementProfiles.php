<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\PaymentContext;

/** Where the money of an assignment is booked, by the rules in force at a moment. Owned by the part "Settlements"; without a profile a payment still starts. */
interface SettlementProfiles
{
    /** The profile in force for this assignment now, frozen on the attempt. Null where none was set: the settlement then waits for one and says so. */
    public function inForce(int $assignmentId, PaymentContext $context): ?int;

    /** The fee and what is left, as text, or null for a figure the tariff does not give. An estimate and never a fact. @return array{fee: ?string, net: ?string, currency: ?string} */
    public function estimate(int $assignmentId, PaymentContext $context): array;
}
