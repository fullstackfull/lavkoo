<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\AuctionMarkets;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsApiConfigWorld;
use Tests\Support\StandsInForTheAuctionAddon;

/**
 * Auctions are offered in the countries the operator names and nowhere else (axis-b:29, B-02).
 *
 * The add-on is not in this repository, so its pages are stood in for by routes that carry the group its own routes carry and nothing more: whether a
 * shopper is let through is then decided by the platform alone. The links to them are the platform's own, and so is the answer the app starts from.
 */
class AuctionsAreOfferedOnlyInTheirMarketsTest extends ApiAddressTestCase
{
    use BuildsApiConfigWorld;
    use StandsInForTheAuctionAddon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildApiConfigWorld();
        $this->theThreeWaysToPayTheAnswerReports();
        DB::table('business_settings')->insert([
            ['type' => 'auction_feature_status', 'value' => '1'],
            ['type' => 'active_auction_for_customer', 'value' => '1'],
        ]);
        Cache::flush();
        $this->publishTheAuctionAddon();
        $this->standInForThePagesOfTheAddon();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true]);
    }

    protected function tearDown(): void
    {
        $this->withdrawTheAuctionAddon();

        parent::tearDown();
    }

    /** @return array<string, array{list<string>, array<string, bool>}> what the operator named, and who is offered auctions then */
    public static function whatTheOperatorNames(): array
    {
        return [
            'nothing: the default storefront alone' => [[], ['SA' => true, 'KW' => false, 'AE' => false]],
            'the country it is sold in' => [['kw '], ['SA' => false, 'KW' => true, 'AE' => false]],
            'two countries' => [['SA', 'AE'], ['SA' => true, 'KW' => false, 'AE' => true]],
            'no country of the platform' => [['ZZ'], ['SA' => true, 'KW' => false, 'AE' => false]],
        ];
    }

    #[DataProvider('whatTheOperatorNames')]
    public function test_a_market_is_offered_auctions_when_it_is_named(array $named, array $offered): void
    {
        config(['gcc.storefronts.auctions.countries' => $named]);

        foreach ($offered as $market => $isOffered) {
            $this->serve($market);
            $this->assertSame($isOffered, app(AuctionMarkets::class)->areOfferedHere(), $market);
            $this->assertSame($isOffered ? '1' : null, $this->theFeatureAsRead(), "{$market}: what the header, the home page and the profile read");
        }
    }

    /** @return array<string, array{string, bool}> an address of the add-on, and whether it is a page for shoppers that a market may not be offered */
    public static function addresses(): array
    {
        return [
            'the list on the website' => ['/auction/list', true],
            'a page of a customer' => ['/customer/auction/my-bids', true],
            'the list in the app' => ['/api/v1/auction/list', true],
            'a customer in the app' => ['/api/v1/customer/auction/bids', true],
            'the page a payer comes back to' => ['/auction/claim/paid', false],
            'the panel of the administrator' => ['/admin/auction/list', false],
            'the panel of a seller' => ['/vendor/auction/list', false],
            'an address that only contains the word' => ['/api/v1/products/auctioned', false],
        ];
    }

    #[DataProvider('addresses')]
    public function test_an_auction_page_is_not_there_in_a_market_that_is_not_offered_it(string $address, bool $isNarrowed): void
    {
        $this->get($address, ['X-Storefront' => 'SA'])->assertOk();

        $answer = $this->get($address, ['X-Storefront' => 'KW'])->assertStatus($isNarrowed ? 404 : 200);
        if ($isNarrowed && str_starts_with($address, '/api/')) {
            $answer->assertJsonPath('errors.0.code', 'auction');
        }

        config(['gcc.storefronts.auctions.countries' => ['KW']]);
        $this->get($address, ['X-Storefront' => 'KW'])->assertOk();

        config(['gcc.storefronts.auctions.countries' => [], 'gcc.storefronts.enabled' => false]);
        $this->get($address, ['X-Storefront' => 'KW'])->assertOk();
    }

    /** The app shows its auctions by two answers of `config`. Everything else of the answer is the same with the setting and without it. */
    public function test_the_app_is_told_of_auctions_only_where_they_are_offered(): void
    {
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
        $offered = fn (string $market): array => array_values(array_intersect_key(
            $this->getJson('/api/v1/config', ['X-Storefront' => $market])->assertOk()->json(),
            ['auction_feature_status' => 1, 'active_auction_for_customer' => 1],
        ));

        $this->assertEquals(['1', true], $offered('SA'));
        $this->assertSame([null, false], $offered('KW'));

        config(['gcc.storefronts.enabled' => false]);
        $this->assertEquals(['1', true], $offered('KW'), 'while storefronts are off nothing is narrowed');
    }

    /** The list of the rooms of the account asks the add-on's helper, which knows no market, so the page asks for the market beside it; it is the one place that does. */
    public function test_every_link_to_the_auctions_asks_the_feature_or_the_market(): void
    {
        $profile = (string) file_get_contents($this->basePathOfTheTree() . '/resources/themes/default/web-views/partials/_account-doors.blade.php');

        $this->assertStringContainsString("shouldShowAuctionMenu() && app(\\App\\Services\\Storefront\\AuctionMarkets::class)->areOfferedHere()", $profile);
        $this->assertSame(1, substr_count($profile, 'shouldShowAuctionMenu()'));
    }

    /** A panel serves no storefront: an administrator reads the feature as it is set, whatever the default storefront is offered. */
    public function test_a_panel_reads_the_feature_as_it_is_set(): void
    {
        config(['gcc.storefronts.auctions.countries' => ['KW']]);
        $this->app->forgetInstance(StorefrontContext::class);

        $this->assertTrue(app(AuctionMarkets::class)->areOfferedHere());
        $this->assertSame('1', $this->theFeatureAsRead());
    }

    private function serve(string $market): void
    {
        $this->app->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: $market));
    }

    private function theFeatureAsRead(): ?string
    {
        $value = getWebConfig(name: 'auction_feature_status');

        return $value === null ? null : (string) $value;
    }

    private function standInForThePagesOfTheAddon(): void
    {
        foreach (['auction/list', 'customer/auction/my-bids', 'admin/auction/list', 'vendor/auction/list'] as $page) {
            Route::middleware('web')->get($page, static fn (): string => 'an auction page');
        }
        Route::middleware('web')->get('auction/claim/paid', static fn (): string => 'paid')->name('auction.claim.payment.success');
        foreach (['auction/list', 'customer/auction/bids', 'products/auctioned'] as $page) {
            Route::middleware('api')->get("api/v1/{$page}", static fn (): array => ['auctions' => []]);
        }
        Route::getRoutes()->refreshNameLookups();
    }
}
