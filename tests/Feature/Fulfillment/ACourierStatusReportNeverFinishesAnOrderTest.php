<?php

namespace Tests\Feature\Fulfillment;

use App\Services\DeliverySyria\DeliverySyriaConfigService;
use App\Services\DeliverySyria\DeliverySyriaStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
 *
 * `delivery_syria_parcels` has NO migration in this repository (recorded in `docs/gcc/audits/2026-11-22-tables-guarded-but-not-migrated.md`, which
 * counts it among the tables a guard names and no migration creates), so it is declared here from the model's own `$fillable` and `$casts`. The
 * timeline table is created by RUNNING its real migration rather than by a hand-written copy, so the shape under test is production's.
 */
class ACourierStatusReportNeverFinishesAnOrderTest extends TestCase
{
    private const ROUTE = '/api/delivery-syria/orders/update-status';

    private const TOKEN = 'a-webhook-token';

    private const INVOICE = 'DS-INV-1';

    /** A courier code whose platform status carries no stock or earnings side effect: picked up -> processing. */
    private const SAFE_CODE = DeliverySyriaStatus::PICKED_UP;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheTablesTheWebhookWrites();
        $this->switchTheIntegrationOn();
    }

    public function test_a_report_with_no_token_is_refused_and_writes_nothing(): void
    {
        $this->anOrder(status: 'confirmed');

        $response = $this->postJson(self::ROUTE, $this->report(), ['X-Platform' => DeliverySyriaConfigService::INBOUND_PLATFORM]);

        $response->assertStatus(401);
        $this->assertNothingWasWritten();
    }

    public function test_a_report_with_the_wrong_token_is_refused_and_writes_nothing(): void
    {
        $this->anOrder(status: 'confirmed');

        $response = $this->postJson(self::ROUTE, $this->report(), $this->headers(token: 'not-the-token'));

        $response->assertStatus(401);
        $this->assertNothingWasWritten();
    }

    /** The token alone is not the credential: the courier's own platform header is half of it, and a caller holding the token without it is refused. */
    public function test_the_right_token_without_the_platform_header_is_refused(): void
    {
        $this->anOrder(status: 'confirmed');

        $response = $this->postJson(self::ROUTE, $this->report(), ['Authorization' => 'Bearer ' . self::TOKEN]);

        $response->assertStatus(401);
        $this->assertNothingWasWritten();
    }

    /** A token left in the settings of an integration nobody has switched on is not a credential either -- the middleware fails closed. */
    public function test_the_right_token_is_refused_while_the_integration_is_switched_off(): void
    {
        $this->anOrder(status: 'confirmed');
        $this->switchTheIntegrationOn(enabled: false);

        $response = $this->postJson(self::ROUTE, $this->report(), $this->headers());

        $response->assertStatus(401);
        $this->assertNothingWasWritten();
    }

    public function test_a_status_code_the_courier_does_not_have_is_refused_and_writes_nothing(): void
    {
        $this->anOrder(status: 'confirmed');

        $response = $this->postJson(self::ROUTE, $this->report(code: 99), $this->headers());

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Unknown status code');
        $this->assertNothingWasWritten();
    }

    public function test_a_report_about_an_order_that_is_not_there_is_answered_and_writes_nothing(): void
    {
        $response = $this->postJson(self::ROUTE, $this->report(reference: 'no-such-parcel'), $this->headers());

        $response->assertStatus(404);
        $response->assertJsonPath('success', false);
        $this->assertNothingWasWritten();
    }

    public function test_an_intermediate_state_is_recorded_in_the_parcel_the_order_and_the_timeline(): void
    {
        $orderId = $this->anOrder(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($orderId);

        $response = $this->postJson(self::ROUTE, $this->report(), $this->headers());

        $response->assertStatus(200);
        $response->assertJsonPath('order_status_applied', true);

        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(self::SAFE_CODE, (int) DB::table('delivery_syria_parcels')->where('order_id', $orderId)->value('courier_status'));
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
        $orderId = $this->anOrder(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($orderId);

        $response = $this->postJson(self::ROUTE, $this->report(code: DeliverySyriaStatus::DELIVERED), $this->headers());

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
        $orderId = $this->anOrder(status: 'processing');
        $this->aParcelDispatchedThroughUs($orderId);

        $response = $this->postJson(self::ROUTE, $this->report(code: DeliverySyriaStatus::CANCELED), $this->headers());

        $response->assertStatus(200);
        $response->assertJsonPath('order_status_applied', false);
        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'));
    }

    /** An order the platform has already finished is not walked backwards by a courier report that arrives late. */
    public function test_an_order_already_finished_is_not_resurrected_by_an_intermediate_report(): void
    {
        $orderId = $this->anOrder(status: 'delivered');
        $this->aParcelDispatchedThroughUs($orderId);

        $response = $this->postJson(self::ROUTE, $this->report(), $this->headers());

        $response->assertStatus(200);
        $response->assertJsonPath('order_status_applied', false);
        $this->assertSame('delivered', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame('delivered', DB::table('order_status_histories')->where('order_id', $orderId)->value('status'));
    }

    /** The courier may name the order by any of the four references the integration ever gave it; each one finds the same order. */
    public function test_the_order_is_found_by_the_tracking_number_by_its_own_id_and_by_the_third_party_tracking_id(): void
    {
        $byTracking = $this->anOrder(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($byTracking, invoice: 'DS-INV-A', tracking: 'TRACK-A');
        $byId = $this->anOrder(status: 'confirmed');
        $byThirdParty = $this->anOrder(status: 'confirmed', thirdPartyTracking: 'TP-9');

        foreach ([
            'TRACK-A' => $byTracking,
            (string) $byId => $byId,
            'TP-9' => $byThirdParty,
        ] as $reference => $expectedOrderId) {
            $response = $this->postJson(self::ROUTE, $this->report(reference: (string) $reference), $this->headers());

            $response->assertStatus(200);
            $response->assertJsonPath('order_id', $expectedOrderId);
        }

        $this->assertSame(3, DB::table('delivery_syria_parcels')->count(), 'the two orders that were not dispatched through us get a ledger row of their own');
    }

    /** A second report about one parcel updates the row the dispatch wrote; it does not file a second ledger row for the same order. */
    public function test_a_second_report_about_one_parcel_updates_its_row_rather_than_adding_another(): void
    {
        $orderId = $this->anOrder(status: 'confirmed');
        $this->aParcelDispatchedThroughUs($orderId);

        $this->postJson(self::ROUTE, $this->report(), $this->headers())->assertStatus(200);
        $this->postJson(self::ROUTE, $this->report(code: DeliverySyriaStatus::SHIPPED, note: 'left the hub'), $this->headers())->assertStatus(200);

        $this->assertSame(1, DB::table('delivery_syria_parcels')->where('order_id', $orderId)->count());
        $parcel = DB::table('delivery_syria_parcels')->where('order_id', $orderId)->first();
        $this->assertSame(DeliverySyriaStatus::SHIPPED, (int) $parcel->courier_status);
        $this->assertSame('left the hub', $parcel->note);
        $this->assertSame('out_for_delivery', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(2, DB::table('order_status_histories')->where('order_id', $orderId)->count(), 'both reports are on the timeline');
    }

    /** @return array<string, string> */
    private function headers(string $token = self::TOKEN): array
    {
        return [
            'Authorization' => 'Bearer ' . $token,
            'X-Platform' => DeliverySyriaConfigService::INBOUND_PLATFORM,
        ];
    }

    /** @return array<string, mixed> */
    private function report(?string $reference = null, int $code = self::SAFE_CODE, ?string $note = null): array
    {
        $report = ['product_order_id' => $reference ?? self::INVOICE, 'status' => $code];

        return $note === null ? $report : $report + ['note' => $note];
    }

    private function anOrder(string $status, ?string $thirdPartyTracking = null): int
    {
        return (int) DB::table('orders')->insertGetId([
            'order_status' => $status,
            'third_party_delivery_tracking_id' => $thirdPartyTracking,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function aParcelDispatchedThroughUs(int $orderId, string $invoice = self::INVOICE, string $tracking = 'TRACK-1'): void
    {
        DB::table('delivery_syria_parcels')->insert([
            'order_id' => $orderId,
            'invoice_no' => $invoice,
            'tracking_number' => $tracking,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assertNothingWasWritten(): void
    {
        $this->assertSame(0, DB::table('order_status_histories')->count(), 'a refused report leaves no timeline entry');
        $this->assertSame(0, DB::table('delivery_syria_parcels')->whereNotNull('courier_status')->count(), 'and no courier status in the ledger');
    }

    private function buildTheTablesTheWebhookWrites(): void
    {
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        // Only the columns this path reads or writes. `order_status` is the column under test; the tracking id is one of the four references the
        // courier may name the order by (2022_03_17_070200_add_delivery_info_to_orders_table: a nullable string).
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('pending');
            $table->string('third_party_delivery_tracking_id')->nullable();
            $table->timestamps();
        });

        $this->runTheTimelineMigration();

        // No migration creates this table in this repository; declared from App\Models\DeliverySyriaParcel's own $fillable and $casts.
        Schema::create('delivery_syria_parcels', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('invoice_no')->nullable();
            $table->string('parcel_id')->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('wallet_status')->nullable();
            $table->decimal('delivery_charge', 40, 20)->nullable();
            $table->string('company_type')->nullable();
            $table->string('governorate')->nullable();
            $table->decimal('weight', 40, 20)->nullable();
            $table->integer('courier_status')->nullable();
            $table->string('courier_status_label')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('status_updated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Creates the order timeline by running its real migration, so the shape under test is production's rather than a hand-written copy.
     *
     * It is an OLD-STYLE migration -- a named class, not the anonymous class later ones return -- so the file can be required only once in a
     * process. Each test builds its own database, so the class is loaded once and `up()` is called every time.
     */
    private function runTheTimelineMigration(): void
    {
        if (!class_exists(\CreateOrderStatusHistoriesTable::class, autoload: false)) {
            require database_path('migrations/2022_10_17_114744_create_order_status_histories_table.php');
        }

        (new \CreateOrderStatusHistoriesTable())->up();
    }

    private function switchTheIntegrationOn(bool $enabled = true): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => DeliverySyriaConfigService::SETTING_KEY],
            ['value' => json_encode([
                'status' => $enabled ? 1 : 0,
                'webhook_token' => Crypt::encryptString(self::TOKEN),
            ])],
        );
        Cache::flush();
    }
}
