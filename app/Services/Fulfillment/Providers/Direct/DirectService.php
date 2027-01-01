<?php

namespace App\Services\Fulfillment\Providers\Direct;

/** The two things a company sells under one name. Each has accounts, keys and numbers of its own, and an account is of one of them for good. */
enum DirectService: string
{
    /** Goods leave from a place of the shop and the company brings them to the customer. */
    case Shipping = 'shipping';
    /** Goods stand in the warehouse of the company, which packs them when an order is put to it. */
    case Fulfilment = 'fulfilment';

    public function labelKey(): string
    {
        return 'direct_service_' . $this->value;
    }
}
