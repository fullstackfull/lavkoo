<?php

namespace App\Services\Payments\Panel\Data;

use DateTimeInterface;

/** Null is "nobody keeps this yet" and is shown as not known, never as nought. */
final readonly class GatewayNews
{
    public function __construct(
        public ?DateTimeInterface $lastNotification = null,
        public ?DateTimeInterface $oldestUnmatchedSettlement = null,
        public ?int $openAttempts = null,
    ) {
    }

    public function filledWith(self $other): self
    {
        return new self(
            lastNotification: $this->lastNotification ?? $other->lastNotification,
            oldestUnmatchedSettlement: $this->oldestUnmatchedSettlement ?? $other->oldestUnmatchedSettlement,
            openAttempts: $this->openAttempts ?? $other->openAttempts,
        );
    }
}
