<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Http\Middleware\VerifyCsrfToken;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Seo\StorefrontSitemap;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\LaysMarketDrafts;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/**
 * What a visitor, an app and a search engine are answered of Iraq before it is opened, while it is open and after. The pages, their shell and their addresses
 * are the real ones; the state is written as the lifecycle writes it, and what the lifecycle asks before it does is {@see TheJourneyOfIraqTest}'s, and
 * so is the map for search engines, which names a market only once it may sell.
 */
class TheWebsiteOfIraqTest extends TestCase
{
    use LaysMarketDrafts;
    use OpensRealWebsitePages;

    private const PRODUCT = '/iq/product/lamp-iq';

    protected function setUp(): void
    {
        parent::setUp();
        if (!is_file(base_path(MarketDraftFile::FOLDER . '/markets.json'))) {
            $this->markTestSkipped('This shop prepares no market.');
        }
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.paths.enabled' => true, 'gcc.storefronts.lifecycle.opens_a_market' => true, 'gcc.storefronts.currency.enabled' => true]);
        $this->buildTheWebsite();
        $this->buildTheRegisterOfMarkets();
        $this->drafts()->lay(by: self::PERSON);
        DB::table('currencies')->insert(['name' => 'Dinar', 'symbol' => 'د.ع', 'code' => 'IQD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('categories')->insert(['id' => 10, 'name' => 'Lamps', 'slug' => 'lamps', 'parent_id' => 0, 'position' => 0]);
        DB::table('brands')->insert(['id' => 1, 'name' => 'Care', 'slug' => 'care', 'status' => 1]);
        foreach (['SA' => 10, 'IQ' => 25000] as $market => $price) {
            $this->insertProduct(id: $price, name: "Lamp of {$market}", category: 10, subCategory: null, extra: [
                'slug' => 'lamp-' . strtolower($market), 'unit_price' => $price, 'current_stock' => 5, 'brand_id' => 1, 'storefront_country' => $market,
            ]);
        }
        $this->bootTheWebsite();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    protected function tearDown(): void
    {
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function statesBeforeItIsOpened(): array
    {
        return ['a draft' => [StorefrontLifecycle::DRAFT], 'ready and not opened' => [StorefrontLifecycle::READY]];
    }

    #[DataProvider('statesBeforeItIsOpened')]
    public function test_before_it_is_opened_no_address_list_or_search_outside_the_panel_knows_it(string $state): void
    {
        $this->itIs($state);

        foreach (['/iq', self::PRODUCT, '/iq/contacts', '/product/lamp-iq'] as $address) {
            $this->assertNotSame(200, $this->get($address)->getStatusCode(), $address);
        }
        $this->post('/storefront', ['storefront' => 'IQ']);
        $shown = $this->get('/product/lamp-sa')->assertOk()->assertSee('Lamp of SA')->getContent();
        foreach (['/iq', 'value="IQ"', 'IQD', 'Lamp of IQ', 'العراق'] as $trace) {
            $this->assertStringNotContainsString($trace, $shown);
        }
        $this->assertStringNotContainsString('Lamp of IQ', $this->get('/products?name=Lamp&data_from=search')->getContent());
        $this->assertStringNotContainsString('IQ', $this->getJson('/api/v1/storefronts')->assertOk()->getContent());
        $this->assertStringNotContainsString('Lamp of IQ', $this->withHeader('X-Storefront', 'IQ')->getJson('/api/v1/products/latest?limit=10&offset=1&guest_id=1')->assertOk()->getContent());
    }

    public function test_once_open_a_link_to_a_product_opens_it_in_dinars_and_the_visitor_stays_until_leaving(): void
    {
        $this->itIs(StorefrontLifecycle::ACTIVE);

        $page = $this->get(self::PRODUCT)->assertOk()->assertSee('Lamp of IQ')->assertSee('25,000')->assertDontSee('25,000.000')->getContent();
        $this->assertStringContainsString('/iq/', $page);
        $this->assertStringNotContainsString('Lamp of SA', $page);
        $this->assertNotSame(200, $this->get('/iq/product/lamp-sa')->getStatusCode(), 'a product of Saudi Arabia has no page and no price here');

        $this->post('/storefront', ['storefront' => 'IQ'])->assertRedirect();
        $this->get('/product/lamp-iq')->assertOk()->assertSee('Lamp of IQ');
        $this->post('/storefront', ['storefront' => 'SA'])->assertRedirect();
        $this->get('/product/lamp-sa')->assertOk()->assertSee('Lamp of SA')->assertDontSee('25,000');
        $this->assertNotSame(200, $this->get('/product/lamp-iq')->getStatusCode());

        $this->assertSame(['/iq', self::PRODUCT], array_map(static fn (array $entry): string => (string) parse_url($entry['loc'], PHP_URL_PATH), app(StorefrontSitemap::class)->entriesOf('IQ')));
    }

    public function test_stopped_to_be_looked_at_its_pages_stay_and_nothing_is_sold(): void
    {
        $this->itIs(StorefrontLifecycle::PAUSED, StorefrontLifecycle::BROWSE_ONLY);
        $this->get(self::PRODUCT)->assertOk()->assertSee('Lamp of IQ');
        $this->assertFalse(app(StorefrontLifecycle::class)->isOpenForSale('IQ'));

        $this->itIs(StorefrontLifecycle::PAUSED, StorefrontLifecycle::MAINTENANCE);
        $this->get(self::PRODUCT)->assertStatus(503);
        $this->get('/product/lamp-sa')->assertOk();
    }

    private function itIs(string $state, ?string $mode = null): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => StorefrontLifecycle::settingName('IQ')], ['value' => json_encode([
            'state' => $state, 'mode' => $mode, 'changed_by' => self::PERSON, 'changed_at' => now()->toIso8601String(),
        ])]);
        clearWebConfigCacheKeys();
        StorefrontCatalog::flush();
        $this->app->forgetScopedInstances();
    }
}
