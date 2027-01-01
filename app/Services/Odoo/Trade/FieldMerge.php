<?php

namespace App\Services\Odoo\Trade;

use Closure;

/**
 * Compares two sides field by field with what they last agreed on, for both directions: `here` is the side that may change, `there` the one that offers.
 *
 * Only the side that moved wins. Where both moved, or nobody knows what was agreed, the policy decides, and `ask` is a conflict. An empty value never empties a filled one:
 * it is a conflict where the field was agreed, and nothing where it was not.
 */
final class FieldMerge
{
    public const HERE = 'here';

    public const THERE = 'there';

    /**
     * @param array<string, string|null> $here
     * @param array<string, string|null> $there only these fields are looked at
     * @param array<string, mixed> $agreed
     * @param Closure(string, ?string, ?string): ?string $decides asked with the field and both values, answers HERE, THERE, or null for a person
     */
    public static function into(array $here, array $there, array $agreed, Closure $decides): Merged
    {
        $take = $both = $conflicts = [];
        foreach ($there as $field => $offered) {
            $offered = self::plain($offered);
            $held = self::plain($here[$field] ?? null);
            $last = array_key_exists($field, $agreed) ? self::plain($agreed[$field]) : null;
            $wasAgreed = array_key_exists($field, $agreed);
            if ($held === $offered) {
                $both[$field] = $offered;
                continue;
            }
            if ($wasAgreed && $last === $offered) {
                continue;
            }
            if ($offered === null && !$wasAgreed) {
                continue;
            }
            $winner = match (true) {
                $offered === null => null,
                $wasAgreed && $last === $held, $held === null && !$wasAgreed => self::THERE,
                default => $decides($field, $held, $offered),
            };
            if ($winner === self::THERE) {
                $take[$field] = $both[$field] = $offered;
            } elseif ($winner === null) {
                $conflicts[$field] = ['here' => $held, 'there' => $offered, 'agreed' => $last];
            }
        }

        return new Merged(take: $take, agreed: $both, conflicts: $conflicts);
    }

    private static function plain(mixed $value): ?string
    {
        return $value === null || $value === false || $value === '' ? null : (string) $value;
    }
}
