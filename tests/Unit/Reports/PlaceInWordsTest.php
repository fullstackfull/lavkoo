<?php

namespace Tests\Unit\Reports;

use App\Services\Reports\PlaceInWords;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PlaceInWordsTest extends TestCase
{
    /** @return array<string, array{place: string|int, words: string}> */
    public static function places(): array
    {
        return [
            'a month' => ['place' => 'January', 'words' => 'January'],
            'a month written short' => ['place' => 'Oct', 'words' => 'October'],
            'a month of a year' => ['place' => 'October-2026', 'words' => 'October 2026'],
            'a month and its year with a space' => ['place' => 'October 2026', 'words' => 'October 2026'],
            'a day of the week' => ['place' => 'Monday', 'words' => 'Monday'],
            'a day of the month' => ['place' => 14, 'words' => '14'],
            'a year' => ['place' => '2026', 'words' => '2026'],
            'a word that is no time' => ['place' => 'Later', 'words' => 'Later'],
        ];
    }

    #[DataProvider('places')]
    public function test_the_place_of_a_report_is_named_for_its_reader(string|int $place, string $words): void
    {
        session()->put('local', 'en');

        self::assertSame($words, PlaceInWords::of(place: $place));
    }

    public function test_it_is_named_in_the_language_of_the_page(): void
    {
        session()->put('local', 'sa');

        self::assertSame('أكتوبر 2026', PlaceInWords::of(place: 'October-2026'));
        self::assertSame('الاثنين', PlaceInWords::of(place: 'Monday'));
    }
}
