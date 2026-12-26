<?php

namespace App\Services\Theme\Starters;

/**
 * What the ready-made themes are written in: one file for each theme, one for each page they share, and the sections they begin with.
 *
 * A theme is named after the look it wears, or names its look, its label and its hint itself. A page of it is one of the shared pages with what its sections wear
 * there, or its own `title` and `sections`; `screens` stand around the pages the shop already has.
 */
final class StarterDefinitions
{
    /** @var array<string, array<string, mixed>> */
    private static array $read = [];

    /** Whole shops, offered before the looks. */
    public const SHOPS = ['beauty_house'];

    /** @return array{home: array<int|string, array<mixed>>, header: array<string, array<mixed>>, pages: array<string, array<string, mixed>>, screens: array<string, array<mixed>>, look: string} */
    public static function theme(string $starter): array
    {
        return self::read("definitions/{$starter}") + ['look' => $starter, 'screens' => []];
    }

    /** @return array{title: array{ar: string, en: string}, sections: array<int, array<mixed>>, wears: array<string, array<string, mixed>>} */
    public static function pageOf(string $starter, string $slug): array
    {
        $written = self::theme($starter)['pages'][$slug];

        return isset($written['sections']) ? $written + ['wears' => []] : self::page($slug) + ['wears' => $written];
    }

    /** @return array{title: array{ar: string, en: string}, sections: array<int, array<mixed>>} */
    public static function page(string $slug): array
    {
        return self::read("pages/{$slug}");
    }

    /** @return array<string, array{title: array{ar: string, en: string}, section: array<mixed>}> */
    public static function parts(): array
    {
        return self::read('parts');
    }

    private static function read(string $file): array
    {
        return self::$read[$file] ??= require __DIR__ . "/{$file}.php";
    }
}
