<?php

namespace App\Services\Payments\Settlements\Data;

use App\Models\PaymentSettlementItem;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Settlements\Enums\Fact;
use Carbon\CarbonImmutable;

/**
 * One payment with its four facts, each known by itself: what the customer paid, what the provider announced to transfer, what the bank received, and what
 * Odoo holds. None of them is worked out from another.
 */
final readonly class StandingOfAPayment
{
    /**
     * @param Money|null $real what the statements come to for it, null while none speaks of it
     * @param Money $held kept back by the provider and still the shop's: no fee and no loss
     * @param Money|null $received null where only a part of a transfer came and nobody can say whose
     */
    public function __construct(
        public PaymentSettlementItem $item,
        public ?Money $expected,
        public ?Money $real,
        public Money $held,
        public Money $transferred,
        public ?Money $received,
        public Fact $isPaid,
        public Fact $isTransferred,
        public Fact $isReceived,
        public Fact $isInOdoo,
        public ?string $odooReference = null,
    ) {
    }

    /** What is there less what was expected, with held money counted as still owed. Null while one of the two is unknown. */
    public function difference(): ?Money
    {
        return $this->expected === null || $this->real === null ? null : $this->real->plus($this->held)->minus($this->expected);
    }

    /** What is still to reach the bank, held money apart. */
    public function open(): ?Money
    {
        $owed = $this->real ?? $this->expected;

        return $owed === null || $this->received === null ? null : $owed->minus($this->received);
    }

    /** Days since its money was due; null while it is not due or has come. */
    public function age(): ?int
    {
        $due = $this->item->expected_on;

        return $due === null || $this->isReceived === Fact::Yes || $due->isAfter(CarbonImmutable::today()) ? null : (int) $due->diffInDays(CarbonImmutable::today());
    }
}
