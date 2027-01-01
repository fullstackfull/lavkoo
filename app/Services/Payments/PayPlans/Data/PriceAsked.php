<?php

namespace App\Services\Payments\PayPlans\Data;

use App\Services\Payments\Engine\Data\PaymentContext;

/** One price as the server worked it out, with the question the engine is asked about it. */
final readonly class PriceAsked
{
    /** @param list<GoodsPriced> $goods */
    public function __construct(
        public PaymentContext $context,
        public string $orderCountry,
        public string $language,
        public string $place,
        public array $goods,
    ) {
    }
}
