<?php

namespace App\Services\Payments\Bnpl;

/** What a pay-later provider is asked to decide about: the goods, the person and where the goods go. Read by {@see BnplPurchaseReader}. */
final readonly class BnplPurchase
{
    /**
     * @param list<BnplPurchaseLine> $lines
     * @param BnplCustomer $customer personal data, for the adapter only
     * @param BnplDeliveryAddress|null $deliveryAddress personal data, for the adapter only; null where nothing is delivered
     */
    public function __construct(
        public array $lines,
        public BnplCustomer $customer,
        public ?BnplDeliveryAddress $deliveryAddress,
    ) {
    }
}
