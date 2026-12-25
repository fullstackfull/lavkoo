<?php

namespace App\Services\Markets;

/**
 * The two number rules of a market in the words an operator uses, how many digits and which digits it begins with, and as the patterns the platform matches
 * with. A pattern somebody wrote by hand has no such words, and is answered null: the screen then shows it and leaves it alone.
 */
final class NumberRules
{
    public static function ofDigits(?int $count): ?string
    {
        return $count === null ? null : "/^\\d{{$count}}\$/";
    }

    public static function digitsIn(?string $pattern): ?int
    {
        return preg_match('#^/\^\\\\d\{(\d{1,2})\}\$/$#', (string) $pattern, $found) === 1 ? (int) $found[1] : null;
    }

    /** @param list<string> $beginnings the digits a mobile number may begin with, all of them numbers of the same length */
    public static function beginningWith(array $beginnings, int $length): ?string
    {
        $forms = array_map(static fn (string $digits): string => $digits . '\d{' . max(0, $length - strlen($digits)) . '}', $beginnings);

        return match (count($forms)) {
            0 => null,
            1 => "/^{$forms[0]}\$/",
            default => '/^(?:' . implode('|', $forms) . ')$/',
        };
    }

    /** @return list<string>|null */
    public static function beginningsIn(?string $pattern): ?array
    {
        if (preg_match('#^/\^(?:\(\?:)?((?:\d+\\\\d\{\d+\}\|?)+)\)?\$/$#', (string) $pattern, $found) !== 1) {
            return null;
        }

        return array_map(static fn (string $one): string => strstr($one, '\d', true), explode('|', $found[1]));
    }
}
