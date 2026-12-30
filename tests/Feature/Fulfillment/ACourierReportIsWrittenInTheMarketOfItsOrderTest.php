<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Api\DeliverySyriaWebhookController;
use App\Models\DeliverySyriaParcel;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\DeliverySyria\DeliverySyriaStatus;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCourierWebhookWorld;
use Tests\TestCase;

/**
 * A1-13: the courier's webhook resolves its storefront from the ORDER it reports on.
 *
 * Delivery Syria reports every country's parcels to one address, so the request names no market and none may be read off it. The order does. With
 * `gcc.storefronts.queues.market_from_record` on, everything one report writes -- the parcel's row, the order's own status and its timeline -- is
 * written in the market that order records, and the request is left as it was found. What is observed here is what a LISTENER of those rows is told,
 * because that is where a market is read: a notice, a search document or a report hung on one of them speaks for the market in force.
 *
 * The real route is driven, with its middleware, in the world {@see ACourierStatusReportNeverFinishesAnOrderTest} drives it in, and what that class
 * holds -- a report never finishes an order, and the order's status is written without firing a model event -- has to stay true in a market too.
 */
#[CoversClass(DeliverySyriaWebhookController::class)]
class ACourierReportIsWrittenInTheMarketOfItsOrderTest extends TestCase
{
    use BuildsCourierWebhookWorld;

    /** @var array<string, list<?string>> the market in force when each table's row was written, in the order they were written */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheTablesTheCourierWebhookReads();
        $this->buildTheTablesOnlyTheCourierWebhookWrites();
        $this->switchTheCourierIntegrationOn();

        config(['app.name' => 'Lavkoo', 'gcc.storefronts.enabled' => true, 'gcc.storefronts.queues.market_from_record' => true]);

        OrderStatusHistory::created(function (): void {
            $this->told['the timeline'][] = $this->marketInForce();
        });
        DeliverySyriaParcel::saved(function (): void {
            $this->told['the parcel'][] = $this->marketInForce();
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
    public function test_whoever_listens_to_the_orders_timeline_is_told_the_orders_market(string $market): void
    {
        $this->ordersRecordTheirMarket();
        $orderId = $this->anOrderSoldIn(market: $market);

        $this->theCourierReports(orderId: $orderId)->assertOk()->assertJsonPath('order_status_applied', true);

        $this->assertSame([$market], $this->told['the timeline'] ?? [], 'a listener of the created status-history row');
        $this->assertSame([$market], $this->told['the parcel'] ?? [], 'and a listener of the parcel the report filed');
        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'), 'the report is still recorded');
        $this->assertFalse(app()->bound(StorefrontContext::class), 'and the request, which serves every country, is left bound to none of them');
    }

    /** The parcel the platform dispatched itself is updated rather than filed, through the reference the courier was given. */
    public function test_a_parcel_that_is_already_on_file_is_updated_in_the_orders_market(): void
    {
        $this->ordersRecordTheirMarket();
        $this->aParcelDispatchedThroughUs(orderId: $this->anOrderSoldIn(market: 'KW'));

        $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), $this->courierHeaders())->assertOk();

        $this->assertSame(['the parcel' => ['KW'], 'the timeline' => ['KW']], $this->told);
        $this->assertSame(1, DB::table('delivery_syria_parcels')->count());
    }

    public function test_two_reports_in_one_process_do_not_share_a_market(): void
    {
        $this->ordersRecordTheirMarket();

        foreach (['KW', 'SA', null, 'AE'] as $market) {
            $this->theCourierReports(orderId: $this->anOrderSoldIn(market: $market))->assertOk();
        }

        $this->assertSame(['KW', 'SA', null, 'AE'], $this->told['the timeline']);
    }

    /** Whatever the process was serving is what it goes back to: the report takes no more of it than its own writes. */
    public function test_the_market_the_process_was_serving_is_put_back(): void
    {
        $this->ordersRecordTheirMarket();
        $orderId = $this->anOrderSoldIn(market: 'KW');

        StorefrontResolver::fromConfig()->contextOfRecordedCountry('BH')->serve(function () use ($orderId): void {
            $this->theCourierReports(orderId: $orderId)->assertOk();

            $this->assertSame('BH', $this->marketInForce());
        });

        $this->assertSame(['KW'], $this->told['the timeline']);
    }

