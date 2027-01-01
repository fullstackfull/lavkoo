<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Models\PaymentAttempt;

/** Money somebody decided to give back of one attempt. `askedAs` names the decision, so that asking twice for one is asking once. */
final readonly class RefundAsked
{
    public function __construct(
        public PaymentAttempt $attempt,
        public string $amount,
        public string $askedAs,
        public ?int $by = null,
        public ?string $reason = null,
        public ?int $orderId = null,
        public ?int $refundRequestId = null,
    ) {
    }
}
