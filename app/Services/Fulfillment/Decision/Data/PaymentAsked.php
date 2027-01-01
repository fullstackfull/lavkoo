<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Enums\Fulfillment\HowItIsPaid;

final readonly class PaymentAsked
{
    /** @param string $cash what this parcel collects at the door, and no more than is still owed for the whole order; '0' where nothing is */
    public function __construct(public HowItIsPaid $how, public string $cash = '0', public ?string $cashCurrency = null)
    {
    }

    public function collectsCash(): bool
    {
        return (float) $this->cash > 0;
    }
}
