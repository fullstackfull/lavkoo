<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\EventOutcome;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentEvent;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\WebhookEventProcessor;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RunsTheProviderEventsAWorkerWouldRun;

/**
 * A1-13: a fulfilment provider's webhook resolves its storefront from the ORDER of the shipment it reports on.
 *
 * A provider reports every country's shipments to one address, so the request names no market, and the event it leaves behind names none either:
 * which shipment it is about is only found when it is applied. With `gcc.storefronts.queues.market_from_record` on, everything that applying it
 * writes is written in the market of that shipment's order, whether a worker applies it or the sweep that runs waiting events again.
 *
 * The real route, the real queued job with its own middleware and the real provider adapter are driven, with the provider's side of the network
 * faked. What is observed is what a LISTENER of the shipment is told, because that is where a market is read.
 */
#[CoversClass(WebhookEventProcessor::class)]
class AProviderReportIsAppliedInTheMarketOfItsOrderTest extends TorodTestCase
{
    use RunsTheProviderEventsAWorkerWouldRun;

    /** @var array<int, ?string> the market in force when each order's shipment moved, by order */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.queues.market_from_record' => true]);
        ProviderFulfillment::updated(function (ProviderFulfillment $shipment): void {
            if ($shipment->wasChanged('status')) {
                $this->told[$shipment->order_id] = app()->bound(StorefrontContext::class) ? StorefrontContext::current()->country : null;
            }
        });
    }

    protected function tearDown(): void
    {
        app()->forgetInstance(StorefrontContext::class);

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function markets(): array
    {
        return ['a Kuwaiti order' => ['KW'], 'a Saudi order' => ['SA'], 'an Emirati order' => ['AE']];
    }

    #[DataProvider('markets')]
    public function test_whoever_listens_to_the_shipment_is_told_the_orders_market(string $market): void
    {
        $shipment = $this->aShipmentOfAnOrderSoldIn(market: $market);

        $this->theProviderReports(orderId: 100);

        $this->assertSame([], $this->told, 'the request only stores what it was told');
        $this->assertNull(ProviderFulfillmentEvent::sole()->provider_fulfillment_id, 'and an event that has just arrived names no shipment yet');

        $this->aWorkerRunsWhatTheWebhookQueued();

        $this->assertSame([100 => $market], $this->told);
        $this->assertSame(FulfillmentStatus::OutForDelivery, $shipment->fresh()->status, 'the report is applied');
        $this->assertSame(EventOutcome::APPLIED, ProviderFulfillmentEvent::sole()->outcome);
        $this->assertFalse(app()->bound(StorefrontContext::class), 'and the worker is left bound to no market');
    }

    /** The sweep runs in the console and serves every market at once, with no job of its own in between to bind one. */
    public function test_the_sweep_applies_each_waiting_event_in_the_market_of_its_own_order(): void
    {
        $this->aShipmentOfAnOrderSoldIn(market: 'KW', orderId: 100);
        $this->aShipmentOfAnOrderSoldIn(market: 'SA', orderId: 101);
        $this->aShipmentOfAnOrderSoldIn(market: null, orderId: 102);
        foreach ([100, 101, 102] as $orderId) {
            $this->theProviderReports(orderId: $orderId);
        }
        $this->travel(2)->minutes();

        StorefrontResolver::fromConfig()->contextOfRecordedCountry('BH')->serve(function (): void {
            $this->assertSame(3, app(FulfillmentRecovery::class)->retryUnmatchedEvents());
            $this->assertSame('BH', StorefrontContext::current()->country, 'what the process was serving is put back');
        });

        ksort($this->told);
        $this->assertSame([100 => 'KW', 101 => 'SA', 102 => 'BH'], $this->told, 'an order that names no market changes nothing about the one being served');
    }

    /** @return array<string, array{0: array<string, bool>, 1: ?string}> */
    public static function whatLeavesItAsItWas(): array
    {
        return [
            'as the platform ships' => [['gcc.storefronts.enabled' => false, 'gcc.storefronts.queues.market_from_record' => false], 'KW'],
            'storefronts on, the record not read' => [['gcc.storefronts.enabled' => true, 'gcc.storefronts.queues.market_from_record' => false], 'KW'],
            'an order that records no market' => [['gcc.storefronts.enabled' => true, 'gcc.storefronts.queues.market_from_record' => true], null],
        ];
    }

    /** @param array<string, bool> $switches */
    #[DataProvider('whatLeavesItAsItWas')]
    public function test_the_same_report_is_applied_with_no_market_bound(array $switches, ?string $market): void
    {
        config($switches);
        $shipment = $this->aShipmentOfAnOrderSoldIn(market: $market);

        $this->theProviderReports(orderId: 100);
        $this->aWorkerRunsWhatTheWebhookQueued();

        $this->assertSame([100 => null], $this->told);
        $this->assertSame(FulfillmentStatus::OutForDelivery, $shipment->fresh()->status, 'and it is applied all the same');
    }

    private function aShipmentOfAnOrderSoldIn(?string $market, int $orderId = 100): ProviderFulfillment
    {
        $this->ordersCanRecordTheirMarket();
        $shipment = $this->torodFulfillment(orderOverrides: [OrderStorefrontSnapshot::COLUMN => $market], orderId: $orderId);
        $shipment->forceFill(['status' => FulfillmentStatus::Submitted, 'provider_reference' => 'O00150304' . $orderId, 'submitted_at' => now()])->save();
        // What the fixture itself wrote is not what a report did.
        $this->told = [];

        return $shipment;
    }

    private function theProviderReports(int $orderId): void
    {
        $report = $this->lastmilePayload('OUT_FOR_DELIVERY', barcode: 'KSA100422577' . $orderId, extra: ['invoiceNumber' => $orderId . '-TP1']);

        $this->postJson(self::PROVIDER_WEBHOOK, $report)->assertOk()->assertExactJson(['success' => true, 'status' => 'accepted']);
    }
}
