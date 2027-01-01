<?php

namespace App\Services\Payments\Settlements\Data;

use App\Services\OperationalCosts\Support\Money;

/** What the gateways took for one order. It is real once every payment of the order has its fee on a statement, and an estimate until then. */
final readonly class FeeOfAnOrder
{
    /**
     * @param Money|null $amount null where neither a tariff nor a statement says it
     * @param array<string, mixed> $inputs
     */
    public function __construct(public ?Money $amount, public string $currency, public bool $isReal, public array $inputs)
    {
    }

    /** The same figures are the same entry of the ledger, however often they are told. */
    public function identity(): string
    {
        return 'settlement:' . hash('sha256', json_encode([$this->amount?->toStorage(), $this->currency, $this->isReal, $this->inputs]));
    }
}
