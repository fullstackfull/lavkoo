<?php

namespace App\Services\Payments\Bnpl;

/**
 * Where a customer who wants to pay later goes next: to an address, or nowhere because the payment may not be started (D2-09).
 *
 * The address is the provider's own page, or this platform's return page where an earlier attempt at the same payment has been decided or
 * cannot be asked about just now. The refusal is a code for the log and the attempt; the customer is told what every declined payment tells them.
 */
final readonly class BnplStartResult
{
    private function __construct(public ?string $address, public ?string $refusal)
    {
    }

    public static function sendTo(string $address): self
    {
        return new self(address: $address, refusal: null);
    }

    public static function refused(string $refusal): self
    {
        return new self(address: null, refusal: $refusal);
    }
}
