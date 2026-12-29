<?php

namespace Tests\Unit\Localization;

use App\Services\Documents\SheetValue;
use App\Services\Localization\DateInWords;
use App\Services\Localization\NumberInWords;
use App\Services\SellerCenter\Moment;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * What decided by language beside the language files knew English and Arabic: a French reader was told "8:12 PM" and "1 août", read the Arabic name of his
 * city on his order, and found no "Cœur" by "coeur".
 */
class FrenchAndItalianAreWrittenAsTheirReadersWriteTest extends TestCase
{
    #[TestWith(['fr', '29 déc. 2026, 20:12', '1er août 2026', 'mardi 1er septembre', '1er août, 09:05:07', 'décembre 2026'])]
    #[TestWith(['it', '29 dic 2026, 20:12', '1 agosto 2026', 'martedì 1 settembre', '1 ago, 09:05:07', 'dicembre 2026'])]
    #[TestWith(['en', '29 Dec 2026, 8:12 PM', '1 August 2026', 'Tuesday 1 September', '1 Aug, 09:05:07 AM', 'December 2026'])]
    #[TestWith(['ar', '29 ديسمبر 2026, 8:12 م', '1 أغسطس 2026', 'الثلاثاء 1 سبتمبر', '1 أغسطس, 09:05:07 ص', 'ديسمبر 2026'])]
    public function test_a_day_and_an_hour(string $language, string $moment, string $first, string $weekday, string $second, string $month): void
    {
        $say = static fn (string $date, string $format): string => DateInWords::of(date: Carbon::parse($date), locale: $language, format: $format);

        $this->assertSame($moment, $say('2026-12-29 20:12', 'j M Y, g:i A'));
        $this->assertSame($first, $say('2026-08-01', 'j F Y'));
        $this->assertSame($weekday, $say('2026-09-01', 'l j F'));
        $this->assertSame($second, $say('2026-08-01 09:05:07', 'j M, h:i:s A'));
        $this->assertSame($month, $say('2026-12-29', 'F Y'));
    }

    public function test_every_writer_of_a_date_follows(): void
    {
        session()->put('local', 'fr');

        $this->assertSame('29 décembre, 20:12', dateForItsReaders('2026-12-29 20:12', 'j F, g:i a'));
        $this->assertSame('20:12', Moment::time(Carbon::parse('2026-12-29 20:12')));
        $this->assertSame('[$-40C]d mmm yyyy hh:mm', SheetValue::behind(written: '29 Dec, 2026 08:12 PM', currencies: [])->format);

        session()->put('local', 'it');
        $this->assertSame('[$-410]d mmm yyyy', SheetValue::behind(written: '29 Dec, 2026', currencies: [])->format);

        session()->put('local', 'en');
        $this->assertSame('d mmm yyyy h:mm AM/PM', SheetValue::behind(written: '29 Dec, 2026 08:12 PM', currencies: [])->format);
    }

    #[TestWith(['fr', "1\u{00A0}200", '1,5', [0, 0, 0, 1]])]
    #[TestWith(['it', '1.200', '1,5', [1, 0, 1, 1]])]
    #[TestWith(['en', '1,200', '1.5', [1, 0, 1, 1]])]
    #[TestWith(['sa', '1,200', '1.5', [1, 0, 1, 1]])]
    public function test_a_number_in_a_sentence_and_the_word_beside_it(string $language, string $thousand, string $half, array $places): void
    {
        $this->assertSame([$thousand, $half, '10'], array_map(static fn (int|float $number): string => NumberInWords::figure(number: $number, language: $language), [1200, 1.5, 10]));
        $this->assertSame($places, array_map(static fn (int|float $count): int => NumberInWords::placeOfItsForm(count: $count, forms: 2, language: $language), [0, 1, 1.5, 2]));
    }
}