    /** A market that has stopped is still the market its order was sold in: the parcel is on the road whatever the shop does. */
    public function test_an_order_of_a_market_that_is_no_longer_served_is_written_in_that_market(): void
    {
        config(['gcc.storefronts.countries.KW.active' => false]);
        $this->ordersRecordTheirMarket();

        $this->theCourierReports(orderId: $this->anOrderSoldIn(market: 'KW'))->assertOk();

        $this->assertSame(['KW'], $this->told['the timeline']);
    }

    /** What the webhook may not do does not change with a market bound: it records the courier's word and finishes nothing. */
    public function test_a_delivery_reported_in_a_market_still_does_not_finish_the_order(): void
    {
        $this->ordersRecordTheirMarket();
        $orderId = $this->anOrderSoldIn(market: 'KW');

        $this->theCourierReports(orderId: $orderId, code: DeliverySyriaStatus::DELIVERED)->assertOk()->assertJsonPath('order_status_applied', false);

        $this->assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(['KW'], $this->told['the timeline'], 'and it is on the timeline, in the market of the order');
    }

    /** The order's status goes in without a model event, so nothing that settles stock or earnings on one can be started by an outside call. */
    public function test_the_orders_own_status_is_written_without_firing_a_model_event(): void
    {
        $this->ordersRecordTheirMarket();
        $orderId = $this->anOrderSoldIn(market: 'KW');
        $fired = [];

        foreach (['saving', 'saved', 'updating', 'updated'] as $moment) {
            Event::listen("eloquent.{$moment}: " . Order::class, function () use (&$fired, $moment): void {
                $fired[] = $moment;
            });
        }

        $this->theCourierReports(orderId: $orderId)->assertOk()->assertJsonPath('order_status_applied', true);

        $this->assertSame([], $fired);
        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'), 'the status did move');
    }

    /** @return array<string, array{0: array<string, bool>}> */
    public static function switchesThatLeaveItAsItWas(): array
    {
        return [
            'as the platform ships: both off' => [['gcc.storefronts.enabled' => false, 'gcc.storefronts.queues.market_from_record' => false]],
            'storefronts on, the record not read' => [['gcc.storefronts.enabled' => true, 'gcc.storefronts.queues.market_from_record' => false]],
            'the record read, no storefronts' => [['gcc.storefronts.enabled' => false, 'gcc.storefronts.queues.market_from_record' => true]],
        ];
    }

    /** @param array<string, bool> $switches */
    #[DataProvider('switchesThatLeaveItAsItWas')]
    public function test_with_a_switch_off_the_same_rows_are_written_with_no_market_bound(array $switches): void
    {
        config($switches);
        $this->ordersRecordTheirMarket();
        $orderId = $this->anOrderSoldIn(market: 'KW');

        $this->theCourierReports(orderId: $orderId)->assertOk()->assertExactJson([
            'success' => true,
            'message' => 'Order status recorded successfully in Lavkoo',
            'order_id' => $orderId,
            'status_code' => self::SAFE_COURIER_CODE,
            'status_label' => 'Picked Up',
            'order_status_applied' => true,
        ]);

        $this->assertSame(['the parcel' => [null], 'the timeline' => [null]], $this->told);
        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(1, DB::table('order_status_histories')->where(['order_id' => $orderId, 'status' => 'processing', 'user_type' => 'delivery_syria'])->count());
    }

    /** An order nobody recorded a market for, and a database that cannot record one, are reported on as they are today. */
    public function test_an_order_that_names_no_market_is_written_with_none_bound(): void
    {
        $this->theCourierReports(orderId: $this->anOrderTheCourierCarries(status: 'confirmed'))->assertOk();

        $this->ordersRecordTheirMarket();
        $this->theCourierReports(orderId: $this->anOrderSoldIn(market: null))->assertOk();

        $this->assertSame([null, null], $this->told['the timeline'], 'before the migration of the orders snapshot, and after it');
    }

    /** The column the platform's own migration gives an order for its market. */
    private function ordersRecordTheirMarket(): void
    {
        (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        app()->forgetInstance(OrderStorefrontSnapshot::class);
    }

    private function anOrderSoldIn(?string $market): int
    {
        return $this->anOrderTheCourierCarries(status: 'confirmed', columns: [OrderStorefrontSnapshot::COLUMN => $market]);
    }

    private function theCourierReports(int $orderId, int $code = self::SAFE_COURIER_CODE): TestResponse
    {
        return $this->postJson(self::COURIER_ADDRESS, $this->courierReport(reference: (string) $orderId, code: $code), $this->courierHeaders());
    }

    private function marketInForce(): ?string
    {
        return app()->bound(StorefrontContext::class) ? StorefrontContext::current()->country : null;
    }
}
