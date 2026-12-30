<?php

namespace Tests\Unit\Localization;

use App\Services\Address\AddressSnapshot;
use App\Services\Documents\SheetValue;
use App\Services\Installation\OpeningWords;
use App\Services\Localization\DateInWords;
use App\Services\Localization\NumberInWords;
use App\Services\Search\ArabicTextNormalizer;
use App\Services\SellerCenter\Moment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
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

    public function test_an_order_names_its_city_in_the_letters_of_the_reader(): void
    {
        $order = ['city_name_ar' => 'روما', 'city_name_en' => 'Roma', 'region_name_ar' => 'لاتسيو', 'region_name_en' => 'Lazio'];

        foreach (['fr' => ['Roma', 'Lazio'], 'it' => ['Roma', 'Lazio'], 'en' => ['Roma', 'Lazio'], 'ar' => ['روما', 'لاتسيو'], 'sa' => ['روما', 'لاتسيو']] as $language => $names) {
            $this->assertSame($names, [AddressSnapshot::cityName($order, $language), AddressSnapshot::regionName($order, $language)], $language);
        }
    }

    public function test_the_pages_before_there_is_a_shop_speak_a_language_the_shop_has_texts_in(): void
    {
        $asks = static fn (string $languages): OpeningWords => OpeningWords::for(Request::create(uri: '/', server: ['HTTP_ACCEPT_LANGUAGE' => $languages]));
        $texts = sys_get_temp_dir() . '/' . Str::uuid();
        array_map(static fn (string $folder): bool => File::makeDirectory("$texts/$folder", recursive: true), ['fr', 'en']);
        $this->app->useLangPath($texts);

        try {
            $this->assertSame(['fr', 'ltr'], [$asks('fr-FR,fr;q=0.9')->code, $asks('fr-FR,fr;q=0.9')->direction()]);
            $this->assertSame('en', $asks('it-IT,it;q=0.9')->code, 'a shop without Italian texts would show the keys of its texts');
            $this->assertSame('fr', $asks('it-IT,fr;q=0.8,en;q=0.5')->code);
        } finally {
            File::deleteDirectory($texts);
        }
    }

    public function test_a_name_is_found_without_the_letters_nobody_has_a_key_for(): void
    {
        $normalizer = new ArabicTextNormalizer();

        $this->assertSame($normalizer->normalize('Soin COEUR de rose'), $normalizer->normalize('Soin Cœur de rose'));
        $this->assertSame('حمايه', $normalizer->normalize('حماية'));
    }

    #[TestWith(['fr', '29 décembre à 20:12', 'one,one,few'])]
    #[TestWith(['it', '29 dicembre alle ore 20:12', 'few,one,few'])]
    #[TestWith(['en', '29 December at 8:12 pm', 'few,one,few'])]
    public function test_the_scripts_of_the_panels_write_as_the_page_does(string $language, string $moment, string $forms): void
    {
        $node = trim((string) shell_exec('command -v node'));
        if ($node === '') {
            $this->markTestSkipped('node is not installed');
        }

        $of = static fn (string $script, string $from, string $to): string => $from . Str::betweenFirst(File::get(public_path("assets/lavkoo-panels/js/$script.js")), $from, $to);
        $script = "const root = { lang: '$language', dir: 'ltr', dataset: {} }, document = { documentElement: root };"
            . $of('motion', 'const isRtl', 'const clamp') . $of('panels', 'const plain', "\n") . $of('forms', 'const formFor', 'const countWords')
            . "const day = new Date(2026, 11, 29, 20, 12).toLocaleString(dayWords(), { day: 'numeric', month: 'long', ...HOUR });"
            . "console.log([day, [0, 1, 2].map((count) => formFor(['one', 'few'], count)), plain(' Crème Cœur ')].join('|'));";
        exec(escapeshellarg($node) . ' -e ' . escapeshellarg($script) . ' 2>&1', $said, $status);

        $this->assertSame(0, $status, implode("\n", $said));
        $this->assertSame("$moment|$forms|creme coeur", preg_replace('/\p{Zs}/u', ' ', $said[0]));
    }

    public function test_the_calendar_begins_its_week_with_monday_and_a_title_has_one_capital(): void
    {
        $this->assertStringContainsString('...(["fr", "it"].includes(language) ? { firstDay: 1 } : {})', File::get(public_path('assets/backend/words-of-borrowed-parts.js')));
        foreach (['lavkoo-panels/css/panels.css', 'lavkoo/css/signature.css'] as $sheet) {
            $this->assertMatchesRegularExpression('/:is\(\[lang=fr\], ?\[lang=it\]\) body[^{}]*\.text-capitalize\)?\{text-transform:none !important\}/', File::get(public_path("assets/$sheet")), $sheet);
        }
    }

    public function test_a_line_of_the_receipt_does_not_break_its_word(): void
    {
        $this->assertMatchesRegularExpression('/\.lk-receipt__line>:first-child,[^{}]*\{[^}]*word-break:normal/', File::get(public_path('assets/lavkoo/css/signature.css')), '"Spedizione" stood as "Spedizion" and "e"');
    }

    #[TestWith(['fr', 'fr-FR'])]
    #[TestWith(['it', 'it-IT'])]
    #[TestWith(['en', null])]
    #[TestWith(['sa', null])]
    public function test_the_editor_of_a_page_is_given_its_words(string $language, ?string $words): void
    {
        session()->put('local', $language);
        $page = File::get(resource_path('views/admin-views/pages-and-media/page.blade.php'));
        $script = Blade::render(Str::between($page, "@push('script')", '@endpush'));

        $this->assertSame($words !== null, str_contains($script, 'summernote/lang/'));
        if ($words !== null) {
            $this->assertStringContainsString("lang/summernote-$words.min.js", $script);
            $this->assertStringContainsString("lang: \"$words\"", $script);
            $this->assertFileExists(public_path("assets/back-end/plugins/summernote/lang/summernote-$words.min.js"));
        }
    }

    #[TestWith(['fr-FR'])]
    #[TestWith(['it-IT'])]
    public function test_the_editor_of_a_letter_has_a_word_for_every_one_it_asks_for(string $language): void
    {
        $page = File::get(resource_path('views/admin-views/business-settings/email-template/index.blade.php'));
        $words = File::get(public_path("assets/backend/libs/summernote/lang/summernote-$language.js"));
        preg_match_all('/(?<![\w.])"?([\w.]+)"?: "/', File::get(public_path('assets/backend/libs/summernote/lang/summernote-ar-AR.js')), $asked);

        $this->assertStringContainsString("'" . substr($language, 0, 2) . "' => '$language'", $page);
        $this->assertStringEqualsFile(resource_path("assets/backend/libs/summernote/lang/summernote-$language.js"), $words);
        $this->assertGreaterThan(120, count($asked[1]));
        foreach (array_count_values($asked[1]) as $word => $times) {
            $this->assertSame($times, preg_match_all('/(?<![\w.])"?' . preg_quote($word, '/') . '"?: "/', $words), "the editor lacks $language for $word");
        }
    }
}
