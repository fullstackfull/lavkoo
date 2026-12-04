<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderFulfillment;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\FulfillmentRouter;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActivatesStorefront;

/**
 * K-V4.2: the parcels of an earlier order still leave while a market is stopped — DRIVEN, which is the half that was missing.
 *
 * `StorefrontStopContinuityTest` says of itself that "the submission of a shipment to a courier" while a storefront is stopped is
 * NOT covered: it reads the route table, finds no stop gate on the courier side, and inserts an already-submitted shipment row when
 * it needs one. So the question nobody had asked was the one that matters to the seller whose market was paused on Tuesday: does the
 * parcel of Monday's order still go out? Here it is asked of the real dispatcher.
 *
 * Both halves are driven in each case, because either alone can be read the wrong way: a shipment of the market that was STOPPED
 * (the goods a customer already paid for, which a pause must not strand) and a shipment of a market that is SELLING (which a pause
 * of its neighbour must not touch). Each runs in the three stop modes and, as the control, with no stop at all — the control is what
 * says the assertions are the assertions of a platform that works, not of one where nothing happens.
 *
 * The provider is the scriptable fake of every fulfilment test, so what is proved is the platform's decision to submit and not a
 * carrier's answer. Teeth: a storefront gate added to the dispatcher, the router or the claim turns every stopped case red, and the
 * controls stay green, which is how a gate added in good faith to "stop a paused market trading" would show itself here.
 */
class ShipmentsLeaveWhileAMarketIsStoppedTest extends FulfillmentTestCase
{
    use ActivatesStorefront;

    private const PERSON = 'The head of the operations team';

    private const REASON = 'Decision of the operations meeting';

    /** The market that is stopped in every case below, and the one that keeps selling beside it. */
    private const STOPPED = 'AE';

    private const SELLING = 'KW';

    protected function setUp(): void
    {
        parent::setUp();

        $this->ordersCanRecordTheirMarket();
        $this->enableProvider(ProviderCode::TorodPoint);
        $this->everyMarketSells();
    }

    /** @return array<string, array{?string}> the three ways a market is stopped, and no stop at all as the control */
    public static function everyStopAndItsControl(): array
    {
        return [
            'browse only' => [StorefrontLifecycle::BROWSE_ONLY],
            'maintenance' => [StorefrontLifecycle::MAINTENANCE],
            'a redirect' => [StorefrontLifecycle::REDIRECT],
            'no stop (the control)' => [null],
        ];
    }

    #[DataProvider('everyStopAndItsControl')]
    public function test_the_parcel_of_an_order_of_the_stopped_market_is_still_submitted_to_the_courier(?string $mode): void
    {
        $fulfillment = $this->anOrderWaitingForItsCourier(orderId: 8101, productId: 61, country: self::STOPPED);
        $this->stop($mode);

        $this->assertTheCourierTakesIt($fulfillment);
    }

    #[DataProvider('everyStopAndItsControl')]
    public function test_the_parcel_of_a_market_that_is_selling_is_submitted_while_its_neighbour_is_stopped(?string $mode): void
    {
        $fulfillment = $this->anOrderWaitingForItsCourier(orderId: 8102, productId: 62, country: self::SELLING);
        $this->stop($mode);

        $this->assertTheCourierTakesIt($fulfillment);
    }

    /**
     * The order that was routed BEFORE the stop and dispatched after it: the parcel in the warehouse on the morning the market was paused.
     *
     * Routing is the step that decides which courier an order's lines belong to, so doing it before the stop is what makes this the
     * continuity case rather than a new order placed in a paused market, which I2-14 refuses at the checkout and not here.
     */
    #[DataProvider('everyStopAndItsControl')]
    public function test_a_parcel_routed_before_the_stop_is_dispatched_after_it(?string $mode): void
    {
        $fulfillment = $this->anOrderWaitingForItsCourier(orderId: 8103, productId: 63, country: self::STOPPED);
        $this->assertSame(FulfillmentStatus::Pending, $fulfillment->status, 'routed and waiting, before anything stopped');

        $this->stop($mode);

        $this->assertTheCourierTakesIt($fulfillment);
        $this->assertCount(1, $this->torod->submitted, 'the courier was asked exactly once');
    }

