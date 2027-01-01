<?php

namespace Tests\Feature\SalesChannels;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\StockSource;
use App\Models\FulfillmentRoutingRule;
use App\Models\InventoryLocation;
use App\Models\ProviderProductMapping;
use App\Models\SalesChannelProductMapping;
use App\Services\Fulfillment\Contracts\ProviderAdapter;
use App\Services\Fulfillment\Data\CapabilityState;
use App\Services\Fulfillment\Data\ReadinessReport;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\ProviderStockOwnership;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\SalesChannels\Dispatch\DispatchGate;
use Tests\Feature\Fulfillment\M5aznAccountsTestCase;
use Tests\Support\BuildsDispatchWorld;

/** A carrier with a second account in one country: a channel's order and the stock of a product are judged by the list of the account whose item it is. */
class AnItemIsReadFromTheListOfTheAccountThatSuppliesItTest extends M5aznAccountsTestCase
{
    use BuildsDispatchWorld;

    private const NOT_MATCHED = 'provider_mapping_not_approved';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareDispatchWorld();
        FulfillmentRoutingRule::query()->delete();
        ProviderProductMapping::query()->delete();
        SalesChannelProductMapping::query()->update(['stock_location_id' => InventoryLocation::where('provider', 'm5azn')->firstOrFail()->id]);
        FulfillmentRoutingRule::create(['name' => 'M5AZN for everything', 'priority' => 1, 'is_active' => true, 'action' => 'route_to_provider', 'target_provider' => 'm5azn']);
    }

    public function test_an_order_of_a_channel_is_matched_in_the_list_of_the_account_that_supplies_it(): void
    {
        $order = $this->placed();
        $this->assertContains(self::NOT_MATCHED, app(DispatchGate::class)->evaluate($order)->blockers);

        $this->matchedUnder($this->openFurther('SA', 'second', 'SAR', 'SA'));

        $this->assertNotContains(self::NOT_MATCHED, app(DispatchGate::class)->evaluate($order)->blockers);
    }

    public function test_the_stock_a_warehouse_sets_is_found_in_the_list_of_the_account_that_supplies_it(): void
    {
        $account = $this->openFurther('SA', 'second', 'SAR', 'SA');
        $asked = [];
        $adapter = $this->createStub(ProviderAdapter::class);
        $adapter->method('readiness')->willReturn(new ReadinessReport(true, [], ['inventory_sync' => new CapabilityState('inventory_sync', CapabilityState::ENABLED)]));
        $registry = $this->createStub(ProviderRegistry::class);
        $registry->method('adapter')->willReturnCallback(static function (ProviderCode $provider, ?ProviderAccount $of) use (&$asked, $adapter): ProviderAdapter {
            $asked[] = $of?->id;

            return $adapter;
        });
        $ownership = app(ProviderStockOwnership::class, ['registry' => $registry]);
        $this->assertSame([], $ownership->controlledVariantKeys(ProviderCode::M5azn, 10));

        $this->matchedUnder($account);

        $this->assertSame([''], $ownership->controlledVariantKeys(ProviderCode::M5azn, 10));
        $this->assertSame($account->id, end($asked), 'its own sync is asked, not that of the country');
    }

    private function matchedUnder(ProviderAccount $account): void
    {
        ProviderProductMapping::create([
            'provider' => 'm5azn', 'country' => $account->country, 'account_id' => $account->id, 'product_id' => 10, 'variant_key' => '', 'external_id' => '1947201', 'external_variant_id' => '',
            'external_sku' => 'XSKU10', 'status' => MappingStatus::Approved, 'stock_source' => StockSource::ProviderSync, 'provider_stock' => 50, 'provider_stock_synced_at' => now(),
        ]);
    }
}
