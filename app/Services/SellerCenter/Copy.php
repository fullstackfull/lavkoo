<?php

namespace App\Services\SellerCenter;

/**
 * Sentences, not fragments.
 *
 * Two things make `translate()` alone the wrong tool for this product's copy. It upper-cases the
 * first letter of every English string, so a word used mid-sentence comes back capitalised ("1–10
 * Of 218"); and it takes no placeholders, so the only way to get a number into a sentence is to
 * concatenate — which produces word order no translator can fix, because Arabic does not put the
 * pieces where English does.
 *
 * So the whole sentence is one key with `:placeholders`, and this substitutes them. The approved
 * copy in the handoff is written that way throughout: "14 orders are inside their ship-by window",
 * never "Orders: 14".
 */
class Copy
{
    /**
     * One translated sentence with its values filled in.
     *
     * @param  array<string, string|int|float|null>  $replace
     */
    public static function line(string $key, array $replace = []): string
    {
        $sentence = (string) translate($key);

        if ($replace === []) {
            return $sentence;
        }

        $tokens = [];
        foreach ($replace as $name => $value) {
            $tokens[':' . $name] = (string) ($value ?? '—');
        }

        return strtr($sentence, $tokens);
    }

    /**
     * A clause meant to sit inside a larger sentence.
     *
     * `translate()` upper-cases the first letter of every English string it returns, which is
     * correct when the string starts a sentence and wrong when it is the second half of one — it
     * produced "When stock runs out, Hide the listing." Only an ASCII capital is undone, so Arabic,
     * which has no case, is returned exactly as the translator wrote it.
     *
     * @param  array<string, string|int|float|null>  $replace
     */
    public static function clause(string $key, array $replace = []): string
    {
        return lcfirst(self::line($key, $replace));
    }

    /**
     * Singular or plural, chosen by the count and translated as two separate whole sentences.
     *
     * Arabic has more plural forms than English, so this deliberately does not try to be a general
     * pluraliser: a screen that needs the dual or the "few" form asks for its own key.
     */
    public static function choice(string $singularKey, string $pluralKey, int $count, array $replace = []): string
    {
        return self::line($count === 1 ? $singularKey : $pluralKey, $replace + ['count' => $count]);
    }

    /**
     * A duration a person can read: days and hours, or hours and minutes, never 61101 minutes.
     *
     * Kept LTR-isolated at the call site rather than here, because the digits are a code and the
     * surrounding sentence is prose.
     */
    public static function duration(int $minutes): string
    {
        $minutes = max(0, $minutes);

        if ($minutes < 60) {
            return self::counted(unit: 'minutes', count: $minutes);
        }

        [$first, $second] = $minutes < 1440
            ? [self::counted(unit: 'hours', count: intdiv($minutes, 60)), self::counted(unit: 'minutes', count: $minutes % 60, orNothing: true)]
            : [self::counted(unit: 'days', count: intdiv($minutes, 1440)), self::counted(unit: 'hours', count: intdiv($minutes, 60) % 24, orNothing: true)];

        return $second === '' ? $first : self::line('one_time_and_another', ['first' => $first, 'second' => $second]);
    }

    /** Arabic says one, two and a few of a thing in words of their own; a language that does not writes the same text in each. */
    private static function counted(string $unit, int $count, bool $orNothing = false): string
    {
        return match (true) {
            $count === 0 && $orNothing => '',
            $count === 1 => self::line('one_of_the_' . $unit, ['count' => $count]),
            $count === 2 => self::line('two_of_the_' . $unit, ['count' => $count]),
            $count > 2 && $count % 100 > 2 && $count % 100 < 11 => self::line('a_few_' . $unit, ['count' => $count]),
            default => self::line('n_' . $unit, ['count' => $count]),
        };
    }

    /**
     * How an SLA cell reads, from the state `Status::sla()` decided (handoff 06 §5).
     *
     * @param  array{state: string, minutes: ?int}  $sla
     */
    public static function sla(array $sla): string
    {
        return match ($sla['state']) {
            'breached' => self::line('breached_by_time', ['time' => self::duration((int) $sla['minutes'])]),
            'closing', 'soon' => self::line('time_left', ['time' => self::duration((int) $sla['minutes'])]),
            'on_time' => translate('on_time'),
            'met' => translate('met'),
            default => '—',
        };
    }
}
