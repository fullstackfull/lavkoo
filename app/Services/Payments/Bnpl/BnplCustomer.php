<?php

namespace App\Services\Payments\Bnpl;

/**
 * Who is asking to pay later (D2-09).
 *
 * **Every field is personal data.** A pay-later provider decides about a person and cannot decide without them, so they are handed to the
 * adapter and to nobody else: they are read when a payment starts, never written to a log line, never stored on the attempt, and an adapter
 * must keep to the same rule in its own errors ({@see BnplAnswer}).
 */
final readonly class BnplCustomer
{
    /** @param string|null $email null where the customer gave the shop none */
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email,
    ) {
    }
}
