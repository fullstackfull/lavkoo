<?php

namespace Tests\Feature\Fulfillment;

use App\Services\DeliverySyria\DeliverySyriaConfigService;
use App\Services\DeliverySyria\DeliverySyriaStatus;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsCourierWebhookWorld;
use Tests\TestCase;

/**
 * The inbound courier webhook, which until this file was covered by nothing at all.
 *
 * `POST /api/delivery-syria/orders/update-status` is an EXTERNAL caller writing to `orders.order_status` -- the column that matures earnings and
 * commission on `delivered` and restocks inventory on `canceled`. The controller is written so that it cannot do either: it reflects only the
 * side-effect-free intermediate states, only onto an order that is not already terminal, and it writes the column through the query builder so that
 * none of the controller-level orchestration hung off model events can fire. That design is the thing worth holding still, and nothing held it: the
 * route, its controller and its shared-secret middleware appeared in no test in this repository, only in `tests/Fixtures/routes-on-main.txt`.
 *
 * So every test here drives the REAL route end to end -- middleware included -- and reads the three places the controller writes: the integration's
 * own parcel ledger, `orders.order_status`, and the order timeline. The refusals are driven through the route for the same reason: a middleware
 * asserted in isolation proves the class refuses, not that the route carries it.
 */
class ACourierStatusReportNeverFinishesAnOrderTest extends TestCase
{
    use BuildsCourierWebhookWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheTablesTheCourierWebhookReads();
        $this->buildTheTablesOnlyTheCourierWebhookWrites();
        $this->switchTheCourierIntegrationOn();
    }

    public function test_a_report_with_no_token_is_refused_and_writes_nothing(): void
    {
        $this->anOrderTheCourierCarries(status: 'confirmed');

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), ['X-Platform' => DeliverySyriaConfigService::INBOUND_PLATFORM]);

        $response->assertStatus(401);
        $this->assertNothingWasWritten();
    }

    public function test_a_report_with_the_wrong_token_is_refused_and_writes_nothing(): void
    {
        $this->anOrderTheCourierCarries(status: 'confirmed');

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), $this->courierHeaders(token: 'not-the-token'));

        $response->assertStatus(401);
        $this->assertNothingWasWritten();
    }

    /** The token alone is not the credential: the courier's own platform header is half of it, and a caller holding the token without it is refused. */
    public function test_the_right_token_without_the_platform_header_is_refused(): void
    {
        $this->anOrderTheCourierCarries(status: 'confirmed');

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), ['Authorization' => 'Bearer ' . self::COURIER_TOKEN]);

        $response->assertStatus(401);
        $this->assertNothingWasWritten();
    }

    /** A token left in the settings of an integration nobody has switched on is not a credential either -- the middleware fails closed. */
    public function test_the_right_token_is_refused_while_the_integration_is_switched_off(): void
    {
        $this->anOrderTheCourierCarries(status: 'confirmed');
        $this->switchTheCourierIntegrationOn(enabled: false);

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), $this->courierHeaders());

        $response->assertStatus(401);
        $this->assertNothingWasWritten();
    }

    public function test_a_status_code_the_courier_does_not_have_is_refused_and_writes_nothing(): void
    {
        $this->anOrderTheCourierCarries(status: 'confirmed');

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(code: 99), $this->courierHeaders());

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Unknown status code');
        $this->assertNothingWasWritten();
    }

    public function test_a_report_about_an_order_that_is_not_there_is_answered_and_writes_nothing(): void
    {
        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(reference: 'no-such-parcel'), $this->courierHeaders());

        $response->assertStatus(404);
        $response->assertJsonPath('success', false);
        $this->assertNothingWasWritten();
    }

    public function test_an_intermediate_state_is_recorded_in_the_parcel_the_order_and_the_timeline(): void
    {
        $orderId = $this->anOrderTheCourierCarries(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($orderId);

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), $this->courierHeaders());

        $response->assertStatus(200);
        $response->assertJsonPath('order_status_applied', true);

        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(self::SAFE_COURIER_CODE, (int) DB::table('delivery_syria_parcels')->where('order_id', $orderId)->value('courier_status'));
        $this->assertSame('Picked Up', DB::table('delivery_syria_parcels')->where('order_id', $orderId)->value('courier_status_label'));

        $timeline = DB::table('order_status_histories')->where('order_id', $orderId)->first();
        $this->assertSame('processing', $timeline->status);
        $this->assertSame('delivery_syria', $timeline->user_type);
        $this->assertStringContainsString('Delivery Syria: Picked Up', $timeline->cause);
    }

    /**
     * The guarantee this file is named for: `delivered` is the status that matures earnings and commission, and the courier saying so does not
     * write it. The report is still kept -- in the parcel ledger and on the timeline -- so an operator can see what the courier said.
     */
    public function test_a_courier_delivery_is_recorded_but_never_moves_the_order_to_delivered(): void
    {
        $orderId = $this->anOrderTheCourierCarries(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($orderId);

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(code: DeliverySyriaStatus::DELIVERED), $this->courierHeaders());

        $response->assertStatus(200);
        $response->assertJsonPath('order_status_applied', false);

        $this->assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_status'), 'the order is not finished by an external call');
        $this->assertSame(
            DeliverySyriaStatus::DELIVERED,
            (int) DB::table('delivery_syria_parcels')->where('order_id', $orderId)->value('courier_status'),
            'but what the courier said is kept',
        );

        $timeline = DB::table('order_status_histories')->where('order_id', $orderId)->first();
        $this->assertSame('confirmed', $timeline->status, 'the timeline records the status the order IS, and the courier\'s word in the cause');
        $this->assertStringContainsString('Delivery Syria: Delivered', $timeline->cause);
    }

    /** `canceled` is the other side of the same guarantee: it restocks inventory, and an external call does not write it either. */
    public function test_a_courier_cancellation_is_recorded_but_never_cancels_the_order(): void
    {
        $orderId = $this->anOrderTheCourierCarries(status: 'processing');
        $this->aParcelDispatchedThroughUs($orderId);

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(code: DeliverySyriaStatus::CANCELED), $this->courierHeaders());

        $response->assertStatus(200);
        $response->assertJsonPath('order_status_applied', false);
        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'));
    }

    /** An order the platform has already finished is not walked backwards by a courier report that arrives late. */
    public function test_an_order_already_finished_is_not_resurrected_by_an_intermediate_report(): void
    {
        $orderId = $this->anOrderTheCourierCarries(status: 'delivered');
        $this->aParcelDispatchedThroughUs($orderId);

        $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), $this->courierHeaders());

        $response->assertStatus(200);
        $response->assertJsonPath('order_status_applied', false);
        $this->assertSame('delivered', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame('delivered', DB::table('order_status_histories')->where('order_id', $orderId)->value('status'));
    }

    /** The courier may name the order by any of the four references the integration ever gave it; each one finds the same order. */
    public function test_the_order_is_found_by_the_tracking_number_by_its_own_id_and_by_the_third_party_tracking_id(): void
    {
        $byTracking = $this->anOrderTheCourierCarries(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($byTracking, invoice: 'DS-INV-A', tracking: 'TRACK-A');
        $byId = $this->anOrderTheCourierCarries(status: 'confirmed');
        $byThirdParty = $this->anOrderTheCourierCarries(status: 'confirmed', columns: ['third_party_delivery_tracking_id' => 'TP-9']);

        foreach ([
            'TRACK-A' => $byTracking,
            (string) $byId => $byId,
            'TP-9' => $byThirdParty,
        ] as $reference => $expectedOrderId) {
            $response = $this->postJson(self::COURIER_ADDRESS, $this->courierReport(reference: (string) $reference), $this->courierHeaders());

            $response->assertStatus(200);
            $response->assertJsonPath('order_id', $expectedOrderId);
        }

        $this->assertSame(3, DB::table('delivery_syria_parcels')->count(), 'the two orders that were not dispatched through us get a ledger row of their own');
    }

    /** A second report about one parcel updates the row the dispatch wrote; it does not file a second ledger row for the same order. */
    public function test_a_second_report_about_one_parcel_updates_its_row_rather_than_adding_another(): void
    {
        $orderId = $this->anOrderTheCourierCarries(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($orderId);

        $this->postJson(self::COURIER_ADDRESS, $this->courierReport(), $this->courierHeaders())->assertStatus(200);
        $this->postJson(self::COURIER_ADDRESS, $this->courierReport(code: DeliverySyriaStatus::SHIPPED, note: 'left the hub'), $this->courierHeaders())->assertStatus(200);

        $this->assertSame(1, DB::table('delivery_syria_parcels')->where('order_id', $orderId)->count());
        $parcel = DB::table('delivery_syria_parcels')->where('order_id', $orderId)->first();
        $this->assertSame(DeliverySyriaStatus::SHIPPED, (int) $parcel->courier_status);
        $this->assertSame('left the hub', $parcel->note);
        $this->assertSame('out_for_delivery', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(2, DB::table('order_status_histories')->where('order_id', $orderId)->count(), 'both reports are on the timeline');
    }

    /** The courier sends no time with a report, so one that stands behind what is known is a late one: it is kept on the timeline and takes nothing back. */
    public function test_a_late_report_takes_neither_the_order_nor_the_parcel_back(): void
    {
        $orderId = $this->anOrderTheCourierCarries(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($orderId);

        foreach ([DeliverySyriaStatus::SHIPPED => true, DeliverySyriaStatus::PICKED_UP => false, DeliverySyriaStatus::PENDING => false] as $code => $isApplied) {
            $this->postJson(self::COURIER_ADDRESS, $this->courierReport(code: $code), $this->courierHeaders())
                ->assertStatus(200)->assertJsonPath('order_status_applied', $isApplied);
        }

        $this->assertSame('out_for_delivery', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(DeliverySyriaStatus::SHIPPED, (int) DB::table('delivery_syria_parcels')->where('order_id', $orderId)->value('courier_status'));
        $this->assertSame(3, DB::table('order_status_histories')->where('order_id', $orderId)->count());
    }

    private function assertNothingWasWritten(): void
    {
        $this->assertSame(0, DB::table('order_status_histories')->count(), 'a refused report leaves no timeline entry');
        $this->assertSame(0, DB::table('delivery_syria_parcels')->whereNotNull('courier_status')->count(), 'and no courier status in the ledger');
    }
}
