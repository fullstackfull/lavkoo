<?php

namespace App\Services\Documents;

use Illuminate\Support\HtmlString;

/** The facts at the head of a sheet that more than one sheet states, in the words of its reader. */
final class SheetFacts
{
    /** @return array<string, ?string> */
    public static function period(?string $type, mixed $from, mixed $to): array
    {
        $isGiven = filled($from) && filled($to);

        return [
            translate('period') => filled($type) ? translateIfKnown($type) : null,
            translate('from') => $isGiven ? self::day(date: $from) : null,
            translate('to') => $isGiven ? self::day(date: $to) : null,
        ];
    }

    public static function day(mixed $date): ?string
    {
        return filled($date) ? dateForItsReaders(date: $date, format: 'j F Y') : null;
    }

    /** The name of what a filter was set to, or that it was left open. */
    public static function chosen(mixed $choice, string $name = 'name'): string
    {
        return match (true) {
            blank($choice), $choice === 'all' => translate('all'),
            is_string($choice) => translateIfKnown($choice),
            default => (string) data_get($choice, $name),
        };
    }

    /** The shop a sheet was asked for: all of them, the platform's own, or one by its name. */
    public static function shop(mixed $shop): string
    {
        return self::chosen(choice: $shop, name: 'shop.name');
    }

    /**
     * Many counts of one kind, four under each other and the next four two columns on, so that the head of the sheet stays low.
     *
     * @param array<string, int|string> $counts
     *
     * @return list<array<string, int|string>|null>
     */
    public static function side(array $counts): array
    {
        $cells = [];

        foreach (array_chunk($counts, 4, preserve_keys: true) as $four) {
            $cells = [...$cells, $four, null];
        }

        return $cells;
    }

    /**
     * One total in each currency it stands in, four under each other and the next four beside them: the row they stand in says what they are.
     *
     * @return list<list<string>>
     */
    public static function amounts(string|HtmlString $written): array
    {
        return array_chunk(array_map(html_entity_decode(...), explode('<br>', (string) $written)), 4);
    }

    public static function person(mixed $person): ?string
    {
        return is_string($person) || $person === null ? null : trim(data_get($person, 'f_name') . ' ' . data_get($person, 'l_name'));
    }
}
