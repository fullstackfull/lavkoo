<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;

/** One attempt to take money. `id` is ours and is stored before the provider is called; `providerReference` is empty until it answered. `raised` says why a person has to look at it ({@see AttemptRaised}). */
final readonly class Attempt
{
    /** @param array<string, scalar|null> $kept what the connector asked to have kept: never a card, a code sent by SMS or a key */
    public function __construct(
        public string $id,
        public string $paymentRequestId,
        public ?string $orderGroupId,
        public FrozenRoute $route,
        public PaymentState $state,
        public ?string $providerReference = null,
        public ?string $idempotencyKey = null,
        public array $kept = [],
        public ?string $raised = null,
        public ?ShownToPay $shown = null,
        public ?PaysFrom $paysFrom = null,
    ) {
    }
}
