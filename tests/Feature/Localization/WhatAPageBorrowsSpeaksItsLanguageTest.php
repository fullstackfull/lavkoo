<?php

namespace Tests\Feature\Localization;

use App\Services\Localization\LanguageOfAFolder;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The list with a search, the picture that fills the screen, the calendar, the editor of a letter and the field of a telephone number are borrowed, and speak
 * English until a page lends them words.
 * On an Arabic page the countries of a telephone number stood in English, a search that found nothing said «No results found», and a form that was cleared
 * put the number into Saudi Arabia, whatever the country of the shop.
 */
final class WhatAPageBorrowsSpeaksItsLanguageTest extends TestCase
{
    private const WORDS = 'partials._words-of-borrowed-parts';
    private const FIELD = '/intlTelInput(\.min)?\.js/';
    private const STARTS_IT = '/(intlTelInout-validation|country-picker-init|auction\/js\/auction)\.js/';

    /** The opening of a shop asks no database and says every word through its own $say. */
    private const SPEAKS_FOR_ITSELF = 'resources/views/layouts/blank.blade.php';

    public function test_every_page_with_a_telephone_field_lends_it_the_words_before_it_is_started(): void
    {
        $pages = 0;
        foreach (Finder::create()->files()->in([base_path('resources/views'), base_path('resources/themes'), base_path('Modules')])->name('*.blade.php')->contains(self::FIELD) as $view) {
            $path = str_replace(base_path() . '/', '', $view->getPathname());
            if ($path === self::SPEAKS_FOR_ITSELF) {
                continue;
            }

            $pages++;
            [, $behindTheField] = preg_split(self::FIELD, $view->getContents(), 2);
            $words = strpos($behindTheField, self::WORDS);
            $this->assertNotFalse($words, "$path loads the field of a telephone number and lends it no words");
            if (preg_match(self::STARTS_IT, $behindTheField, $start, PREG_OFFSET_CAPTURE)) {
                $this->assertLessThan($start[0][1], $words, "$path starts the field before it has its words");
            }
        }

        $this->assertGreaterThanOrEqual(5, $pages);
    }

    public function test_the_words_are_those_of_the_page(): void
    {
        foreach ([LanguageOfAFolder::ofTheShopsArabic() => '/^[^a-z]+$/iu', 'en' => '/^[\x20-\x7e]+$/'] as $language => $ofIt) {
            session()->put('local', $language);

            preg_match_all('/data-([a-z]+)="([^"]*)"/', view(self::WORDS)->render(), $lent);
            $words = array_combine($lent[1], $lent[2]);

            $this->assertSame([
                'nothing', 'choose', 'loading', 'search', 'remove', 'clear', 'photo', 'previous', 'next',
                'apply', 'cancel', 'empty', 'chosen', 'today', 'yesterday', 'week', 'days', 'month', 'before', 'countries', 'country',
            ], array_keys($words));
            foreach ($words as $what => $word) {
                $this->assertMatchesRegularExpression($ofIt, $word, "$what in $language");
            }
            $this->assertMatchesRegularExpression('/%1.*%2/', $words['photo']);
        }
    }

    public static function scripts(): iterable
    {
        yield 'the words' => ['backend/words-of-borrowed-parts.js', []];
        yield 'the start of a telephone field' => ['backend/libs/intl-tel-input/js/intlTelInout-validation.js', ['"sa"', "'sa'"]];
        yield 'the photographs of a product' => ['front-end/js/custom.js', []];
        yield 'the countries of the checkout' => ['front-end/js/bootstrap-select.min.js', []];
        yield 'the start of the calendar' => ['new/back-end/libs/daterangepicker/daterangepicker-init.js', []];
        yield 'the look of the calendar' => ['new/back-end/libs/daterangepicker/daterangepicker.css', []];
        yield 'the Arabic of the editor of a letter' => ['backend/libs/summernote/lang/summernote-ar-AR.js', []];
    }

    #[DataProvider('scripts')]
    public function test_a_script_is_served_as_it_was_written_and_names_no_country(string $script, array $mayNotSay): void
    {
        $served = (string) file_get_contents(public_path("assets/$script"));

        $this->assertStringEqualsFile(resource_path("assets/$script"), $served);
        foreach ($mayNotSay as $country) {
            $this->assertStringNotContainsString($country, $served, 'a form that is cleared goes back to the country the page began with');
        }
    }

