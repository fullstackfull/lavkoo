<?php

namespace App\Services\Payments\Settlements\Data;

use App\Services\OperationalCosts\Support\Money;

/** What a provider is expected to take, by its tariff. `share` is the part of the fee that is for the customer's instalments. A figure the tariff does not give is null and never nought. */
final readonly class Charge
{
    /** @param array<string, mixed> $workedOutBy */
    public function __construct(public ?Money $fee, public ?Money $tax, public array $workedOutBy = [], public ?Money $share = null)
    {
    }

    public function plus(self $other): self
    {
        $sum = static fn (?Money $one, ?Money $two): ?Money => $one === null || $two === null ? null : $one->plus($two);

        return new self(fee: $sum($this->fee, $other->fee), tax: $sum($this->tax, $other->tax), workedOutBy: $this->workedOutBy + ['with' => $other->workedOutBy], share: $other->fee);
    }

    public function whole(): ?Money
    {
        return $this->fee === null || $this->tax === null ? null : $this->fee->plus($this->tax);
    }
}
