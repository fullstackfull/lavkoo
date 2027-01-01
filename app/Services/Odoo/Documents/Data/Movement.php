<?php

namespace App\Services\Odoo\Documents\Data;

use App\Enums\Odoo\DocumentKind;
use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;

/** Money that has moved, as one payment in Odoo. */
final readonly class Movement
{
    public const CUSTOMER = 'customer';

    public const SUPPLIER = 'supplier';

    /**
     * @param string $type `PaymentSteps::TAKEN` or `PaymentSteps::GIVEN`
     * @param string $way what its journal is set by
     * @param string $create the name of the write that makes it
     * @param string $post the name of the write that posts it
     */
    public function __construct(
        public LocalRef $of,
        public DocumentKind $kind,
        public string $type,
        public int $partnerId,
        public Money $amount,
        public string $currency,
        public string $way,
        public string $day,
        public string $create,
        public string $post,
        public string $partnerType = self::CUSTOMER,
        public ?int $orderId = null,
    ) {
    }
}
