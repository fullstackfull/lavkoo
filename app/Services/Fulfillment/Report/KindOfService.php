<?php

namespace App\Services\Fulfillment\Report;

/** What is compared with what: a parcel inside a country never with one that crosses a border, and neither with goods a supplier sends itself. */
enum KindOfService: string
{
    case Inside = 'delivery_inside';
    case Abroad = 'delivery_abroad';
    case Supply = 'supply';

    public function labelKey(): string
    {
        return 'report_service_' . $this->value;
    }
}
