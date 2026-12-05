<?php

namespace Tests\Feature\SalesChannels;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Amazon\AmazonConnector;
use App\Services\SalesChannels\ChannelAccountService;
use App\Services\SalesChannels\Noon\NoonConnector;
use App\Services\SalesChannels\Support\ChannelOperations;
use App\Services\SalesChannels\Trendyol\TrendyolConnector;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\TestCase;

/**
 * H2-V2, first criterion: each channel's listing requirements are readable per market.
 *
 * All three connectors implement `DescribesListingRequirements`, and the MARKET reaches each read only through the ACCOUNT it is asked
 * through: Amazon's marketplace id, Trendyol's seller and store, noon's signed-in partner. This pins that, per channel, and pins the
 * shape of each answer, because the point of the contract is that the requirement comes from the channel and is never invented here.
 *
 * noon is the honest exception and is asserted as one: its category request carries NO market of its own, so what makes the answer this
 * market's is the account that asked. A test that claimed otherwise would be claiming a per-market read noon does not offer.
 *
 * Every response is a fixture; no test here can reach a channel.
 */
class EachChannelsListingRequirementsAreReadThroughItsOwnAccountTest extends TestCase
{
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;

    private const LWA = 'https://api.amazon.com/auth/o2/token';

    private const SP = 'https://sellingpartnerapi-eu.amazon.com';

    private const SAUDI_MARKETPLACE = 'A17E79C6D8DWNP';

    private const EMIRATI_MARKETPLACE = 'A2VIGQ35RCS4UG';

    private const TRENDYOL = 'https://apigw.trendyol.com/integration';

    private const NOON = 'https://noon-api-gateway.noon.partners';

    private const NOON_LOGIN = self::NOON . '/identity/public/v1/api/login';

