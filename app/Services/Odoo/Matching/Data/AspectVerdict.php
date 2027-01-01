<?php

namespace App\Services\Odoo\Matching\Data;

use App\Enums\Odoo\MatchState;

/** How one aspect of one event stands. A difference is always what the OTHER side says less what is said here. */
final readonly class AspectVerdict
{
    /** @param array<string, mixed> $parts what else is shown of it: the figures that differ, what is held back, the difference of exchange */
    public function __construct(
        public MatchState $state,
        public string $reason,
        public ?string $currency = null,
        public ?string $amount = null,
        public ?string $other = null,
        public ?string $difference = null,
        public ?string $companyAmount = null,
        public ?string $companyDifference = null,
        public array $parts = [],
        public ?int $limitId = null,
    ) {
    }

    public static function notApplicable(string $reason): self
    {
        return new self(state: MatchState::NotApplicable, reason: $reason);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'state' => $this->state->value, 'reason' => $this->reason, 'currency' => $this->currency, 'amount' => $this->amount, 'other' => $this->other, 'difference' => $this->difference,
            'company_amount' => $this->companyAmount, 'company_difference' => $this->companyDifference, 'parts' => $this->parts === [] ? null : $this->parts, 'limit_id' => $this->limitId,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
