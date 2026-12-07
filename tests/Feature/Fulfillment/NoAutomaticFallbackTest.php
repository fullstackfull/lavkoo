<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Fulfillment\StockSource;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\FulfillmentRouter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * A provider that cannot cover a line keeps the line: nothing is re-routed to the other provider or to in-house (C-02).
 *
 * The rule is already structural -- `FulfillmentRouter` groups unrouted lines strictly by the provider frozen on each line, the
 * dispatcher takes the adapter of the shipment's own provider, and a known-low provider stock HOLDS -- and every part of it is covered
 * separately. What nothing drove was the whole of it at once, on the one arrangement where a fallback would be POSSIBLE on the data:
 * a product whose SKU is approved at BOTH providers, where somebody could read the second mapping as a second source and ship from it.
 * The order waits instead.
 *
 * Driven against the REAL Torod adapter, so the stock-out is the provider's own figure rather than a scripted answer: the mapping says
 * `provider_sync`, zero in stock, synced a moment ago, which is the condition `TorodPointAdapter` holds on. M5AZN stays a fake, because
 * the question this asks of it is whether it is called AT ALL -- and a fake records every call it receives.
 *
 * TEETH, measured in this container by writing each defect and taking it out again:
 *
 *  - grouping the router by any approved mapping of the line's product instead of by the provider frozen on the line turns the first and
 *    the third red -- the shipment is M5AZN's, the fake is called, and the retry goes to the wrong provider;
 *  - clearing `products.fulfillment_provider` in `ShipmentTracker::hold()`, which is what "freeing the goods" would look like, turns the
 *    second red and nothing else. That is the defect with consequences outside this order: a cleared column means the NEXT order of the
 *    product ships in-house, silently, from a shop that never held it.
 */
class NoAutomaticFallbackTest extends TorodTestCase
{
    private const ORDER = 500;

    private const PRODUCT = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableProvider(ProviderCode::M5azn);
    }

    public function test_a_provider_stock_out_holds_the_line_and_never_ships_it_from_the_other_provider(): void
    {
        $this->orderOfOneProductApprovedAtBothProviders(providerStock: 0);

        app(FulfillmentRecovery::class)->dispatchDue();

        $held = $this->fulfillmentFor(self::ORDER, ProviderCode::TorodPoint);
        $this->assertSame(FulfillmentStatus::Held, $held->status);
        $this->assertSame(HoldReason::STOCK_UNAVAILABLE, $held->hold_reason);
        $this->assertNull($this->fulfillmentFor(self::ORDER, ProviderCode::M5azn), 'the other provider was given a shipment');
        $this->assertSame(1, ProviderFulfillment::query()->count());
        $this->assertSame([], $this->m5azn->calls, 'the other provider was asked for something');
        Http::assertNothingSent();
    }

    public function test_the_held_line_keeps_the_provider_it_was_placed_with_and_the_product_keeps_its_source(): void
    {
        $this->orderOfOneProductApprovedAtBothProviders(providerStock: 0);

        app(FulfillmentRecovery::class)->dispatchDue();

        $items = ProviderFulfillmentItem::where('order_id', self::ORDER)->get();
        $this->assertCount(1, $items);
        $this->assertSame(ProviderCode::TorodPoint->value, $items->first()->provider);
        $this->assertSame(
            $this->fulfillmentFor(self::ORDER, ProviderCode::TorodPoint)->id,
            $items->first()->provider_fulfillment_id,
            'the line was attached to a shipment of another provider',
        );
        $this->assertSame(
            ProviderCode::TorodPoint->value,
            DB::table('products')->where('id', self::PRODUCT)->value('fulfillment_provider'),
            'the hold changed who fulfils the product',
        );
        $this->assertSame(0, DB::table('product_provider_changes')->count(), 'the hold wrote an ownership change');
    }

    public function test_when_the_stock_returns_the_sweep_retries_the_same_provider(): void
    {
        $this->orderOfOneProductApprovedAtBothProviders(providerStock: 0);
        app(FulfillmentRecovery::class)->dispatchDue();
        $this->assertSame(FulfillmentStatus::Held, $this->fulfillmentFor(self::ORDER, ProviderCode::TorodPoint)->status);

        ProviderProductMapping::where('provider', ProviderCode::TorodPoint->value)->update(['provider_stock' => 9]);
        $this->fakeOrderAccepted();

        app(FulfillmentRecovery::class)->dispatchDue();

        $this->assertSame(FulfillmentStatus::Submitted, $this->fulfillmentFor(self::ORDER, ProviderCode::TorodPoint)->status);
        $this->assertNull($this->fulfillmentFor(self::ORDER, ProviderCode::M5azn));
        $this->assertSame([], $this->m5azn->calls);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::V5 . '/public/fulfillment/order');
    }

    /** One line of one product owned by Torod, approved at BOTH providers, with Torod's own stock figure set. */
    private function orderOfOneProductApprovedAtBothProviders(int $providerStock): void
    {
        config(['queue.default' => 'sync']);
        $this->makeProduct(self::PRODUCT, ProviderCode::TorodPoint);
        $this->makeOrder(self::ORDER, ['order_amount' => 60]);

        $torod = ProviderProductMapping::create([
            'provider' => ProviderCode::TorodPoint->value, 'product_id' => self::PRODUCT, 'variant_key' => '',
            'external_id' => '1421521', 'external_variant_id' => '', 'external_sku' => '13222', 'status' => MappingStatus::Approved,
            'stock_source' => StockSource::ProviderSync, 'provider_stock' => $providerStock, 'provider_stock_synced_at' => now(),
        ]);
        ProviderProductMapping::create([
            'provider' => ProviderCode::M5azn->value, 'product_id' => self::PRODUCT, 'variant_key' => '',
            'external_id' => 'M5-77', 'external_variant_id' => '', 'external_sku' => 'M5SKU1', 'status' => MappingStatus::Approved,
            'stock_source' => StockSource::ProviderSync, 'provider_stock' => 400, 'provider_stock_synced_at' => now(),
        ]);

        $this->addLine(self::ORDER, self::PRODUCT, 2, 60, ProviderCode::TorodPoint);
        DB::table('provider_fulfillment_items')->where('order_id', self::ORDER)->update([
            'mapping_id' => $torod->id, 'external_product_id' => $torod->external_id, 'external_sku' => $torod->external_sku,
        ]);

        app(FulfillmentRouter::class)->route(self::ORDER);
    }
}
