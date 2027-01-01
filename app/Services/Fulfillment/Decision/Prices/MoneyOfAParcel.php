<?php

namespace App\Services\Fulfillment\Decision\Prices;

use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\OperationalCosts\Support\Money;

/** Three amounts that are never taken for one another: what the customer pays for the delivery, what the contract says it costs, and what the company billed. */
final readonly class MoneyOfAParcel
{
    /**
     * @param string|null $customerPays in the currency of the parcel; null where it is not known for this parcel, as for one of several of an order
     * @param array<string, string> $real what was billed, by currency; empty until something was
     * @param bool $isRealWhole false while a part of the cost is still an estimate, missing or disputed
     */
    public function __construct(
        public ?string $customerPays,
        public ?string $currency,
        public ?KeptPrice $tariff,
        public ?Reason $whyNoTariff,
        public array $real,
        public bool $isRealWhole,
    ) {
    }

    /** How much more was billed than the contract says, less where it is negative; null while either is not whole or they are in different currencies. */
    public function billedOverTheContract(): ?string
    {
        $contract = $this->tariff?->amount;

        return !$this->isRealWhole || $contract === null || array_keys($this->real) !== [$this->tariff->currency]
            ? null
            : (string) Money::of($this->real[$this->tariff->currency])->minus($contract);
    }
}
