<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Models\ProviderProductMapping;
use App\Models\ProviderSyncState;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressText;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\ProviderCityCountry;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderMappingService;
use App\Services\Fulfillment\Providers\M5azn\M5aznFieldMaps;
use App\Services\Fulfillment\Providers\TorodPoint\TorodCityResolver;
use App\Services\Fulfillment\Readiness\GoLiveItem;
use App\Services\Fulfillment\Readiness\GoLiveReadiness;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use App\Services\Fulfillment\Verification\EvidenceStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAddressSchema;

/**
 * What an account of a carrier says is about that account's own goods, cities and state, and is written on the products of the shops it serves
 * and nowhere else: its own country's, and for the platform-wide account every country's that has no account of its own.
 *
 * Both accounts number everything from the same beginning -- item 1421521 and city 41125 exist in each and are different things -- so a list kept
 * or read by the carrier's name alone would mix two companies' stock, prices and cities without any one of its rows being wrong.
 */
class EachAccountKeepsItsOwnListsTest extends CourierShipmentsTestCase
{
    use BuildsAddressSchema;

    private const TOROD = ProviderCode::TorodPoint;

    private const PLATFORM_WIDE = ProviderConnectionManager::PLATFORM_WIDE;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheKuwaitiShop();
    }

    protected function tearDown(): void
    {
        AddressSchema::flush();
        File::deleteDirectory(storage_path('app/fulfillment-evidence'));

        parent::tearDown();
    }

    public function test_stock_is_written_on_the_products_of_the_shops_an_account_serves_and_on_no_other(): void
    {
        $sharedLists = ['m5azn' => self::SECRETS['m5azn_email'], 'torod_point' => '714'];
        foreach (['m5azn' => 31, 'torod_point' => 32] as $provider => $productId) {
            $this->mappedProduct(ProviderCode::from($provider), $productId, product: ['storefront_country' => 'KW'], mapping: ['external_id' => '77', 'external_sku' => 'KW77']);
            $this->catalogueOf[$sharedLists[$provider]][1] = ['id' => 77, 'name' => 'Zinc', 'sku' => 'KW77', 'quantity' => 3];
        }
        $this->readTheStock();
        $this->assertSame([11 => 40, 12 => 25, 31 => 3, 32 => 3], $this->stock(), 'the shared account serves every shop whose country has none of its own');

        $this->openTheKuwaitiAccounts();
        foreach ($sharedLists as $list) {
            $this->catalogueOf[$list][0]['quantity'] = 12;
            $this->catalogueOf[$list][1]['quantity'] = 8;
        }
        $this->travel(1)->hours();
        $this->readTheStock();

        $this->assertSame([11 => 12, 12 => 12, 21 => 7, 22 => 9, 31 => 3, 32 => 3], $this->stock(), 'it no longer says how much Kuwait has once Kuwait has an account, and Kuwait\'s says nothing of the Kingdom\'s');
    }

    public function test_an_import_fills_the_shop_of_the_account_at_that_shops_prices(): void
    {
        config([ProductCodeScope::FLAG => true]);
        $this->openTheKuwaitiAccounts();
        foreach ([[self::PLATFORM_WIDE, self::SECRETS['m5azn_email'], 'Riyadh', 10.5], ['KW', self::KUWAITI_SECRETS['m5azn_email'], 'Kuwait', 1.255]] as [$country, $seller, $city, $price]) {
            $item = ['id' => 300, 'name' => "Zinc of {$city}", 'sku' => 'Z300', 'quantity' => 5, 'price' => $price];
            $this->catalogueOf[$seller] = [$item];
            $this->productsAreImportedFrom($country, $item, ['retail_price' => 'price']);
        }

        $this->artisan('fulfillment:sync', ['provider' => 'm5azn', '--only' => 'products'])->assertSuccessful();

        $imported = DB::table('products')->where('name', 'like', 'Zinc%')->orderBy('name')->get()->map(static fn (object $product): array => [
            $product->name, $product->storefront_country, app(ProviderCurrency::class)->forMarket($product->storefront_country)->fromStored($product->unit_price), (int) $product->current_stock,
        ])->all();
        $this->assertSame([['Zinc of Kuwait', 'KW', 1.255, 5], ['Zinc of Riyadh', 'SA', 10.5, 5]], $imported, 'one number and one code, and two products');
    }

    /**
     * Kuwait's product was matched in the shared list while Kuwait had no account of its own, and the match is there still. What the shared
     * account charges is no longer what Kuwait's product costs or sells for, whichever money the platform says a courier is paid in.
     */
    #[DataProvider('eachRuleForTheCouriersMoney')]
    public function test_the_prices_an_account_reports_are_written_on_the_products_of_the_shops_it_serves_and_on_no_other(string $rule): void
    {
        config(['fulfillment.settlement_currency' => $rule]);
        $this->mappedProduct(ProviderCode::M5azn, 31, product: ['storefront_country' => 'KW', 'unit_price' => 2.5], mapping: [
            'external_id' => '77', 'external_sku' => 'KW77', 'supplier_cost' => 1, 'supplier_retail_price' => 2,
        ]);
        $this->openTheKuwaitiAccounts();
        $item = ['id' => 77, 'name' => 'Zinc', 'sku' => 'KW77', 'quantity' => 3, 'price' => 10.5, 'cost' => 8];
        $this->catalogueOf[self::SECRETS['m5azn_email']] = [$item, ['id' => 1947201, 'name' => 'Vitamin C 1000mg', 'sku' => 'VC1000', 'quantity' => 40, 'price' => 33, 'cost' => 21]];
        $this->productsAreImportedFrom(self::PLATFORM_WIDE, $item, ['retail_price' => 'price', 'cost' => 'cost'], ['price_policy' => 'supplier_retail']);
        $products = DB::table('products')->count();

        $this->artisan('fulfillment:sync', ['provider' => 'm5azn', '--only' => 'products'])->assertSuccessful();

        $this->assertSame([33.0, 21.0, 33.0], $this->whatM5aznLeftOn(11), 'the Saudi product of the same list follows it');
        $this->assertSame([2.5, 1.0, 2.0], $this->whatM5aznLeftOn(31));
        $this->assertSame([11], DB::table('provider_price_changes')->distinct()->pluck('product_id')->map(intval(...))->all());
        $this->assertSame($products, DB::table('products')->count(), 'and no second product is made of the item');
        $staged = ProviderCatalogItem::where('external_id', '77')->sole();
        $this->assertSame([ProviderCatalogItem::STATUS_NEEDS_REVIEW, 'provider_account_does_not_serve_this_product'], [$staged->status, $staged->note]);
    }

    /** @return array<string, array{string}> */
    public static function eachRuleForTheCouriersMoney(): array
    {
        return ['as the platform is configured' => [WhatACourierIsPaidIn::AS_CONFIGURED_TODAY], 'the order\'s own market' => [WhatACourierIsPaidIn::THE_ORDERS_MARKET]];
    }

    /** The warehouse's items are matched to the products of the shop whose goods that warehouse holds. */
    public function test_an_item_is_matched_under_the_account_that_lists_it_to_a_product_of_its_own_shop(): void
    {
        $this->openTheKuwaitiAccounts();
        $this->artisan('fulfillment:sync', ['--only' => 'products'])->assertSuccessful();
        $this->assertSame(['' => 'Sun Block', 'KW' => 'Lip Balm'], ProviderCatalogItem::where('provider', 'torod_point')->where('external_id', '1421521')->pluck('name', 'country')->sortKeys()->all());
        // Kuwait's product was matched in the shared list before Kuwait had an account, and what that warehouse counts and charges is on the match.
        $match = ProviderProductMapping::where('product_id', self::KUWAITI_PRODUCTS['torod_point'])->sole();
        $match->update(['country' => self::PLATFORM_WIDE, 'external_id' => '999', 'provider_stock' => 40, 'supplier_cost' => 9.5]);
        $item = ProviderCatalogItem::where('provider', 'torod_point')->where('country', 'KW')->value('id');
        $approve = fn (int $productId) => $this->post(route('admin.fulfillment-providers.torod.approve', ['account' => 'KW']), ['catalog_item_id' => $item, 'product_id' => $productId])->assertRedirect();

        $approve(self::PRODUCTS['torod_point']['product']);
        $this->assertStringContainsString(translate('provider_account_does_not_serve_this_product'), json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->assertSame([''], $this->accountsWhoseListHolds('1421521'));

        $approve(self::KUWAITI_PRODUCTS['torod_point']);
        $this->assertSame(['', 'KW'], $this->accountsWhoseListHolds('1421521'), 'one number, matched in each list to that country\'s own product');
        $this->assertSame([12, 22], ProviderProductMapping::where('external_id', '1421521')->where('status', MappingStatus::Approved->value)->orderBy('country')->pluck('product_id')->map(intval(...))->all());
        $this->assertSame([null, null], [$match->refresh()->provider_stock, $match->supplier_cost], 'the figures of the other warehouse are not this one\'s');
    }

    /**
     * An order stays with the account it was placed under, and so does the item it was placed for. Its product is matched to another item since, in
     * the list of its country's own account or in the same one, and how many of THAT one are left is no reason to hold a parcel of this one.
     */
    #[DataProvider('eachCarrier')]
    public function test_a_parcel_waits_for_the_stock_of_its_own_accounts_item_and_of_no_other(ProviderCode $carrier): void
    {
        config(["fulfillment.providers.{$carrier->value}.routes" => ['SA:SA', 'SA:KW', 'KW:KW']]);
        app(ProviderConnectionManager::class)->save(provider: $carrier, enabled: null, baseUrl: null, settings: [WhatACourierIsPaidIn::SETTLEMENT_CURRENCIES => ['SAR', 'KWD']]);
        $this->cityOfTheCarrier(externalId: '50001', arabic: 'السالمية', english: 'Salmiya', region: '77', country: self::PLATFORM_WIDE);
        $figures = ['external_sku' => 'KW77', 'provider_stock_synced_at' => now()];
        $moved = $this->mappedProduct($carrier, 31, product: ['storefront_country' => 'KW'], mapping: ['external_id' => '77', 'provider_stock' => 50] + $figures);
        $soldOut = $this->mappedProduct($carrier, 32, product: ['storefront_country' => 'KW'], mapping: ['external_id' => '78', 'provider_stock' => 0] + $figures);
        $sameNumber = $this->mappedProduct($carrier, 33, product: ['storefront_country' => 'KW'], mapping: ['external_id' => '79', 'provider_stock' => 50] + $figures);
        $sameList = $this->mappedProduct($carrier, 34, product: ['storefront_country' => 'KW'], mapping: ['external_id' => '80', 'provider_stock' => 50] + $figures);
        $orders = [6701 => $moved, 6702 => $soldOut, 6703 => $sameNumber, 6704 => $sameList];
        foreach ($orders as $orderId => $mapping) {
            $this->orderOf('KW', $carrier, $orderId, total: 30.125, productId: $mapping->product_id);
        }

        $this->openTheKuwaitiAccounts();
        $theirs = app(ProviderConnectionManager::class)->config($carrier, 'KW');
        $theirList = $carrier === self::TOROD ? self::KUWAITI_COMPANY : self::KUWAITI_SECRETS['m5azn_email'];
        foreach ([[$moved, '88'], [$sameNumber, '79']] as [$mapping, $item]) {
            app(ProviderMappingService::class)->approve(
                provider: $carrier, productId: $mapping->product_id, variantKey: '', externalId: $item, externalSku: "KW{$item}", account: $theirs,
            );
            $this->catalogueOf[$theirList][] = ['id' => (int) $item, 'name' => 'Zinc', 'sku' => "KW{$item}", 'quantity' => 0];
        }
        $this->readTheStock();
        $this->assertSame([0, 0], [$moved->refresh()->provider_stock, $sameNumber->refresh()->provider_stock]);
        $sameList->update(['external_id' => '89', 'external_sku' => 'KW89', 'provider_stock' => 0]);
        $this->sweep();

        $answers = array_map(fn (int $orderId): array => $this->shipmentOf($orderId, $carrier)->only(['status', 'hold_reason', 'fulfillment_account_country']), array_keys($orders));
        $sent = ['status' => FulfillmentStatus::Submitted, 'hold_reason' => null, 'fulfillment_account_country' => self::PLATFORM_WIDE];
        $this->assertEquals([$sent, ['status' => FulfillmentStatus::Held, 'hold_reason' => HoldReason::STOCK_UNAVAILABLE] + $sent, $sent, $sent], $answers);
        $bodies = collect($this->wire)->where('method', 'POST')->pluck('body')->implode("\n");
        $this->assertStringContainsString('77', $bodies);
        $this->assertStringNotContainsString('KW88', $bodies, 'the item it was placed for is the one that is sent');
        $this->assertStringNotContainsString('KW89', $bodies);
    }

    /** @return array<string, array{ProviderCode}> */
    public static function eachCarrier(): array
    {
        return collect(ProviderCode::cases())->mapWithKeys(static fn (ProviderCode $carrier): array => [$carrier->value => [$carrier]])->all();
    }

    /**
     * The carrier numbers the cities of each list from the beginning, so the city it calls 50001 in Kuwait's own list is not the one it calls
     * 50001 in the shared one until a person says so -- and once a person has said so, parcels go there.
     */
    public function test_a_city_with_the_same_number_in_a_countrys_own_list_is_matched_again_and_then_used(): void
    {
        $this->createLegacyAddressTables();
        $this->runAddressMigrations();
        (require database_path('migrations/2027_02_22_100100_keep_each_accounts_lists_apart.php'))->up();
        AddressSchema::flush();
        [$salmiya, $jahra, $hawally] = $this->citiesOfKuwait(['السالمية' => 'Salmiya', 'الجهراء' => 'Jahra', 'حولي' => 'Hawally']);
        $this->cityOfTheCarrier(externalId: '50001', arabic: 'السالمية', english: 'Salmiya', region: '77', country: self::PLATFORM_WIDE);
        $this->cityOfTheCarrier(externalId: '50002', arabic: 'الجهراء', english: 'Jahra', region: '77', country: self::PLATFORM_WIDE);
        $this->cityOfTheCarrier(externalId: '50003', arabic: 'حولي', english: 'Hawally', region: '77', country: self::PLATFORM_WIDE);
        $this->decide('approve', $salmiya, '50001', page: self::PLATFORM_WIDE);
        $this->decide('approve', $jahra, '50002', page: self::PLATFORM_WIDE);
        $this->decide('reject', $hawally, '50003', page: self::PLATFORM_WIDE);
        $this->assertSame(['50001', '50002', null], $this->whereParcelsGo(self::PLATFORM_WIDE, [$salmiya, $jahra, $hawally]));

        $this->openTheKuwaitiAccounts();
        foreach (['50001' => ['السالمية', 'Salmiya'], '50002' => ['الجهراء', 'Jahra'], '50003' => ['حولي', 'Hawally']] as $number => [$arabic, $english]) {
            $this->cityOfTheCarrier(externalId: (string) $number, arabic: $arabic, english: $english, region: '7', country: 'KW');
        }
        app(ProviderCityCountry::class)->forget();
        $this->assertSame([null, null, null], $this->whereParcelsGo('KW', [$salmiya, $jahra, $hawally]));

        $match = ProviderCityMapping::where('address_city_id', $salmiya)->sole();
        $answer = $this->decide('approve', $salmiya, '50001', page: 'KW');
        $this->assertStringContainsString(translate('city_mapping_city_already_approved'), $answer, 'a match nobody named is never replaced, and nobody is told it was');
        $this->assertSame([null], $this->whereParcelsGo('KW', [$salmiya]));

        $this->decide('approve', $salmiya, '50001', page: 'KW', replacing: $match->id);
        $retired = ProviderCityMapping::where('address_city_id', $jahra)->value('id');
        $this->post(route('admin.fulfillment-providers.torod.cities.retire', ['mapping' => $retired, 'account' => 'KW']))->assertRedirect();
        $this->decide('approve', $jahra, '50002', page: 'KW');
        $this->decide('reject', $hawally, '50003', page: 'KW');
        $this->assertSame(['50001', '50002', null], $this->whereParcelsGo('KW', [$salmiya, $jahra, $hawally]));

        $kept = ProviderCityMapping::whereIn('address_city_id', [$salmiya, $jahra, $hawally])->orderBy('address_city_id')->get();
        $this->assertSame(['KW', 'KW', 'KW'], $kept->map(static fn (ProviderCityMapping $row): string => $row->listOfItsCity())->all());
        $this->assertSame([['approved', 'retired', 'approved'], ['approved', 'retired', 'approved'], ['rejected', 'rejected']], $kept->map(
            static fn (ProviderCityMapping $row): array => array_column($row->evidence['decisions'], 'decision'),
        )->all(), 'what was decided about the pair before is still told');
    }

    /** A city with a match made in another list is offered on the page as a city to match, with the match it would replace named in the form. */
    public function test_the_page_offers_the_city_of_the_countrys_own_list_beside_a_match_of_another(): void
    {
        $this->createLegacyAddressTables();
        $this->runAddressMigrations();
        (require database_path('migrations/2027_02_22_100100_keep_each_accounts_lists_apart.php'))->up();
        AddressSchema::flush();
        [$salmiya] = $this->citiesOfKuwait(['السالمية' => 'Salmiya']);
        ProviderCity::where('external_id', '41125')->update(['name_ar' => 'السالمية', 'name_en' => 'Salmiya']);
        $this->decide('approve', $salmiya, '41125', page: self::PLATFORM_WIDE);
        $this->openTheKuwaitiAccounts();
        app(ProviderCityCountry::class)->forget();
        $this->orderOf('KW', self::TOROD, 6801, total: 30.125, order: ['shipping_address_data' => json_encode(['city_id' => $salmiya] + self::anAddressInKuwait())]);
        $this->sweep();

        $held = $this->shipmentOf(6801, self::TOROD);
        $this->assertSame([HoldReason::CITY_UNMAPPED, 'KW'], [$held->hold_reason, $held->fulfillment_account_country]);
        $block = $this->get(route('admin.fulfillment-providers.torod.matching', ['account' => 'KW']))->assertOk()->viewData('cityReview')['cities'][0];
        $this->assertSame([$salmiya, 1, null], [$block['city']->id, count($block['candidates']), $block['candidates'][0]['status']]);
        $this->assertSame(ProviderCityMapping::where('address_city_id', $salmiya)->value('id'), $block['approved']->id);
    }

    public function test_the_cities_of_one_account_are_read_judged_and_kept_apart_from_anothers(): void
    {
        $this->createLegacyAddressTables();
        $this->runAddressMigrations();
        (require database_path('migrations/2027_02_22_100100_keep_each_accounts_lists_apart.php'))->up();
        AddressSchema::flush();
        $this->openTheKuwaitiAccounts();
        config(['fulfillment.providers.torod_point.cities.complete_floor' => 1]);
        $this->cityOfTheCarrier(externalId: '41199', arabic: 'مدينة', english: 'No longer served', region: '1335', country: '');
        $this->cityOfTheCarrier(externalId: '41199', arabic: 'الجهراء', english: 'Jahra', region: '77', country: 'KW');
        $this->citiesOf = [
            '714' => [['id' => 41125, 'arabicName' => 'الرياض', 'englishName' => 'Riyadh', 'regionId' => 1335], ['id' => 41126, 'arabicName' => 'جدة', 'englishName' => 'Jeddah', 'regionId' => 1336]],
            self::KUWAITI_COMPANY => [['id' => 41125, 'arabicName' => 'السالمية', 'englishName' => 'Salmiya', 'regionId' => 77], ['id' => 41199, 'arabicName' => 'الجهراء', 'englishName' => 'Jahra', 'regionId' => 77]],
        ];

        $this->artisan('fulfillment:sync', ['provider' => 'torod_point', '--only' => 'cities'])->assertSuccessful();

        $kept = static fn (string $country): array => ProviderCity::where('country', $country)->orderBy('external_id')->get()
            ->mapWithKeys(static fn (ProviderCity $city): array => [$city->external_id => $city->name_en . ($city->missing_since === null ? '' : ' (missing)')])->all();
        $this->assertSame(['41125' => 'Riyadh', '41126' => 'Jeddah', '41199' => 'No longer served (missing)'], $kept(self::PLATFORM_WIDE));
        $this->assertSame(['41125' => 'Salmiya', '41199' => 'Jahra'], $kept('KW'));
        $this->assertEquals(['' => 2, 'KW' => 2], DB::table('provider_city_sync_runs')->orderBy('country')->pluck('distinct_ids', 'country')->all());
    }

    /** One account that cannot be reached is that account's failure: the other is read in the same run, and its record says it is well. */
    public function test_an_account_that_cannot_be_read_is_nobody_elses_failure(): void
    {
        $this->openTheKuwaitiAccounts();
        $this->warehouseIsDownFor = [self::KUWAITI_COMPANY];

        $this->artisan('fulfillment:sync', ['provider' => 'torod_point'])->expectsOutputToContain('torod_point products: ok')->assertFailed();

        $lastWord = ProviderSyncState::where('provider', 'torod_point')->whereIn('capability', ['products', 'inventory'])->orderBy('country')->orderBy('capability')->get()
            ->map(static fn (ProviderSyncState $state): string => trim("{$state->country} {$state->capability} ") . ($state->last_error === null ? ' ok' : ' failed'))->all();
        $this->assertSame(['inventory ok', 'products ok', 'KW inventory failed', 'KW products failed'], $lastWord);
        $this->assertSame(25, $this->stock()[self::PRODUCTS['torod_point']['product']]);
    }

    /** What one company's account has proved -- its maps, its verification run, its first accepted order -- says nothing about another's. */
    public function test_what_one_account_has_proved_is_no_proof_for_another(): void
    {
        $this->openTheKuwaitiAccounts();
        app(ProviderConnectionManager::class)->save(
            provider: self::TOROD, enabled: true, baseUrl: 'https://bahrain-wh.logestechs.com/api', settings: ['company_id' => '973'],
            secrets: ['fulfillment_username' => 'bh', 'fulfillment_password' => 'bh'], country: 'BH',
        );
        $this->orderOf('KW', self::TOROD, 6601, total: 30.125);
        $this->sweep();
        $asked = $this->during(fn () => $this->artisan('fulfillment:verify', ['provider' => 'torod_point', '--country' => 'KW'])->run())['requests'];

        $this->assertNotSame([], $asked);
        $this->assertSame([self::KUWAITI_COMPANY], collect($asked)->pluck('headers.company-id')->unique()->values()->all(), 'the run asked Kuwait\'s account and no other');
        $evidence = app(EvidenceStore::class);
        $this->assertSame([0, 1, 0], array_map(static fn (string $country): int => count($evidence->recent('torod_point', country: $country)), [self::PLATFORM_WIDE, 'KW', 'BH']));
        $run = $evidence->recent('torod_point', country: 'KW')[0]['run_id'];
        $this->assertNotNull($evidence->path('torod_point', $run, country: 'KW'));
        $this->assertNull($evidence->path('torod_point', $run));

        $met = array_map($this->whatIsMetFor(...), [self::PLATFORM_WIDE => self::PLATFORM_WIDE, 'KW' => 'KW', 'BH' => 'BH']);
        $this->assertSame(['field_maps_verified' => true, 'products_ready' => true, 'first_order_accepted' => false], $met[self::PLATFORM_WIDE]);
        $this->assertSame(['field_maps_verified' => true, 'products_ready' => true, 'first_order_accepted' => true], $met['KW']);
        $this->assertSame(['field_maps_verified' => false, 'products_ready' => false, 'first_order_accepted' => false], $met['BH']);
    }

    /** @return array<string, bool> */
    private function whatIsMetFor(string $country): array
    {
        $report = app(GoLiveReadiness::class)->report(provider: self::TOROD, account: ProviderAccount::ofCountry(provider: self::TOROD, country: $country));

        return collect($report->items)->keyBy('key')->only(['field_maps_verified', 'products_ready', 'first_order_accepted'])
            ->map(static fn (GoLiveItem $item): bool => $item->status === GoLiveItem::MET)->all();
    }

    /** @param array<string, string> $prices where the account's list states them */
    private function productsAreImportedFrom(string $country, array $item, array $prices, array $settings = []): void
    {
        DB::table('categories')->insertOrIgnore(['id' => 1, 'name' => 'Vitamins', 'slug' => 'vitamins']);
        app(ProviderConnectionManager::class)->save(
            provider: ProviderCode::M5azn, enabled: null, baseUrl: null, settings: $settings + ['import_enabled' => true, 'default_category_id' => 1], country: $country,
        );
        $paths = ['id' => 'id', 'name' => 'name', 'sku' => 'sku', 'stock' => 'quantity'] + $prices;
        $maps = app(FieldMapStore::class)->forAccount(ProviderAccount::ofCountry(provider: ProviderCode::M5azn, country: $country));
        $maps->save(ProviderCode::M5azn, M5aznFieldMaps::CATALOG, $paths, null);
        $this->assertSame([], $maps->verify(ProviderCode::M5azn, M5aznFieldMaps::CATALOG, [$item], array_keys($paths)));
    }

    /** @return array{float, float, float} the selling price of our product, and the cost and the retail price on its match */
    private function whatM5aznLeftOn(int $productId): array
    {
        $match = ProviderProductMapping::where('product_id', $productId)->sole();

        return [(float) DB::table('products')->where('id', $productId)->value('unit_price'), (float) $match->supplier_cost, (float) $match->supplier_retail_price];
    }

    /**
     * @param array<string, string> $names Arabic to English
     * @return list<int>
     */
    private function citiesOfKuwait(array $names): array
    {
        $about = static fn (string $arabic, string $english): array => [
            'name_ar' => $arabic, 'name_en' => $english, 'normalized_ar' => AddressText::key($arabic), 'normalized_en' => AddressText::key($english),
            'is_active' => true, 'source' => 'test', 'created_at' => now(), 'updated_at' => now(),
        ];
        $region = DB::table('address_regions')->insertGetId(['country_code' => 'KW', 'code' => 'KW-HA', 'sort_order' => 1, 'source_ref' => '1'] + $about('محافظة حولي', 'Hawalli Governorate'));

        return array_map(static fn (string $arabic, string $english): int => DB::table('address_cities')->insertGetId(
            ['region_id' => $region, 'source_ref' => $english] + $about($arabic, $english),
        ), array_keys($names), array_values($names));
    }

    /** A person's decision about one city of ours, on the page of one account. What they are told comes back. */
    private function decide(string $decision, int $city, string $number, string $page, ?int $replacing = null): string
    {
        $this->post(route("admin.fulfillment-providers.torod.cities.{$decision}", $page === self::PLATFORM_WIDE ? [] : ['account' => $page]), array_filter([
            'address_city_id' => $city, 'external_city_id' => $number, 'replacing' => $replacing,
        ]))->assertRedirect();

        return (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param list<int> $cities
     * @return list<string|null> what one account calls each of our cities, null where a parcel to it would be held
     */
    private function whereParcelsGo(string $country, array $cities): array
    {
        $resolver = app(TorodCityResolver::class)->forAccount(ProviderAccount::ofCountry(provider: self::TOROD, country: $country));

        return array_map(static fn (int $city): ?string => $resolver->resolveForAddress(['city_id' => $city, 'country' => 'KW'])->city?->external_id, $cities);
    }

    private function readTheStock(): void
    {
        $this->artisan('fulfillment:sync', ['--only' => 'inventory'])->assertSuccessful();
    }

    /** @return array<int, int> */
    private function stock(): array
    {
        return DB::table('products')->orderBy('id')->pluck('current_stock', 'id')->map(intval(...))->all();
    }

    /** @return list<string> */
    private function accountsWhoseListHolds(string $externalId): array
    {
        return ProviderProductMapping::where('provider', 'torod_point')->where('external_id', $externalId)->where('status', MappingStatus::Approved->value)->orderBy('country')->pluck('country')->all();
    }
}
