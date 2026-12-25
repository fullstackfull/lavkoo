<?php

namespace App\Services\Payments\Bnpl;

use DateTimeImmutable;

/**
 * Who is asking to pay later (D2-09).
 *
 * **Every field is personal data.** A pay-later provider decides about a person and cannot decide without them, so they are handed to the
 * adapter and to nobody else: they are read when a payment starts, never written to a log line, never stored on the attempt, and an adapter
 * must keep to the same rule in its own errors ({@see BnplAnswer}).
 */
final readonly class BnplCustomer
{
    /**
     * @param string $phone in its one international spelling where a market can read it, and as the customer typed it where none can
     * @param string|null $email null where the customer gave the shop none
     * @param DateTimeImmutable|null $registeredSince when the account was opened, null for a guest, who has none
     */
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email,
        public ?DateTimeImmutable $registeredSince = null,
    ) {
    }
}
