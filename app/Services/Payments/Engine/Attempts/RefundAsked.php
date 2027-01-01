<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Models\PaymentAttempt;
use Closure;

/**
 * Money somebody decided to give back of one attempt. `askedAs` names the decision, so that asking twice for one is asking once.
 *
 * `isStillDue` is called first in the transaction that stores it, and throws a DomainException where the decision was carried out in another way meanwhile.
 */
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
        public ?Closure $isStillDue = null,
    ) {
    }
}
