<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** "5 أيام", "14 يومًا", "1 day": the word beside a number has more than one form, and the page and its script choose the same one. */
class AWordBesideANumberTakesTheFormItsLanguageAsksForTest extends TestCase
{
    #[DataProvider('daysInArabic')]
    public function test_arabic_has_a_form_for_one_for_three_to_ten_and_for_eleven_to_ninety_nine(int|float $count, string $word): void
    {
        session()->put('local', 'sa');

        $this->assertSame($word, countedWord(of: 'day', count: $count));
    }

    public static function daysInArabic(): array
    {
        return array_map(null, [0, 1, 2, 3, 10, 11, 14, 99, 100, 101, 103, 111, 1.5], ['يوم', 'يوم', 'يوم', 'أيام', 'أيام', 'يومًا', 'يومًا', 'يومًا', 'يوم', 'يوم', 'أيام', 'يومًا', 'يوم']);
    }

    public function test_english_has_two_and_bengali_one(): void
    {
        session()->put('local', 'en');
        $this->assertSame(['day', 'days', 'days'], array_map(static fn (int $count): string => countedWord(of: 'day', count: $count), [1, 0, 7]));
        $this->assertSame("1,200\u{00A0}hours", countOf(of: 'hour', count: 1200));
        $this->assertSame("1.5\u{00A0}hours", countOf(of: 'hour', count: 1.5));

        session()->put('local', 'bd');
        $this->assertSame(countedWord(of: 'day', count: 1), countedWord(of: 'day', count: 7));
    }

    public function test_arabic_says_one_and_two_without_a_figure(): void
    {
        session()->put('local', 'sa');
        $said = static fn (string $of, int $count): string => str_replace("\u{00A0}", ' ', countOf(of: $of, count: $count));

        $this->assertSame(['يوم واحد', 'يومين', 'ساعة واحدة', 'ساعتين'], [$said('day', 1), $said('day', 2), $said('hour', 1), $said('hour', 2)]);
        $this->assertSame(['طلب واحد', 'طلبان', 'قطعة واحدة', 'قطعتان'], [$said('order', 1), $said('order', 2), $said('piece', 1), $said('piece', 2)]);
        $this->assertSame(['3 طلبات', '11 طلبًا', '100 طلب'], [$said('order', 3), $said('order', 11), $said('order', 100)]);

        session()->put('local', 'en');
        $this->assertSame(['1 day', '2 days'], [$said('day', 1), $said('day', 2)]);
    }

    public function test_every_word_has_the_number_of_forms_its_language_asks_for(): void
    {
        $words = ['second', 'minute', 'hour', 'day', 'week', 'month', 'piece', 'point', 'order', 'product', 'customer', 'time', 'file', 'article', 'review', 'section', 'change', 'message',
            'seller', 'settlement', 'value', 'text', 'style', 'person'];
        foreach (['sa' => 3, 'ae' => 3, 'ks' => 3, 'en' => 2, 'es' => 2, 'bd' => 1, 'in' => 1] as $language => $forms) {
            session()->put('local', $language);
            foreach ($words as $word) {
                $this->assertCount($forms, array_filter(formsOfACountedWord(of: $word)), "{$word} in {$language}");
            }
        }
    }

    public function test_the_word_behind_a_field_carries_its_forms_to_the_script(): void
    {
        session()->put('local', 'sa');

        $this->blade('<x-k.counted of="day" field="refund_day_limit" :count="14" />')
            ->assertSee('data-k-counted="refund_day_limit"', false)->assertSee('data-k-forms="يوم|أيام|يومًا"', false)->assertSee('>يومًا</span>', false);
    }
}
