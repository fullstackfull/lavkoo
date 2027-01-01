<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
/** The two things a company sells under one name. Each has accounts, keys and numbers of its own, and an account is of one of them for good. */
enum EntrustedService: string
{
    /** Goods leave from a place of the shop and the company brings them to the customer. */
    case Shipping = 'shipping';
    /** Goods stand in the warehouse of the company, which packs them when an order is put to it. */
    case Fulfilment = 'fulfilment';

    /** What has to be open for a parcel of it to be booked. */
    public function books(): CarrierOperation
    {
        return match ($this) {
            self::Shipping => CarrierOperation::BookParcel,
            self::Fulfilment => CarrierOperation::OrderPreparing,
        };
    }

    public function labelKey(): string
    {
        return 'entrusted_service_' . $this->value;
    }
}
