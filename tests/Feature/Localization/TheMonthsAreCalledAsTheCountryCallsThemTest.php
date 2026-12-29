<?php

namespace Tests\Feature\Localization;

use App\Services\Documents\SheetValue;
use App\Services\Localization\NamesOfTheMonths;
use App\Services\SellerCenter\Moment;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\OfferCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\TestCase;

/**
 * December is «ديسمبر» in the Gulf and «كانون الأول» in Iraq and in Syria. Both were written the Gulf's way in every shop, on the website, in the panels, on the
 * papers and in the sheets, because the language of a page was asked for the names and never its country.
 */
final class TheMonthsAreCalledAsTheCountryCallsThemTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;

    private const WRITES_A_DATE = '/->(translatedFormat|isoFormat|getTranslatedMonthName|getTranslatedShortMonthName)\(|->(monthName|shortMonthName)\b/';

    private const ASKS_THE_BROWSER = '/new Intl\.DateTimeFormat\((?<of>.+?), \{|\.toLocale(?:Date)?String\((?<or>(?:[^()]|\(\))*?), (?:DAY\)|hasHour|\{[^}]*(?:day|month|DAY)\b)/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 09:00'));
    }

    /** @return array<string, array{string, string, string, string}> the country, its December, its April, and the number a sheet keeps its Arabic under */
    public static function shops(): array
    {
        return [
            'Saudi Arabia' => ['SA', 'ديسمبر', 'أبريل', 'C01'],
            'Kuwait' => ['KW', 'ديسمبر', 'أبريل', 'C01'],
            'Iraq' => ['IQ', 'كانون الأول', 'نيسان', '801'],
            'Syria, where the Arabic of three shops is kept under the code of Saudi Arabia' => ['SY', 'كانون الأول', 'نيسان', '2801'],
        ];
    }

    #[DataProvider('shops')]
    public function test_every_writer_of_a_date_calls_the_month_as_the_country_does(string $country, string $december, string $april, string $sheet): void
    {
        $this->becomeAShopOf($country);
        $this->readIn('sa');

        $this->assertSame("30 {$december} 2026، 6:05 م", dateForItsReaders('2026-12-30 18:05', 'j F Y, g:i A'));
        $this->assertSame("الأربعاء 30 {$december}", dateForItsReaders('2026-12-30', 'l j F'), 'the day of the week is the same word in both');
        $this->assertSame($april, dateForItsReaders('2026-04-05', 'M'));
        $this->assertSame("30 {$december} 2026", Moment::day(Carbon::parse('2026-12-30')));
        $this->assertStringEndsWith("20 {$december}", OfferCalendar::shown(settings: [], offers: [['settings' => ['ends_on' => '2026-12-20 10:00']]])[0]['when']);
        $this->assertSame("[\$-{$sheet}]d mmmm yyyy", SheetValue::behind(written: '30 Dec, 2026', currencies: [])->format);
    }

    #[DataProvider('shops')]
    public function test_a_page_tells_its_scripts_the_country_only_where_that_changes_a_name(string $country, string $december): void
    {
        $this->becomeAShopOf($country);

        $this->readIn('sa');
        $this->assertSame($december === 'ديسمبر' ? '' : " data-dates=\"ar-{$country}\"", (string) NamesOfTheMonths::onAPage());

        $this->readIn('en');
        $this->assertSame('', (string) NamesOfTheMonths::onAPage());
    }

    public function test_another_language_keeps_its_own_names(): void
    {
        $this->becomeAShopOf('IQ');
        $this->readIn('en');

        $this->assertSame('30 December 2026', dateForItsReaders('2026-12-30', 'j F Y'));
        $this->assertSame('30 Dec 2026', Moment::day(Carbon::parse('2026-12-30')));
        $this->assertSame('d mmm yyyy', SheetValue::behind(written: '30 Dec, 2026', currencies: [])->format);
    }

    public function test_a_visitor_of_another_market_reads_the_names_of_that_market(): void
    {
        $this->readIn('sa');

        $this->assertSame('30 كانون الأول', $this->servedIn('IQ', static fn (): string => dateForItsReaders('2026-12-30', 'j F')));
        $this->assertSame('30 ديسمبر', $this->servedIn('KW', static fn (): string => dateForItsReaders('2026-12-30', 'j F')));
    }

    public function test_no_other_code_writes_the_name_of_a_month_itself(): void
    {
        $writers = [];
        foreach (Finder::create()->files()->in([app_path(), base_path('Modules'), resource_path('views'), resource_path('themes')])->name('*.php')->contains(self::WRITES_A_DATE) as $file) {
            foreach (preg_grep(self::WRITES_A_DATE, explode("\n", $file->getContents())) as $line) {
                str_contains($line, 'NamesOfTheMonths::in(') || str_ends_with(trim($line), '->translatedFormat($pattern));') ?: $writers[] = "{$file->getFilename()}: " . trim($line);
            }
        }

        $this->assertSame([], $writers, 'a date a person reads is written by dateForItsReaders()');
    }

    public function test_every_script_that_writes_a_day_asks_the_page_for_the_country(): void
    {
        $asked = 0;
        foreach ($this->scripts() as $file) {
            preg_match_all(self::ASKS_THE_BROWSER, $file->getContents(), $places, PREG_SET_ORDER);
            foreach ($places as $place) {
                $asked++;
                $this->assertMatchesRegularExpression('/dayWords\(\)|dataset\.dates/', $place['of'] ?: $place['or'], "{$file->getFilename()}: {$place[0]}");
            }
        }

        $this->assertGreaterThanOrEqual(8, $asked, 'the pattern no longer finds the places it is about');
    }

    private function scripts(): Finder
    {
        return Finder::create()->files()->in([resource_path('assets/lavkoo'), resource_path('assets/lavkoo-panels'), resource_path('themes'), resource_path('views'), public_path('assets/backend')])
            ->notPath('libs')->name(['*.js', '*.blade.php'])->notName('*.min.js')->contains('/Intl\.DateTimeFormat|toLocale(Date)?String/');
    }

    private function readIn(string $language): void
    {
        session()->put(['local' => $language, 'direction' => $language === 'en' ? 'ltr' : 'rtl']);
        App::setLocale(getLanguageCode(country_code: $language));
    }

    private function servedIn(string $country, callable $read): string
    {
        return (new StorefrontContext(country: $country, currency: 'KWD', storefrontsEnabled: true))->serve($read(...));
    }
}
