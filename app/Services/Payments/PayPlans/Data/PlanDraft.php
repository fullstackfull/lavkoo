<?php

namespace App\Services\Payments\PayPlans\Data;

/** The settings of a market as the signed-in employee is working on them, beside the ones in force. */
final readonly class PlanDraft
{
    /** @param list<PlanChange> $changes by the version the draft was begun on */
    public function __construct(
        public PlanSettings $content,
        public PlanSettings $base,
        public PublishedPlanSettings $inForce,
        public int $basedOn,
        public bool $isBegun,
        public array $changes,
    ) {
    }

    /** Somebody published since this draft was begun. */
    public function isOvertaken(): bool
    {
        return $this->isBegun && $this->basedOn !== $this->inForce->number;
    }

    /** What was looked at, so that nothing another window wrote since is published with it. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->basedOn . json_encode($this->content->toArray(), JSON_THROW_ON_ERROR));
    }
}
