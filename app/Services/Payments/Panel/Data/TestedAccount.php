<?php

namespace App\Services\Payments\Panel\Data;

use App\Models\PaymentAccountCheck;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingExclusion;
use App\Services\Payments\Engine\Data\RoutingOffer;

/** Three things that are easily taken for one: the connection works, the merchant is approved, and this very basket can be paid. */
final readonly class TestedAccount
{
    /**
     * @param RoutingOffer|null $taken the account that would take the payment, which may be another one
     * @param list<RoutingExclusion> $against what stands in the way of this account
     */
    public function __construct(
        public PaymentContext $context,
        public ?PaymentAccountCheck $check,
        public bool $isConfirmed,
        public ?RoutingOffer $taken,
        public bool $isThisOne,
        public array $against,
    ) {
    }

    /** The provider answered. Looking at the shape of the keys is no connection. */
    public function isConnected(): bool
    {
        return $this->check !== null && $this->check->asked && $this->check->passed;
    }
}
