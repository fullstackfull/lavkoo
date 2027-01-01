<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\RefundState;

/** One refund of an attempt as it stands. `askedAs` is the key it was asked for with. */
final readonly class Refund
{
    public function __construct(
        public string $id,
        public string $askedAs,
        public string $amount,
        public string $currency,
        public RefundState $state,
        public ?string $providerReference,
        public ?string $reason,
        public ?string $said,
    ) {
    }
}
