<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\ExclusionReason;

/** A gateway, or one account of it, that is not offered, and why. `way` names the way or programme it is about, where it is about one. */
final readonly class RoutingExclusion
{
    public function __construct(
        public string $gateway,
        public ExclusionReason $reason,
        public ?int $accountId = null,
        public ?int $assignmentId = null,
        public ?string $detail = null,
        public ?string $way = null,
    ) {
    }

    public function of(string $way): self
    {
        return new self(...[...get_object_vars($this), 'way' => $way]);
    }
}
