<?php

namespace App\Services\Fulfillment\Decision\Data;

/** One thing a company sells. Bosta's shipping and its fulfilment are two services under one name, each with its own keys and identifiers. */
final readonly class CarrierService
{
    /**
     * @param bool $preparesAndDelivers its one order prepares the goods and sends them, so no second booking is ever made for them
     * @param bool|null $takesAWaybillOfAnother whether goods it prepares may leave with another company's waybill; null where the documents do not say
     */
    public function __construct(
        public string $code,
        public string $labelKey,
        public bool $preparesAndDelivers = false,
        public ?bool $takesAWaybillOfAnother = null,
        public ?Evidence $evidence = null,
    ) {
    }
}
