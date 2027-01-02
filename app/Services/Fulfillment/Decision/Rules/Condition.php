<?php

namespace App\Services\Fulfillment\Decision\Rules;

use App\Enums\Fulfillment\RuleFact;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Decision\Data\Reason;

/** One line of a rule: a fact with what it may be, what it may not be, or the figures it lies between. */
final readonly class Condition
{
    /**
     * @param list<string> $in one of these; empty where only exceptions are named
     * @param list<string> $notIn none of these
     */
    private function __construct(
        public RuleFact $fact,
        public array $in = [],
        public array $notIn = [],
        public ?float $min = null,
        public ?float $max = null,
        public ?string $currency = null,
    ) {
    }

    /**
     * @param array<string, mixed> $said
     * @throws NotAllowed
     */
    public static function of(string $fact, array $said): self
    {
        $known = RuleFact::tryFrom($fact) ?? throw self::refused('a_rule_asks_for_something_unknown', $fact);
        if ($known->isAFigure()) {
            $min = self::figure($known, $said['min'] ?? null);
            $max = self::figure($known, $said['max'] ?? null);
            $currency = strtoupper(trim((string) ($said['currency'] ?? '')));
            if (($min === null && $max === null) || ($min !== null && $max !== null && $min > $max && $known !== RuleFact::TimeOfDay)) {
                throw self::refused('a_condition_of_the_rule_names_no_figures', $known->labelKey());
            }
            if ($known->isMoney() && preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
                throw self::refused('a_sum_in_a_rule_needs_its_currency', $known->labelKey());
            }

            return new self(fact: $known, min: $min, max: $max, currency: $known->isMoney() ? $currency : null);
        }

        $in = self::choices($said['in'] ?? []);
        $notIn = self::choices($said['not_in'] ?? []);
        if ($in === [] && $notIn === []) {
            // An empty choice would either speak of everything or of nothing, and nobody said which.
            throw self::refused('a_condition_of_the_rule_has_no_choice', $known->labelKey());
        }

        return new self(fact: $known, in: $in, notIn: $notIn);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->fact->isAFigure()
            ? array_filter(['min' => $this->min, 'max' => $this->max, 'currency' => $this->currency], static fn (mixed $value): bool => $value !== null)
            : array_filter(['in' => $this->in, 'not_in' => $this->notIn]);
    }

    /** @return list<string> */
    private static function choices(mixed $said): array
    {
        $plain = array_map(static fn (mixed $one): string => is_bool($one) ? ($one ? '1' : '0') : trim((string) $one), array_filter((array) $said, is_scalar(...)));

        return array_values(array_unique(array_filter($plain, static fn (string $one): bool => $one !== '')));
    }

    private static function figure(RuleFact $fact, mixed $said): ?float
    {
        if ($said === null || $said === '') {
            return null;
        }

        return is_numeric($said) && $said >= 0 ? (float) $said : throw self::refused('a_condition_of_the_rule_names_no_figures', $fact->labelKey());
    }

    private static function refused(string $key, string $fact): NotAllowed
    {
        return new NotAllowed([new Reason(key: $key, with: ['fact' => translate($fact)], repairKey: 'correct_the_rule')]);
    }
}
