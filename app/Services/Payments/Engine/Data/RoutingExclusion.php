<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\ExclusionReason;

/** A gateway, or one account of it, that is not offered, and why. */
final readonly class RoutingExclusion
{
    public function __construct(
        public string $gateway,
        public ExclusionReason $reason,
        public ?int $accountId = null,
        public ?int $assignmentId = null,
        public ?string $detail = null,
    ) {
    }
}