    private const NOON_ATTRIBUTES = self::NOON . '/content/v1/categories/attributes/list';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        Http::preventStrayRequests();
        Sleep::fake();
        Cache::flush();
        ChannelOperations::flush();
        config(['sales_channels.enabled' => true, 'sales_channels.external_writes_enabled' => true]);
    }

    public function test_amazon_is_asked_about_the_marketplace_of_the_account_that_asks(): void
    {
        Http::fake([
            self::LWA => Http::response(['access_token' => 'Atza|token', 'token_type' => 'bearer', 'expires_in' => 3600]),
            self::SP . '/definitions/2020-09-01/productTypes/*' => Http::response(['productType' => 'COSMETICS', 'required' => ['item_name', 'brand']]),
        ]);
        $amazon = app(AmazonConnector::class);

        $saudi = $this->amazonAccountOf([self::SAUDI_MARKETPLACE], 'A1SAUDI');
        $emirati = $this->amazonAccountOf([self::EMIRATI_MARKETPLACE], 'A1EMIRATI');

        $forSaudi = $amazon->listingRequirements($saudi, 'COSMETICS');
        $forEmirati = $amazon->listingRequirements($emirati, 'COSMETICS');

        $this->assertSame(['item_name', 'brand'], $forSaudi->required);
        $this->assertFalse($forSaudi->unknown);
        $this->assertFalse($forEmirati->unknown);

        $asked = array_map(
            static fn (Request $request): ?string => $request->data()['marketplaceIds'] ?? null,
            $this->sentTo('/definitions/2020-09-01/productTypes/'),
        );
        $this->assertSame([self::SAUDI_MARKETPLACE, self::EMIRATI_MARKETPLACE], $asked, 'the requirements of one market were read with another market\'s id');
    }

    public function test_a_product_type_amazon_could_not_describe_is_unknown_rather_than_nothing_required(): void
    {
        Http::fake([
            self::LWA => Http::response(['access_token' => 'Atza|token', 'token_type' => 'bearer', 'expires_in' => 3600]),
            self::SP . '/definitions/2020-09-01/productTypes/*' => Http::response(['productType' => 'COSMETICS'], 200),
        ]);

        $requirements = app(AmazonConnector::class)->listingRequirements($this->amazonAccountOf([self::SAUDI_MARKETPLACE], 'A1SAUDI'), 'COSMETICS');

        $this->assertTrue($requirements->unknown, 'an answer that named no requirement was read as a product that requires nothing');
        $this->assertSame([], $requirements->required);
    }

    public function test_amazon_is_not_asked_at_all_about_a_product_type_nobody_named(): void
    {
        Http::fake([self::LWA => Http::response(['access_token' => 'Atza|token', 'token_type' => 'bearer', 'expires_in' => 3600])]);

        $requirements = app(AmazonConnector::class)->listingRequirements($this->amazonAccountOf([self::SAUDI_MARKETPLACE], 'A1SAUDI'), '');

        $this->assertTrue($requirements->unknown);
        $this->assertSame([], $this->sentTo('/definitions/2020-09-01/productTypes/'));
    }

    public function test_trendyol_is_asked_through_the_seller_of_the_account_that_asks(): void
    {
        Http::fake([self::TRENDYOL . '/product/*' => Http::response(['id' => 411, 'name' => 'Vitaminler', 'categoryAttributes' => [[
            'attribute' => ['id' => 338, 'name' => 'Renk'], 'categoryAttributeValues' => [['id' => 1, 'name' => 'Mavi']],
            'required' => true, 'allowCustom' => false, 'varianter' => false, 'slicer' => false, 'allowMultipleAttributeValues' => false,
        ]]])]);
        $trendyol = app(TrendyolConnector::class);

        $saudi = $this->trendyolAccountOf('SA', '1111111');
        $emirati = $this->trendyolAccountOf('AE', '2222222');

        $forSaudi = $trendyol->listingRequirements($saudi, '411');
        $forEmirati = $trendyol->listingRequirements($emirati, '411');

        $this->assertSame(['Renk'], $forSaudi->required);
        $this->assertSame(['Renk'], $forEmirati->required);
        $this->assertContains('images', $forSaudi->alwaysRequired, 'the requirement every product carries was dropped');

        $hosts = array_map(static fn (Request $request): string => $request->url(), $this->sentTo('/product/categories/411/attributes'));
        $this->assertCount(2, $hosts, 'the second market\'s read was served from the first market\'s answer');
    }

    public function test_trendyol_is_never_asked_about_something_that_is_not_one_of_its_category_ids(): void
    {
        Http::fake([self::TRENDYOL . '/product/*' => Http::response(['id' => 411])]);

        $requirements = app(TrendyolConnector::class)->listingRequirements($this->trendyolAccountOf('SA', '1111111'), 'vitamins');

        $this->assertTrue($requirements->unknown);
        $this->assertSame([], $this->sentTo('/product/categories/'));
    }

    /**
     * noon's own read carries the category and nothing else. The market is the ACCOUNT's: its partner code, its project and its
     * warehouse country. This is recorded rather than asserted away, because it is what "per market" can mean for this channel today.
     */
    public function test_noon_carries_no_market_of_its_own_so_the_asking_account_is_what_makes_the_answer_this_markets(): void
    {
        Http::fake([
            self::NOON_LOGIN => Http::response('', 200, ['Set-Cookie' => 'noon_session=abc123; Path=/']),
            self::NOON_ATTRIBUTES => Http::response(['attributes' => [
                ['attribute_code' => 'ingredients', 'is_mandatory' => true],
                ['attribute_code' => 'scent', 'is_mandatory' => false],
            ]]),
        ]);

        $account = $this->noonAccount();
        $requirements = app(NoonConnector::class)->listingRequirements($account, 'beauty_skincare');

        $this->assertSame(['ingredients'], $requirements->required);
        $this->assertSame(['scent'], $requirements->optional);

        $asked = $this->sentTo('/categories/attributes/list');
        $this->assertCount(1, $asked);
        $this->assertSame(['category_code' => 'beauty_skincare'], $asked[0]->data(), 'noon\'s category read grew a market of its own, which the account no longer governs');
        $this->assertSame('sa', $account->setting('country_code'), 'the market of a noon read is the account\'s country and nothing else');
    }

    /** @param list<string> $marketplaceIds */
    private function amazonAccountOf(array $marketplaceIds, string $sellerId): SalesChannelAccount
    {
        $account = app(ChannelAccountService::class)->create(
            ['channel' => 'amazon', 'name' => 'Amazon ' . $sellerId, 'external_account_id' => $sellerId, 'currency' => 'SAR', 'settings' => ['region' => 'eu', 'marketplace_ids' => $marketplaceIds]],
            ['lwa_client_id' => 'amzn1.application-oa2-client.test', 'lwa_client_secret' => 'client-secret-xyz', 'refresh_token' => 'Atzr|refresh-token-abc'],
            adminId: 1,
        );

        return $this->switchOn($account, self::ALL_CAPABILITIES, true);
    }

    private function trendyolAccountOf(string $storefrontCode, string $sellerId): SalesChannelAccount
    {
        $account = app(ChannelAccountService::class)->create(
            ['channel' => 'trendyol', 'name' => 'Trendyol ' . $storefrontCode, 'external_account_id' => $sellerId, 'currency' => 'SAR', 'settings' => ['storefront_code' => $storefrontCode, 'integration_name' => 'PharmacyHub']],
            ['api_key' => 'key-abc-123', 'api_secret' => 'secret-xyz-789'],
            adminId: 1,
        );

        return $this->switchOn($account, self::ALL_CAPABILITIES, true);
    }

    /** @return list<Request> */
    private function sentTo(string $needle): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), $needle))->values()->map(fn (array $pair): Request => $pair[0])->all();
    }
}
