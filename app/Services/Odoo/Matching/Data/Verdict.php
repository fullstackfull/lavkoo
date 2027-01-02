<?php

namespace App\Services\Odoo\Matching\Data;

use App\Enums\Odoo\MatchState;

/** What the records of one event say together. */
final readonly class Verdict
{
    /**
     * @param array<string, AspectVerdict> $aspects by the value of {@see \App\Enums\Odoo\Matching\Aspect}
     * @param list<array<string, mixed>> $evidence every record it rests on
     * @param bool $isPending nothing of it is final yet: it is neither right nor wrong, and counts in no percentage
     */
    public function __construct(
        public string $event,
        public string $happenedOn,
        public ?string $dueOn,
        public MatchState $state,
        public string $reason,
        public array $aspects,
        public AspectVerdict $headline,
        public string $currency,
        public ?string $companyCurrency,
        public array $evidence,
        public bool $isPending,
        public string $mark,
    ) {
    }

    public static function keyOf(string $kind, string $event): string
    {
        return hash('sha256', $kind . '|' . $event);
    }

    public function agrees(): bool
    {
        return in_array($this->state, [MatchState::Matched, MatchState::MatchedWithinRounding], true);
    }
}
