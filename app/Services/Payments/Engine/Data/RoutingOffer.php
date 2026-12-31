<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentMethodKind;

/** One gateway the customer is offered, with the one account that would take the money. Only `gateway`, names, logo, methods and `isDefault` leave the server. */
final readonly class RoutingOffer
{
    /**
     * @param list<PaymentMethodKind> $methods
     * @param int|null $accountId null for a gateway that still runs on its old settings, for a manual way and for the shop's own wallet
     * @param string $because the rule that won, in the words the preview shows
     */
    public function __construct(
        public string $gateway,
        public ?int $accountId,
        public ?int $assignmentId,
        public int $position,
        public bool $isDefault,
        public array $methods,
        public string $because,
        public ?string $settlementCurrency = null,
    ) {
    }
}
