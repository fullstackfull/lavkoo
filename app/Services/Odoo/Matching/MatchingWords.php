<?php

namespace App\Services\Odoo\Matching;

/**
 * The words for what the matching centre keeps as a code: a state, a reason, a step. They are built in this one place, and a test holds every code against
 * every language. The kinds and record types other parts bring may be unknown here, and are then shown as they are called.
 */
final class MatchingWords
{
    public static function of(string $group, string $code): string
    {
        $key = "odoo_matching_{$group}_" . str_replace('.', '_', $code);
        $said = self::known($key);

        return $said === $key ? str_replace(['_', '.'], ' ', $code) : $said;
    }

    /** What another part of the shop answered with a key of its own. */
    public static function known(string $key): string
    {
        return translateIfKnown($key);
    }
}
