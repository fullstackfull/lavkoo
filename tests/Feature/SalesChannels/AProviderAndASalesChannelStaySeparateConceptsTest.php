<?php

namespace Tests\Feature\SalesChannels;

use App\Models\InventoryLocation;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\SalesChannels\Publishing\StockListingGate;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\TestCase;

/**
 * H2-V1, second criterion: a fulfilment provider and a sales channel are two concepts, and they stay two as more of each are added.
 *
 * The separation is carried by the DATA rather than by a convention someone must remember: on one `inventory_locations` row,
 * `provider` says who HOLDS the goods and `publishable_channels` says who may be TOLD about them. Nothing makes a provider out of a
 * channel admission, and nothing makes an admission out of a provider. This pins that, and pins the two directions a new entry can
 * arrive from: admitting a further channel to a carrier's shelf, and adding a further carrier's shelf.
 *
 * The third shape is the one that would collapse the two if anything did: an Amazon FBA shelf, where the CHANNEL holds the stock. It
 * names a channel account and no provider, so a provider lookup can never reach it.
 */
class AProviderAndASalesChannelStaySeparateConceptsTest extends TestCase
{
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;

    private const ANOTHER_CARRIER = 'a_third_carrier';

    private ?SalesChannelAccount $channelAsking = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        app(InventoryLocationMarket::class)->forget();
    }

    public function test_a_shelf_says_who_holds_the_goods_and_separately_who_may_be_told_about_them(): void
    {
        [$torod, $m5azn, $own] = app(InventoryLocationService::class)->ensureDefaults();

        $this->assertSame(['torod_point', 'm5azn', null], [$torod->provider, $m5azn->provider, $own->provider]);
        $this->assertSame([null, null, null], [$torod->sales_channel_account_id, $m5azn->sales_channel_account_id, $own->sales_channel_account_id], 'a carrier\'s shelf named a channel account');

        foreach ([$torod, $m5azn, $own] as $location) {
            $this->assertSame(['storefront', 'trendyol', 'amazon_fbm'], (array) $location->publishable_channels);
        }
    }

    public function test_admitting_another_channel_to_a_carriers_shelf_changes_nothing_about_the_carrier(): void
    {
        [$torod] = app(InventoryLocationService::class)->ensureDefaults();

        $torod->forceFill(['publishable_channels' => [...(array) $torod->publishable_channels, 'noon']])->save();

        $service = app(InventoryLocationService::class);
        $this->assertSame($torod->id, $service->forProvider('torod_point')?->id, 'the shelf stopped being the carrier\'s when a channel was admitted');
        $this->assertSame('torod_point', $service->forProvider('torod_point')?->provider);
        $this->assertNull($torod->fresh()->sales_channel_account_id);
        $this->assertNull($service->forProvider('noon'), 'a channel admission was readable as a provider');
    }

    public function test_adding_another_carriers_shelf_admits_no_channel_by_itself(): void
    {
        app(InventoryLocationService::class)->ensureDefaults();

        $added = InventoryLocation::create([
            'code' => 'a-third-carrier-warehouse', 'name' => 'A third carrier', 'type' => InventoryLocation::TYPE_OTHER,
            'provider' => self::ANOTHER_CARRIER, 'source_of_truth' => InventoryLocation::TRUTH_PROVIDER,
            'storefront_sellable' => true, 'publishable_channels' => [], 'is_active' => true, 'seller_id' => 0,
        ]);

        $service = app(InventoryLocationService::class);
        $this->assertSame($added->id, $service->forProvider(self::ANOTHER_CARRIER)?->id);
        $this->assertSame([], (array) $added->fresh()->publishable_channels, 'a new carrier\'s shelf arrived already admitting a channel');
        $this->assertSame('location_not_for_this_channel', $this->refusalFor($added), 'a channel took stock from a shelf that never admitted it');

        $added->forceFill(['publishable_channels' => ['trendyol']])->save();
        $this->assertNull($this->refusalFor($added->fresh()), 'admitting the channel on the shelf did not open it');
    }

    public function test_a_shelf_the_channel_itself_holds_names_an_account_and_no_provider(): void
    {
        $service = app(InventoryLocationService::class);
        $service->ensureDefaults();
        $account = $this->amazonAccount();

        $fba = $service->ensureFbaLocation($account);

        $this->assertSame([null, (int) $account->id], [$fba->provider, $fba->sales_channel_account_id]);
        $this->assertSame([InventoryLocation::TRUTH_CHANNEL, false, []], [$fba->source_of_truth, $fba->storefront_sellable, (array) $fba->publishable_channels]);
        $this->assertSame([$fba->id], $service->fbaLocationIds($account));

        foreach (['amazon', 'amazon_fbm', 'trendyol', 'noon', 'torod_point', 'm5azn', self::ANOTHER_CARRIER] as $code) {
            $this->assertNotSame($fba->id, $service->forProvider($code)?->id, "a provider lookup for {$code} reached a shelf the channel holds");
        }
    }

    private function refusalFor(InventoryLocation $location): ?string
    {
        $account = $this->channelAsking ??= $this->trendyolAccount();
        $listing = new SalesChannelProductMapping(['account_id' => $account->id, 'product_id' => 10, 'listing_key' => 'SKU-1', 'external_sku' => 'SKU-1', 'status' => 'mapped', 'stock_location_id' => $location->id]);

        return app(StockListingGate::class)->refusal($account, $listing, $location);
    }
}
