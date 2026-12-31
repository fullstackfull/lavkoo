<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\RefundState;

final readonly class RefundAnswer
{
    public function __construct(
        public RefundState $state,
        public ?string $reference = null,
        public ?int $units = null,
        public ?string $currency = null,
        public ?string $said = null,
    ) {
    }
}
