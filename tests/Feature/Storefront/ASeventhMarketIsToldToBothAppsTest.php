<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\MarketsAnOperatorHasOpened;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActivatesStorefront;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * A market the shop opens by configuration alone is told to both apps, whole (axis A, "the apps learn their markets from the backend").
 *
 * The platform has six markets and no build of either app was made for a seventh, so whether an app can work in one is a question about what
 * the server SAYS. Jordan is configured here, asked for over the real routes, and the answers are kept in `docs/gcc/a-seventh-market/`. Each
 * app holds a copy of the file it reads and puts it through its own client, so the two halves are proved over the same bytes.
 *
 * `SEVENTH_MARKET_UPDATE=1` writes the files. Without it the test compares, and a difference is a change to what the apps are told.
 */
class ASeventhMarketIsToldToBothAppsTest extends TestCase
{
    use ActivatesStorefront;
    use BuildsSellerMarketWorld;
    use BuildsStorefrontLegalDocuments;
    use BuildsTheRegisterOfMarkets;
    use GrantsSellerMarkets;

    private const DIRECTORY = 'docs/gcc/a-seventh-market';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->buildStorefrontLegalDocumentsTable();

        config([
            'app.url' => 'https://shop.test',
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.paths.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.JO' => ['path' => 'jo', 'currency' => 'JOD', 'active' => true, 'name' => 'Jordan', 'timezone' => 'Asia/Amman'],
            'gcc.storefronts.currency.decimals.JOD' => 3,
            'gcc.storefronts.language.by_country.JO' => 'ar',
        ]);
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'English', 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true],
            ['id' => 2, 'name' => 'Arabic', 'direction' => 'rtl', 'code' => 'ar', 'status' => 1, 'default' => false],
        ])]);
        Cache::flush();
        LocalisedSettings::forget();
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_customer_app_is_told_the_market_its_money_its_path_and_its_language(): void
    {
        $answer = $this->getJson('/api/v1/storefronts')->assertOk();

        $jordan = collect($answer->json('storefronts'))->firstWhere('country', 'JO');
        $this->assertSame(['jo', 'JOD', 'ar', 'rtl'], [$jordan['path'], $jordan['currency'], $jordan['default_language'], $jordan['direction']]);

        $this->isTheRecorded('storefronts', $answer->json());
    }

    public function test_a_link_under_the_markets_path_names_it(): void
    {
        $answer = $this->getJson('/api/v1/deep-link/resolve?url=' . urlencode('https://shop.test/jo/products'))->assertOk();

        $this->assertSame('JO', $answer->json('storefront'));
        $this->isTheRecorded('deep-link', $answer->json());
    }

    public function test_the_seller_app_is_told_the_market_with_the_decimals_of_its_money(): void
    {
        $this->switchMarketScopesOn();
        foreach (['SA', 'KW', 'JO'] as $market) {
            $this->grantMarket(sellerId: self::SELLER, market: $market);
        }

        $answer = $this->sellerApi('GET', 'seller-center/markets')->assertOk();

        $this->assertContains(
            ['country' => 'JO', 'currency' => 'JOD', 'currency_decimals' => 3, 'active' => true, 'is_default' => false],
            $answer->json('markets'),
        );
        $this->isTheRecorded('seller-markets', $answer->json());
    }

    /** The same market out of the register: both apps are told what they are told of one in the configuration, its name besides, and nothing of it while it is closed. */
    public function test_a_market_that_was_added_from_the_panel_is_told_as_one_of_the_configuration_is(): void
    {
        $countries = config('gcc.storefronts.countries');
        unset($countries['JO']);
        config(['gcc.storefronts.countries' => $countries, 'gcc.storefronts.currency.decimals.JOD' => null, 'gcc.storefronts.language.by_country.JO' => null, 'gcc.storefronts.lifecycle.opens_a_market' => true]);
        $languages = DB::table('business_settings')->where('type', 'language')->value('value');
        $this->buildTheRegisterOfMarkets();
        DB::table('business_settings')->where('type', 'language')->update(['value' => $languages]);
        Cache::flush();
        LocalisedSettings::forget();
        $this->addMarket([...$this->jordan(), 'default_language' => 'ar', 'languages' => null, 'names' => ['ar' => 'الأردن']]);
        $this->switchMarketScopesOn();
        foreach (['SA', 'KW', 'JO'] as $market) {
            $this->grantMarket(sellerId: self::SELLER, market: $market);
        }

        $this->assertNull(collect($this->getJson('/api/v1/storefronts')->json('storefronts'))->firstWhere('country', 'JO'), 'a customer is told nothing of a draft');
        $this->assertFalse(collect($this->sellerApi('GET', 'seller-center/markets')->json('markets'))->firstWhere('country', 'JO')['active'], 'a seller prepares products for it');

        $this->activateStorefrontFor('JO');
        app(MarketsAnOperatorHasOpened::class)->forget();
        Cache::flush();

        $itsName = ['name' => 'Jordan', 'names' => ['ar' => 'الأردن']];
        $ofJordan = static fn (array $entries): array => collect($entries)->firstWhere('country', 'JO');
        $whatItIs = static fn (array $answer): array => array_diff_key($ofJordan($answer['storefronts']), ['state' => 1, 'sellable' => 1]);
        $this->assertSame([...$whatItIs($this->recorded('storefronts')), ...$itsName], $whatItIs($this->getJson('/api/v1/storefronts')->assertOk()->json()));
        $recorded = $this->recorded('seller-markets');
        $recorded['markets'] = array_map(static fn (array $market): array => $market['country'] === 'JO' ? [...$market, ...$itsName] : $market, $recorded['markets']);
        $this->assertSame($recorded, $this->sellerApi('GET', 'seller-center/markets')->assertOk()->json());
        $this->assertSame($this->recorded('deep-link'), $this->getJson('/api/v1/deep-link/resolve?url=' . urlencode('https://shop.test/jo/products'))->assertOk()->json());
    }

    /** Two markets laid as drafts together: neither app is told of one that is a draft, and opening one does not open the other. */
    public function test_two_drafts_are_told_one_by_one_as_each_is_opened(): void
    {
        config(['gcc.storefronts.lifecycle.opens_a_market' => true]);
        $languages = DB::table('business_settings')->where('type', 'language')->value('value');
        $this->buildTheRegisterOfMarkets();
        DB::table('business_settings')->where('type', 'language')->update(['value' => $languages]);
        Cache::flush();
        LocalisedSettings::forget();
        $alike = ['default_language' => 'ar', 'languages' => null, 'postal_code_pattern' => null];
        $this->addMarket([...$this->egypt(), ...$alike, 'names' => ['ar' => 'مصر']]);
        $this->addMarket([...$this->egypt(), ...$alike, 'code' => 'SY', 'country' => 'SY', 'path' => 'sy', 'currency' => 'SYP', 'name' => 'Syria', 'names' => ['ar' => 'سوريا'], 'timezone' => 'Asia/Damascus',
            'phone' => ['country_code' => '963', 'national_length' => 9, 'trunk_zero' => true, 'pattern' => '/^9\d{8}$/']]);
        $told = fn (): array => array_column($this->getJson('/api/v1/storefronts')->assertOk()->json('storefronts'), 'currency', 'country');
        $before = $told();
        $this->assertSame([], array_intersect_key($before, ['EG' => 1, 'SY' => 1]));

        foreach (['EG' => 'EGP', 'SY' => 'SYP'] as $market => $currency) {
            $this->activateStorefrontFor($market);
            app(MarketsAnOperatorHasOpened::class)->forget();
            Cache::flush();
            $before[$market] = $currency;
            $this->assertEqualsCanonicalizing($before, $told());
            $path = strtolower($market);
            $this->assertSame($market, $this->getJson('/api/v1/deep-link/resolve?url=' . urlencode("https://shop.test/{$path}/products"))->assertOk()->json('storefront'));
        }
    }

    /** @return array<string, mixed> */
    private function recorded(string $name): array
    {
        return json_decode((string) file_get_contents(base_path(self::DIRECTORY . "/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $answer */
    private function isTheRecorded(string $name, array $answer): void
    {
        $path = base_path(self::DIRECTORY . "/{$name}.json");
        $rendered = json_encode($answer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";

        if (getenv('SEVENTH_MARKET_UPDATE') === '1') {
            is_dir(dirname($path)) || mkdir(dirname($path), recursive: true);
            file_put_contents($path, $rendered);
        }

        $this->assertStringEqualsFile($path, $rendered, 'both apps read this file: write it with SEVENTH_MARKET_UPDATE=1 and carry it to them');
    }
}
