<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A page that gives somebody countries to choose from asks for those that are OFFERED, so a shop that sells in one country asks nobody for a country (DEF-PORT-61).
 *
 * The configuration holds every country the platform knows, whether the shop sells in them or not, and a shop of one country keeps them all: that is what makes the
 * system of the several countries a decision of the panel. So a page that lists the CONFIGURED countries showed six of them to a shop that sells in one, and nothing
 * failed where it was written, because the platform it was written on sells in all six. The question of a page is {@see \App\Services\Storefront\ProductCountry::offered()},
 * or `storefrontsOffered()` and `countriesOffered()` of the resolver. What reads all of them all the same stands in the list below with the reason, which is one of three:
 * it accepts what is stored or sent, it is the page of the countries themselves, or its page shows nothing of them while the shop sells in one.
 */
class ACountryIsOfferedOnlyWhereTheShopSellsInSeveralTest extends TestCase
{
    /** What answers with every configured country, whatever the shop decided. */
    private const EVERY_COUNTRY = '/->\s*(?:configuredCountries|countriesServed)\(\)|StorefrontCountry::(?:served|configured)\(\)|ProductCountry::options\(\)|config\(\s*[\'"]gcc\.storefronts\.countries[\'"]/';

    private const DIRECTORIES = ['app/Http', 'resources/views', 'resources/themes', 'Modules'];

    /** @var array<string, string> the files that ask for every configured country, and why nobody is offered one by it */
    private const READS_THEM_ALL = [
        'app/Http/Controllers/Admin/Marketplace/PaymentRoutingController.php' => 'accepts the market a rule names; the page shows the field only where the shop sells in several',
        'app/Http/Controllers/Admin/OperationalCosts/RuleInWords.php' => 'reads a stored code: whether it is a country or something else a cost was kept by',
        'app/Http/Controllers/Admin/Product/AttributeOptionValueController.php' => 'accepts the market of a stored value; the page is given those offered',
        'app/Http/Controllers/Admin/SalesChannels/ChannelTaxonomyController.php' => 'accepts the market of a stored mapping; the page is given those offered',
        'app/Http/Controllers/Admin/SalesChannels/Support/AccountForm.php' => 'accepts the market an account declared; the field is not on the page of a shop of one country',
        'app/Http/Controllers/Admin/Shipping/CrossBorderPairController.php' => 'the page of what goes from one country into another, which shows none of them in a shop of one',
        'app/Http/Controllers/Admin/Shipping/CrossBorderRouteRateController.php' => 'the page of what goes from one country into another, which shows none of them in a shop of one',
        'app/Http/Controllers/Admin/Shipping/ProductDestinationPermissionController.php' => 'the page of what goes from one country into another, which shows none of them in a shop of one',
        'app/Http/Controllers/Admin/Storefront/MarketRegisterController.php' => 'the page of the countries themselves, where the shop is told to sell in several',
        'app/Http/Controllers/Admin/Storefront/StorefrontLegalTextController.php' => 'the page of the countries themselves, where a text is written before its country opens',
        'app/Http/Requests/Admin/Dashboard/DashboardPeriodRequest.php' => 'accepts the country of a kept link; the page is given those offered',
        'app/Http/Requests/Admin/Dashboard/SalesGoalRequest.php' => 'accepts the country of a goal; the form is given those offered',
        'app/Http/Requests/Admin/GatewayAccountRequest.php' => 'accepts the country of a stored account; the page is given those offered',
        'app/Http/Requests/Admin/Storefront/NewMarketRequest.php' => 'the page of the countries themselves: whether a country is one of them already',
        'resources/views/admin-views/settings/partials/_days-by-country.blade.php' => 'a rule is kept by country, and a shop of one country is asked for its own days, with those of the others folded away',
        'resources/views/admin-views/shipping-method/partials/_ways.blade.php' => 'the order the stored methods stand in, the shop\'s own country first',
    ];

    public function test_every_page_that_asks_for_countries_asks_for_those_offered(): void
    {
        $offenders = array_diff(array_keys(self::readers()), array_keys(self::READS_THEM_ALL));

        $this->assertSame(
            [],
            array_values($offenders),
            'These files ask for every configured country, so a shop of one country is shown them all. Ask ProductCountry::offered(), storefrontsOffered() or countriesOffered(), or write here why it reads them all:',
        );
    }

    public function test_every_reason_still_answers_for_a_file(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys(self::READS_THEM_ALL), array_keys(self::readers()))), 'listed, and it asks for them no more');
        $this->assertSame([], array_filter(self::READS_THEM_ALL, static fn (string $why): bool => trim($why) === ''));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function code(): array
    {
        return [
            'the resolver' => ['<?php $markets = StorefrontResolver::fromConfig()->configuredCountries();', true],
            'the resolver, on a line of its own' => ["<?php \$resolver\n    -> countriesServed();", true],
            'the countries a storefront stands in' => ['<?php foreach (StorefrontCountry::served() as $country) {}', true],
            'what is accepted' => ['<?php $rules = [Rule::in(ProductCountry::options())];', true],
            'the configuration' => ["<?php config('gcc.storefronts.countries', []);", true],
            'what is offered' => ['<?php $markets = ProductCountry::offered();', false],
            'one country of the configuration' => ["<?php config('gcc.storefronts.countries.SA.active');", false],
            'a sentence about it' => ["<?php // not StorefrontCountry::served(), which answers every one\n\$markets = [];", false],
        ];
    }

    #[DataProvider('code')]
    public function test_it_knows_the_question_from_a_sentence_about_it(string $code, bool $asks): void
    {
        $this->assertSame($asks, self::asks(code: $code));
    }

    /** @return array<string, true> relative path => true, of every file that asks for every configured country */
    private static function readers(): array
    {
        $readers = [];

        foreach (self::DIRECTORIES as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = str_replace(base_path() . '/', '', $file->getPathname());
                if ($file->getExtension() !== 'php' || !self::isOfAPage(path: $path)) {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                // The words are looked for first, because a view is compiled to be read and there are more than a thousand of them.
                if (preg_match(self::EVERY_COUNTRY, $code) === 1 && self::asks(code: str_ends_with($path, '.blade.php') ? Blade::compileString($code) : $code)) {
                    $readers[$path] = true;
                }
            }
        }
        ksort($readers);

        return $readers;
    }

    /** A module holds its controllers and its views beside what is no page. */
    private static function isOfAPage(string $path): bool
    {
        return !str_starts_with($path, 'Modules/') || preg_match('~/(?:Http|resources/views)/~', $path) === 1;
    }

    /** Whether the code asks, what is said in a comment left out. */
    private static function asks(string $code): bool
    {
        $said = array_filter(PhpToken::tokenize($code), static fn (PhpToken $token): bool => !$token->is([T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML]));

        return preg_match(self::EVERY_COUNTRY, implode('', array_column($said, 'text'))) === 1;
    }
}
