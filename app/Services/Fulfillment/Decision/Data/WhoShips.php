<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Enums\Fulfillment\WhoShipsOutcome;

/** The answer: one company with its role, service and way of booking, or why there is none and what can be repaired. */
final readonly class WhoShips
{
    /**
     * @param list<Reason> $reasons
     * @param list<Candidate> $candidates who may
     * @param list<Candidate> $leftOut who was put aside, each with its reasons
     * @param int|null $version of the owner's rules it was decided by
     */
    public function __construct(
        public WhoShipsOutcome $outcome,
        public ?Candidate $chosen = null,
        public array $reasons = [],
        public array $candidates = [],
        public array $leftOut = [],
        public ?int $version = null,
    ) {
    }

    public static function asBefore(?int $version = null): self
    {
        return new self(outcome: WhoShipsOutcome::AsBefore, version: $version);
    }

    public function isChosen(): bool
    {
        return $this->outcome === WhoShipsOutcome::Chosen && $this->chosen !== null;
    }

    /** @return list<Reason> what stands in the way, of the answer and of everybody who was put aside, each once */
    public function everyReason(): array
    {
        $all = [...$this->reasons, ...array_merge(...array_map(static fn (Candidate $one): array => $one->reasons, $this->leftOut) ?: [[]])];
        $once = [];
        foreach ($all as $reason) {
            $once[json_encode($reason->toArray())] = $reason;
        }

        return array_values($once);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $plain = static fn (Candidate $one): array => $one->toArray();

        return [
            'outcome' => $this->outcome->value, 'chosen' => $this->chosen?->toArray(), 'version' => $this->version,
            'reasons' => array_map(static fn (Reason $reason): array => $reason->toArray(), $this->reasons),
            'candidates' => array_map($plain, $this->candidates), 'left_out' => array_map($plain, $this->leftOut),
        ];
    }

    /** @param array<string, mixed> $kept */
    public static function fromArray(array $kept): self
    {
        $read = static fn (array $many): array => array_values(array_filter(array_map(Candidate::fromArray(...), $many)));

        return new self(
            outcome: WhoShipsOutcome::from($kept['outcome']), chosen: isset($kept['chosen']) ? Candidate::fromArray($kept['chosen']) : null,
            reasons: array_map(Reason::fromArray(...), $kept['reasons'] ?? []), candidates: $read($kept['candidates'] ?? []), leftOut: $read($kept['left_out'] ?? []),
            version: $kept['version'] ?? null,
        );
    }
}
