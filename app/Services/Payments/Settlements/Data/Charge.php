<?php

namespace App\Services\Payments\Settlements\Data;

use App\Services\OperationalCosts\Support\Money;

/** What a provider is expected to take, by its tariff. A figure the tariff does not give is null and never nought. */
final readonly class Charge
{
    /** @param array<string, mixed> $workedOutBy */
    public function __construct(public ?Money $fee, public ?Money $tax, public array $workedOutBy = [])
    {
    }

    public function whole(): ?Money
    {
        return $this->fee === null || $this->tax === null ? null : $this->fee->plus($this->tax);
    }
}