    /** A stop is not a hold: the shipment carries no hold reason and the dispatcher gives no reason to wait. */
    #[DataProvider('everyStopAndItsControl')]
    public function test_a_stopped_market_puts_no_hold_on_the_shipment(?string $mode): void
    {
        $fulfillment = $this->anOrderWaitingForItsCourier(orderId: 8104, productId: 64, country: self::STOPPED);
        $this->stop($mode);

        $this->assertTheCourierTakesIt($fulfillment);
        $this->assertNull($fulfillment->fresh()->hold_reason, 'no hold reason was written');
        $this->assertNull($fulfillment->fresh()->last_error, 'and no error');
    }

    private function assertTheCourierTakesIt(ProviderFulfillment $fulfillment): void
    {
        $this->torod->submitQueue = [SubmissionResult::accepted('O-' . $fulfillment->order_id, trackingNumber: 'TRK-' . $fulfillment->order_id)];

        $outcome = app(ProviderOrderDispatcher::class)->dispatch($fulfillment->id);

        $this->assertSame(SubmissionResult::ACCEPTED, $outcome, 'the courier accepted the shipment');
        $fresh = $fulfillment->fresh();
        $this->assertSame(FulfillmentStatus::Submitted, $fresh->status, 'and the shipment is recorded as submitted');
        $this->assertSame('O-' . $fulfillment->order_id, $fresh->provider_reference, 'with the reference the courier gave it');
        $this->assertNotNull($fresh->submitted_at);
    }

    private function stop(?string $mode): void
    {
        if ($mode === null) {
            return;
        }

        app(StorefrontLifecycle::class)->pause(country: self::STOPPED, mode: $mode, by: self::PERSON, reason: self::REASON);

        $this->assertSame($mode, app(StorefrontLifecycle::class)->stopModeOf(self::STOPPED), 'the market really is stopped');
        $this->assertTrue(app(StorefrontLifecycle::class)->isOpenForSale(self::SELLING), 'and its neighbour really is not');
    }

    /** Every market the platform knows is configured and active, so that which storefront sells is decided by the stop below and by nothing else. */
    private function everyMarketSells(): void
    {
        config(['gcc.storefronts.enabled' => true]);

        foreach (['AE', 'KW', 'QA', 'BH', 'OM'] as $country) {
            config(["gcc.storefronts.countries.{$country}.active" => true]);
        }

        StorefrontCatalog::flush();
        $this->activateStorefrontFor('AE', 'KW', 'QA', 'BH', 'OM');
    }

    /** One line of one courier's product on an order of the named market, routed into a shipment that has not left yet. */
    private function anOrderWaitingForItsCourier(int $orderId, int $productId, string $country): ProviderFulfillment
    {
        $this->makeProduct($productId, ProviderCode::TorodPoint);
        $this->makeOrder($orderId, ['storefront_country' => $country]);
        $mapping = ProviderProductMapping::create([
            'provider' => ProviderCode::TorodPoint->value, 'product_id' => $productId, 'variant_key' => '', 'external_id' => 'EXT' . $productId,
            'external_variant_id' => '', 'external_sku' => 'XSKU' . $productId, 'status' => MappingStatus::Approved,
        ]);
        $this->addLine($orderId, $productId, 1, 50, ProviderCode::TorodPoint);
        DB::table('provider_fulfillment_items')->where('order_id', $orderId)->update([
            'mapping_id' => $mapping->id, 'external_product_id' => $mapping->external_id, 'external_sku' => $mapping->external_sku,
        ]);
        app(FulfillmentRouter::class)->route($orderId);

        return $this->fulfillmentFor($orderId, ProviderCode::TorodPoint)->load('items');
    }
}
