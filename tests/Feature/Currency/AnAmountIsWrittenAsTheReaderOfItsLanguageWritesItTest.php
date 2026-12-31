<?php

namespace Tests\Feature\Currency;

use App\Services\Documents\SheetFacts;
use App\Services\Localization\AmountInWords;
use App\Services\Seo\StructuredDataBuilder;
use App\Utils\BackEndHelper;
use App\Utils\Helpers;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Excel as Kind;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\TestCase;

/**
 * A French reader sees "1 234,50 €" and an Italian "1.234,50 €", with spaces a line is never broken at; to everybody else an amount stands as it always did, and
 * what a program reads is the same in every language.
 */
class AnAmountIsWrittenAsTheReaderOfItsLanguageWritesItTest extends TestCase
{
    use BuildsStorefrontMoneyWorld;

    private const AMOUNTS = [1234.5, 0.99, 1000000, -1234.5, 0];

    /** @var array<string, list<string>> */
    private const WRITTEN = [
        'fr' => ["1\u{A0}234,50\u{A0}€", "0,99\u{A0}€", "1\u{A0}000\u{A0}000,00\u{A0}€", "-1\u{A0}234,50\u{A0}€", "0,00\u{A0}€"],
        'it' => ["1.234,50\u{A0}€", "0,99\u{A0}€", "1.000.000,00\u{A0}€", "-1.234,50\u{A0}€", "0,00\u{A0}€"],
        'en' => ['€1,234.50', '€0.99', '€1,000,000.00', '€-1,234.50', '€0.00'],
        'sa' => ['€1,234.50', '€0.99', '€1,000,000.00', '€-1,234.50', '€0.00'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontMoneyWorld();
        DB::table('currencies')->insert(['id' => 8, 'name' => 'Euro', 'symbol' => '€', 'code' => 'EUR', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->where('type', 'system_default_currency')->update(['value' => '8']);
        DB::table('business_settings')->where('type', 'currency_model')->update(['value' => 'single_currency']);
        DB::table('business_settings')->insert(['type' => 'currency_symbol_position', 'value' => 'left']);
        config(['gcc.storefronts.enabled' => false]);
        clearWebConfigCacheKeys();
        session()->put(['currency_code' => 'EUR', 'currency_symbol' => '€', 'currency_exchange_rate' => 1]);
    }

    protected function tearDown(): void
    {
        $this->dropStorefrontMoneyWorld();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function languages(): array
    {
        return ['French' => ['fr'], 'Italian' => ['it'], 'English' => ['en'], 'Arabic' => ['sa']];
    }

    #[TestWith(['fr', "12,5\u{A0}%", "+7\u{A0}%"])]
    #[TestWith(['it', '12,5%', '+7%'])]
    #[TestWith(['en', '12.5%', '+7%'])]
    #[TestWith(['sa', '12.5%', '+7%'])]
    public function test_a_part_of_a_hundred_follows_the_language_and_a_file_keeps_it(string $language, string $half, string $whole): void
    {
        session()->put('local', $language);

        $this->assertSame($half, percentInFigures(figure: 12.5));
        $this->assertSame($half, percentInFigures(figure: '12.5'));
        $this->assertSame($whole, percentInFigures(figure: '+7'));
        $this->assertSame('12.5%', app(AmountInWords::class)->asAFileKeepsThem(callback: static fn (): string => percentInFigures(figure: 12.5)));
    }

    #[DataProvider('languages')]
    public function test_every_writer_of_money_follows_the_language(string $language): void
    {
        session()->put('local', $language);

        foreach (self::AMOUNTS as $place => $amount) {
            $written = self::WRITTEN[$language][$place];

            $this->assertSame($written, setCurrencySymbol(amount: $amount, currencyCode: 'EUR'));
            $this->assertSame($written, webCurrencyConverter(amount: $amount));
            $this->assertSame($written, orderMoney(order: ['currency_code' => 'EUR', 'currency_rate' => 1], amount: $amount));
            $this->assertSame($written, Helpers::set_symbol($amount));
            $this->assertSame($written, BackEndHelper::set_symbol($amount));
        }
    }

    #[TestWith(['fr', "1\u{A0}234,50\u{A0}EUR", "1\u{A0}234,50"])]
    #[TestWith(['it', "1.234,50\u{A0}EUR", '1.234,50'])]
    #[TestWith(['en', '1,234.50 EUR', '1,234.50'])]
    #[TestWith(['sa', '1,234.50 EUR', '1,234.50'])]
    public function test_an_amount_beside_a_code_and_one_that_stands_alone(string $language, string $beside, string $alone): void
    {
        session()->put('local', $language);

        $this->assertSame($beside, amountWithCode(amount: 1234.5, currencyCode: 'EUR'));
        $this->assertSame($alone, amountWithoutCode(amount: 1234.5, currencyCode: 'EUR'));
    }

    #[TestWith(['fr', '217,2K'])]
    #[TestWith(['it', '217,2K'])]
    #[TestWith(['en', '217.2K'])]
    public function test_a_shortened_amount(string $language, string $written): void
    {
        session()->put('local', $language);

        $this->assertStringContainsString($written, getFormatCurrency(amount: 217168, decimals: 2));
    }

    /** The shop writes its sign on the other side for the readers who have no habit of their own; the French and the Italians keep theirs. */
    public function test_the_side_of_the_panel_moves_the_sign_where_the_language_has_none(): void
    {
        DB::table('business_settings')->where('type', 'currency_symbol_position')->update(['value' => 'right']);
        clearWebConfigCacheKeys();

        foreach (['fr' => "1\u{A0}234,50\u{A0}€", 'it' => "1.234,50\u{A0}€", 'en' => '1,234.50€'] as $language => $written) {
            session()->put('local', $language);

            $this->assertSame($written, setCurrencySymbol(amount: 1234.5, currencyCode: 'EUR'));
        }
    }

    #[TestWith(['fr', "1\u{A0}234", ',50', "\u{A0}€"])]
    #[TestWith(['it', '1.234', ',50', "\u{A0}€"])]
    public function test_the_price_of_a_page_keeps_its_smaller_decimals(string $language, string $whole, string $fraction, string $sign): void
    {
        session()->put('local', $language);

        $page = Blade::render('<x-lk.price :now="$now"/>', ['now' => setCurrencySymbol(amount: 1234.5, currencyCode: 'EUR')]);

        $this->assertStringContainsString("{$whole}<i>{$fraction}</i><i>{$sign}</i></bdi>", $page);
    }

    public function test_the_price_of_an_english_page_is_drawn_as_before(): void
    {
        session()->put('local', 'en');

        $page = Blade::render('<x-lk.price :now="$now"/>', ['now' => setCurrencySymbol(amount: 1234.5, currencyCode: 'EUR')]);

        $this->assertStringContainsString('<i>€</i>1,234<i>.50</i></bdi>', $page);
    }

    #[DataProvider('languages')]
    public function test_what_a_program_reads_is_the_same_in_every_language(string $language): void
    {
        session()->put('local', $language);

        $this->assertSame('1234.50', amountForAFile(amount: 1234.5, currencyCode: 'EUR'));
        $this->assertSame(1234.5, usdToDefaultCurrency(amount: 1234.5));

        $offer = json_encode((new StructuredDataBuilder())->product(['name' => 'Serum', 'url' => 'https://shop.test/serum', 'price' => 1234.5, 'currency' => 'EUR', 'in_stock' => true]));
        $this->assertStringContainsString('"price":"1234.5"', $offer);
    }

    /** The cells of a sheet are read back into numbers, and a CSV file into another program. */
    #[DataProvider('languages')]
    public function test_a_file_that_is_downloaded_is_the_same_in_every_language(string $language): void
    {
        session()->put('local', $language);

        $file = Excel::raw(new class () implements FromArray {
            public function array(): array
            {
                return [[setCurrencySymbol(amount: 1234.5, currencyCode: 'EUR'), setCurrencySymbol(amount: -0.99, currencyCode: 'EUR')]];
            }
        }, Kind::CSV);

        $this->assertStringEndsWith('"€1,234.50","€-0.99"', trim($file));
        $this->assertSame(self::WRITTEN[$language][0], setCurrencySymbol(amount: 1234.5, currencyCode: 'EUR'), 'the page that is written after the file');
    }

    public function test_the_page_is_written_for_its_reader_again_after_a_file_that_failed(): void
    {
        session()->put('local', 'fr');

        try {
            app(AmountInWords::class)->asAFileKeepsThem(callback: static fn () => throw new \RuntimeException());
        } catch (\RuntimeException) {
        }

        $this->assertSame(self::WRITTEN['fr'][0], setCurrencySymbol(amount: 1234.5, currencyCode: 'EUR'));
        $this->assertSame([[self::WRITTEN['fr'][0]]], SheetFacts::amounts(written: e(self::WRITTEN['fr'][0])));
    }
}
