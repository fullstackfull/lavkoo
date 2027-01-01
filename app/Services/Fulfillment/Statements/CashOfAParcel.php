<?php

namespace App\Services\Fulfillment\Statements;

use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonInterface;

/**
 * Four facts of the cash of one parcel, none of which follows from another: it was delivered, the company says it took the cash, the bank of the shop received it,
 * and all of it is equal to what was to be collected.
 */
final readonly class CashOfAParcel
{
    public function __construct(
        public string $currency,
        public Money $due,
        public ?CarbonInterface $deliveredAt,
        public ?Money $taken,
        public Money $announced,
        public Money $received,
        public bool $transfersAreSettled,
        public ?int $lineOfTheDifference,
        public ?string $proofOfTheDifference,
    ) {
    }

    /** What the company says it took, beside what the parcel was to collect. Null while it has said nothing. */
    public function difference(): ?Money
    {
        return $this->taken?->minus($this->due);
    }

    public function isMatched(): bool
    {
        return $this->deliveredAt !== null && $this->taken !== null && $this->taken->equals($this->due) && $this->received->equals($this->due) && $this->transfersAreSettled;
    }

    /** A difference nobody has explained yet. */
    public function isOpen(): bool
    {
        return $this->proofOfTheDifference === null && !($this->difference()?->isZero() ?? true);
    }

    /** What the company still owes the shop for this parcel, as far as its own word and the bank go. */
    public function waiting(): Money
    {
        return ($this->taken ?? ($this->deliveredAt !== null ? $this->due : Money::zero()))->minus($this->received)->max(Money::zero());
    }
}