    public function test_the_arrows_of_the_photographs_keep_the_names_the_page_gives_them(): void
    {
        $script = (string) file_get_contents(public_path('assets/front-end/js/custom.js'));

        $this->assertStringContainsString('a11y: { prevSlideMessage: $(previous).attr("aria-label"), nextSlideMessage: $(next).attr("aria-label") }', $script);
    }

    public function test_the_calendar_names_its_ranges_and_buttons_by_the_words_the_page_lends(): void
    {
        $start = (string) file_get_contents(public_path('assets/new/back-end/libs/daterangepicker/daterangepicker-init.js'));
        $words = (string) file_get_contents(public_path('assets/backend/words-of-borrowed-parts.js'));

        preg_match_all('/called\(["\']([^"\']+)["\']\)/', $start, $asked);
        $this->assertSame(['Today', 'Yesterday', 'Last 7 Days', 'Last 30 Days', 'This Month', 'Last Month', 'Clear'], array_values(array_unique($asked[1])));
        foreach ($asked[1] as $word) {
            $this->assertMatchesRegularExpression('/"' . $word . '": words\.[a-z]+/', $words);
        }
        $this->assertDoesNotMatchRegularExpression('/^\s*(?:"[A-Z][^"]*"|[A-Z][a-z]+): \[|cancelLabel: ["\']/m', $start, 'a range or a button is named in English');
    }

    /** The sheets and windows of Bootstrap lie on the layers 1045 and 1055, and what opens from them lies above; the days are read on the light and on the dark side of the panel. */
    public function test_the_calendar_of_a_side_sheet_opens_before_it_in_the_colours_of_the_panel(): void
    {
        $calendar = (string) file_get_contents(public_path('assets/new/back-end/libs/daterangepicker/daterangepicker.css'));

        $this->assertStringNotContainsString('.daterangepicker', (string) file_get_contents(public_path('assets/backend/admin/css/style.css')));
        $this->assertGreaterThan(1055, (int) Str::betweenFirst(Str::betweenFirst($calendar, '.daterangepicker {', '}'), 'z-index: ', ';'));
        $this->assertDoesNotMatchRegularExpression('/\.calendar-table[^{]*\{[^}]*(?:background-color|color): #/', $calendar);
        $this->assertStringContainsString('background-color: var(--p-primary, ', Str::betweenFirst($calendar, '.daterangepicker td.active:hover {', '}'));
    }

    public function test_the_editor_of_a_letter_has_an_arabic_word_for_every_one_it_asks_for(): void
    {
        $page = (string) file_get_contents(resource_path('views/admin-views/business-settings/email-template/index.blade.php'));
        $editor = (string) file_get_contents(public_path('assets/backend/libs/summernote/summernote-bs4.js'));
        $arabic = (string) file_get_contents(public_path('assets/backend/libs/summernote/lang/summernote-ar-AR.js'));

        $this->assertMatchesRegularExpression('~summernote-bs5\.min\.js.*isArabic\(getDefaultLanguage\(\)\).*summernote/lang/summernote-ar-AR\.js~s', $page);
        $english = Str::betweenFirst($editor, "'en-US': {", "\n  }\n});");
        preg_match_all("/^ {6}'?([\w.]+)'?: '/m", $english, $asked);
        $this->assertGreaterThan(120, count($asked[1]));
        foreach (array_count_values($asked[1]) as $word => $times) {
            $this->assertSame($times, preg_match_all('/(?<![\w.])"?' . preg_quote($word, '/') . '"?: "/', $arabic), "the editor lacks Arabic for $word");
        }
    }

    /** A closed list has nothing to draw: it stopped with an error whenever a telephone was turned at the address of the checkout. Its makers repaired it so in 1.13.3. */
    public function test_the_countries_of_the_checkout_are_drawn_again_only_while_their_list_is_open(): void
    {
        $script = (string) file_get_contents(public_path('assets/front-end/js/bootstrap-select.min.js'));

        $this->assertStringContainsString('"resize.createView",function(){f.$newElement.hasClass(u.SHOW)&&e(', $script);
    }
}
