<?php

namespace Tests\Unit\Localization;

use App\Services\LanguageService;
use App\Services\Localization\HowFarALanguageIs;
use Tests\TestCase;

/** The rings of the languages and the desk of the translator count the same texts, and only what a reader would see in English counts as English. */
class HowMuchOfTheShopCanBeReadInALanguageTest extends TestCase
{
    public function test_a_text_is_still_english_only_when_it_holds_the_same_words(): void
    {
        $this->assertTrue(HowFarALanguageIs::isStillEnglish(english: 'Add to cart', text: ' Add to cart '));
        $this->assertFalse(HowFarALanguageIs::isStillEnglish(english: 'Add to cart', text: 'أضف إلى السلة'));
        $this->assertFalse(HowFarALanguageIs::isStillEnglish(english: '3:1', text: '3:1'), 'A figure is the same in every language.');
    }

    public function test_the_three_parts_of_a_ring_make_the_whole(): void
    {
        foreach (['sa', 'bd'] as $code) {
            $far = HowFarALanguageIs::of(code: $code);
            $this->assertSame($far['all'], $far['told'] + $far['english'] + $far['unmet'], $code);
            $this->assertGreaterThan(0, $far['told'], $code);
            $this->assertSame(floor($far['told'] / ($far['told'] + $far['english']) * 1000) / 10, $far['share'], $code . ': what no page has asked for in it yet takes nothing from its share.');
        }
        $this->assertSame(100.0, HowFarALanguageIs::of(code: 'en')['share']);
    }

    public function test_the_desk_marks_what_the_ring_counts(): void
    {
        $marked = array_filter((new LanguageService())->getTranslateList(language: 'sa'), static fn (array $text): bool => $text['waits']);
        $this->assertCount(HowFarALanguageIs::of(code: 'sa')['english'], array_unique(array_column($marked, 'key')));
    }

    public function test_a_language_stays_on_when_its_name_is_changed(): void
    {
        $kept = (object) ['value' => json_encode([['id' => 1, 'name' => 'Arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => true]])];
        $languages = (new LanguageService())->getUpdateData(request: new \ArrayObject(['code' => 'sa', 'name' => 'العربية', 'direction' => 'rtl']), language: $kept);

        $this->assertSame('العربية', $languages[0]['name']);
        $this->assertSame(1, $languages[0]['status']);
    }

    public function test_the_sign_of_a_language_is_its_own_first_letter(): void
    {
        $this->assertSame('ع', HowFarALanguageIs::letterOf(code: 'sa', name: 'Arabic'));
        $this->assertSame('E', HowFarALanguageIs::letterOf(code: 'en', name: 'english'));
    }
}
