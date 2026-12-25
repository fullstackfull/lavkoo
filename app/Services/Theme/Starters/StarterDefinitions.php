<?php

namespace App\Services\Theme\Starters;

/** What the ready-made themes are written in: one file for each theme, one for each page they share, and the sections they begin with. */
final class StarterDefinitions
{
    /** @var array<string, array<string, mixed>> */
    private static array $read = [];

    /** @return array{home: array<int|string, array<mixed>>, header: array<string, array<mixed>>, pages: array<string, array<string, array<string, mixed>>>} */
    public static function theme(string $starter): array
    {
        return self::read("definitions/{$starter}");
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
