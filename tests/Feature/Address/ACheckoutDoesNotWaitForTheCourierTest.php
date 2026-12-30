<?php

namespace Tests\Feature\Address;

use App\Events\OrderPlacedEvent;
use App\Models\DeliverySyriaParcel;
use App\Models\Order;
use App\Services\DeliverySyria\DeliverySyriaConfigService;
use App\Services\DeliverySyria\ParcelDispatch;
use App\Services\Fulfillment\OrderPaymentStatusByHand;
use App\Services\Monitoring\Support\Clock;
use App\Support\WorkForTheClock;
use Closure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * The order is saved and the basket is empty before anybody outside hears of it: the courier and the letters come after the answer, a courier that
 * is not there is asked again, no parcel goes twice, and none goes before the money that has to come first.
 */
class ACheckoutDoesNotWaitForTheCourierTest extends ApiAddressTestCase
{
    private const HOST = 'https://delivery-syria.test';

    /** @var list<string> what happened, in its order */
    private array $happened = [];

    /** @var list<array<string, mixed>> the bodies the courier was sent */
    private array $sent = [];

    private ?Closure $courierAnswers = null;

    /** @var list<Migration> */
    private array $migrations = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        if (!Schema::hasColumn('shipping_methods', 'name')) {
            Schema::table('shipping_methods', static fn (Blueprint $table) => $table->string('name')->nullable());
        }
        foreach (['installation-tables/2026_08_10_800020_create_delivery_syria_parcels_table.php', 'migrations/2027_03_31_100000_a_parcel_says_how_far_its_sending_is.php'] as $file) {
            ($this->migrations[] = require database_path($file))->up();
        }
        foreach (['delivery_type', 'delivery_service_name', 'third_party_delivery_tracking_id', 'delivery_man_id', 'edit_due_amount'] as $column) {
            if (!Schema::hasColumn('orders', $column)) {
                Schema::table('orders', static fn (Blueprint $table) => $table->string($column)->nullable());
            }
        }
        if (!Schema::hasTable('order_edit_histories')) {
            ($this->migrations[] = require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        }
        DB::table('business_settings')->updateOrInsert(['type' => 'shipping_method'], ['value' => 'inhouse_shipping']);
        DB::table('shipping_methods')->updateOrInsert(['id' => 1], [
            'creator_id' => 0, 'creator_type' => 'admin', 'title' => 'Delivery Syria', 'name' => 'DeliverySyria', 'cost' => 15, 'duration' => '3', 'status' => true,
        ]);
        $this->theCourierIsOn();

        Http::fake([self::HOST . '/*' => function (SentRequest $request): mixed {
            $this->happened[] = 'the courier was called with ' . DB::table('carts')->count() . ' in the basket';
            $this->sent[] = $request->data();

            return $this->courierAnswers === null ? Http::response(['success' => true, 'parcel_id' => 'P-1', 'tracking_number' => 'T-1']) : ($this->courierAnswers)();
        }]);
        Event::listen(RequestHandled::class, function (): void {
            $this->happened[] = 'the customer was answered';
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('delivery_syria_parcels');
        Schema::dropIfExists('order_edit_histories');
        Schema::dropIfExists('monitoring_scheduled_runs');
        Schema::dropIfExists('jobs');

        parent::tearDown();
    }

    private function theCourierIsOn(array $also = []): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => DeliverySyriaConfigService::SETTING_KEY], ['value' => json_encode($also + [
            'status' => 1, 'base_url' => self::HOST, 'platform' => 'lavkoo', 'secret_token' => Crypt::encryptString('a-secret-token'),
        ])]);
        Cache::flush();
    }

    /** An order of 115 in cash, placed by the address the app uses. */
    private function placeAnOrder(): Order
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 15]);

        $this->asCustomer($customer)->getJson('/api/v1/customer/order/place?address_id=' . $address->id)->assertOk();

        return Order::latest('id')->firstOrFail();
    }

    /** The same order, paid another way and not sent yet. */
    private function anOrderNotSentYet(array $columns): Order
    {
        $this->courierAnswers = static fn () => Http::response(['success' => false, 'message' => 'not now']);
        $order = $this->placeAnOrder();
        DB::table('delivery_syria_parcels')->delete();
        DB::table('orders')->where('id', $order->id)->update($columns);
        [$this->courierAnswers, $this->sent, $this->happened] = [null, [], []];

        return $order->refresh();
    }

    private function parcel(): object
    {
        return DB::table('delivery_syria_parcels')->sole();
    }

    private function theClockComesRoundAfter(int $minutes): void
    {
        $this->travel($minutes)->minutes();
        $this->artisan('fulfillment:recover')->assertSuccessful();
    }

    public function test_the_customer_is_answered_before_the_courier_is_called_and_the_basket_is_empty_by_then(): void
    {
        $order = $this->placeAnOrder();

        $this->assertSame(['the customer was answered', 'the courier was called with 0 in the basket'], $this->happened);
        $this->assertSame(['sent', 'P-1', 'T-1', 1], [$this->parcel()->dispatch_state, $this->parcel()->parcel_id, $this->parcel()->tracking_number, (int) $this->parcel()->attempts]);
        $this->assertSame(['third_party_delivery', 'T-1'], [$order->delivery_type, $order->third_party_delivery_tracking_id]);
        $this->assertSame((float) $order->order_amount, (float) $this->sent[0]['cash_collection'], 'the cash of a cash order is collected in full');
    }

    /** The clock wrote its last run so many minutes ago; the shop keeps work for it in its own table. */
    private function theClockRan(int $minutesAgo): void
    {
        config(['monitoring.connection' => config('database.default')]);
        require_once database_path('migrations/2022_04_19_095926_create_jobs_table.php');
        Schema::hasTable('jobs') || (new \CreateJobsTable())->up();
        Schema::dropIfExists('monitoring_scheduled_runs');
        Schema::create('monitoring_scheduled_runs', static function (Blueprint $table): void {
            $table->id();
            $table->string('task');
            $table->string('status', 20);
            $table->timestamp('started_at')->nullable();
        });
        DB::table('monitoring_scheduled_runs')->insert(['task' => WorkForTheClock::TASK, 'status' => 'success', 'started_at' => Clock::now()->subMinutes($minutesAgo)->toDateTimeString()]);
    }

    public function test_where_the_server_cannot_close_the_answer_the_clock_calls_the_courier_and_sends_the_letters(): void
    {
        $this->theClockRan(minutesAgo: 1);
        $languages = [];
        Event::listen(OrderPlacedEvent::class, function () use (&$languages): void {
            $this->happened[] = 'somebody was told';
            $languages[] = [getDefaultLanguage(), app()->getLocale()];
        });
        $order = $this->placeAnOrder();

        $this->assertSame(['the customer was answered'], $this->happened, 'whoever ordered waited for nobody');
        $this->assertSame(['queued', 0], [$this->parcel()->dispatch_state, (int) $this->parcel()->attempts]);
        $this->assertSame(1, WorkForTheClock::waiting()['count']);

        session()->put('local', 'en');
        $this->theClockComesRoundAfter(minutes: 1);

        $this->assertContains('somebody was told', $this->happened);
        $this->assertSame([(string) $order->id], array_column($this->sent, 'invoice_no'));
        $this->assertSame(['sent', 0], [$this->parcel()->dispatch_state, WorkForTheClock::waiting()['count']]);
        $this->assertSame('en', session('local'), 'the clock is left as it was');

        $told = count($languages);
        $this->theClockComesRoundAfter(minutes: 1);
        $this->assertSame([$told, 1], [count($languages), count($this->sent)], 'once each');
    }

    /** @return array<string, array{?int}> minutes since the last run, null where nobody writes them down */
    public static function clocksNobodyMayRelyOn(): array
    {
        return ['it stopped an hour ago' => [60], 'it never ran' => [null]];
    }

    #[DataProvider('clocksNobodyMayRelyOn')]
    public function test_where_the_clock_does_not_run_either_everything_is_done_at_once(?int $minutesAgo): void
    {
        $minutesAgo === null || $this->theClockRan(minutesAgo: $minutesAgo);
        Event::listen(OrderPlacedEvent::class, function (): void {
            $this->happened[] = 'somebody was told';
        });

        $this->placeAnOrder();

        $this->assertContains('somebody was told', $this->happened);
        $this->assertSame('sent', $this->parcel()->dispatch_state);
    }

    public function test_a_letter_that_cannot_be_kept_is_sent_at_once(): void
    {
        $this->theClockRan(minutesAgo: 1);
        Schema::drop('jobs');
        Event::listen(OrderPlacedEvent::class, function (): void {
            $this->happened[] = 'somebody was told';
        });

        $this->placeAnOrder();

        $this->assertContains('somebody was told', $this->happened);
    }

    /** The clock stopped after the parcel was left for it: the administration sees it and can send it. */
    public function test_a_parcel_the_clock_did_not_fetch_is_listed(): void
    {
        $this->theClockRan(minutesAgo: 1);
        $this->placeAnOrder();
        $this->assertCount(0, app(ParcelDispatch::class)->thatDidNotGo());

        $this->travel(20)->minutes();

        $this->assertCount(1, app(ParcelDispatch::class)->thatDidNotGo());
    }

    public function test_a_shop_with_a_worker_hands_the_parcel_to_its_queue(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();

        $order = $this->placeAnOrder();

        $this->assertSame([[], 'queued'], [$this->sent, $this->parcel()->dispatch_state]);
        $handedOver = Queue::pushed(CallQueuedClosure::class);
        $this->assertCount(1, $handedOver);
        $handedOver->first()->handle(app());
        $this->assertSame([(string) $order->id], array_column($this->sent, 'invoice_no'));
    }

    public function test_the_letters_leave_after_the_answer_and_one_that_cannot_be_sent_costs_the_order_nothing(): void
    {
        Event::listen(OrderPlacedEvent::class, function (): void {
            $this->happened[] = 'somebody was told';

            throw new RuntimeException('the mail server is away');
        });

        $this->placeAnOrder();

        $this->assertSame('the customer was answered', $this->happened[0]);
        $this->assertContains('somebody was told', $this->happened);
        $this->assertContains('the courier was called with 0 in the basket', $this->happened);
    }

    public function test_a_courier_that_cannot_be_reached_is_asked_again_and_the_administration_sees_why(): void
    {
        $this->courierAnswers = static fn () => throw new ConnectionException('timed out');
        $order = $this->placeAnOrder();

        $this->assertSame(['queued', 1], [$this->parcel()->dispatch_state, (int) $this->parcel()->attempts]);
        $this->assertStringContainsString('timed out', $this->parcel()->last_error);
        $this->assertCount(1, app(ParcelDispatch::class)->thatDidNotGo());

        $this->theClockComesRoundAfter(minutes: 1);
        $this->assertCount(1, $this->sent, 'not before its time');

        $this->courierAnswers = null;
        $this->theClockComesRoundAfter(minutes: 2);
        $this->theClockComesRoundAfter(minutes: 30);

        $this->assertCount(2, $this->sent, 'and no more once it has arrived');
        $this->assertSame([(string) $order->id, (string) $order->id], array_column($this->sent, 'invoice_no'), 'under the one number the courier takes once');
        $this->assertSame(['sent', null], [$this->parcel()->dispatch_state, $this->parcel()->last_error]);
    }

    public function test_a_courier_that_never_answers_is_given_up_and_left_to_a_person(): void
    {
        $this->courierAnswers = static fn () => Http::response('busy', 503);
        $this->placeAnOrder();

        foreach (range(1, 10) as $round) {
            $this->theClockComesRoundAfter(minutes: 400);
        }

        $this->assertCount(6, $this->sent);
        $this->assertSame('failed', $this->parcel()->dispatch_state);
    }

    public function test_a_courier_that_says_no_is_not_asked_again_and_a_person_sends_it_after_the_repair(): void
    {
        $this->courierAnswers = static fn () => Http::response(['success' => false, 'message' => 'Unknown hub']);
        $order = $this->placeAnOrder();
        $this->theClockComesRoundAfter(minutes: 400);

        $this->assertCount(1, $this->sent);
        $this->assertSame(['failed', 'Unknown hub'], [$this->parcel()->dispatch_state, $this->parcel()->last_error]);

        $this->courierAnswers = null;
        $byHand = fn (): array => app(ParcelDispatch::class)->sendByHand(order: $order, governorate: 'Damascus', weight: 2, deliveryCost: 10);
        $this->assertTrue($byHand()['success']);
        $this->assertTrue($byHand()['refused'], 'a second press sends nothing');
        $this->assertCount(2, $this->sent);
    }

    public function test_two_who_come_at_once_send_one_parcel(): void
    {
        $order = $this->anOrderNotSentYet(['payment_status' => 'unpaid']);
        $parcels = app(ParcelDispatch::class);
        // While the first is at the courier, the clock and a person come by.
        $this->courierAnswers = function () use ($parcels, $order): mixed {
            $this->courierAnswers = null;
            $parcels->send(orderId: $order->id);
            $parcels->sendWaiting();
            $this->assertTrue($parcels->sendByHand(order: $order, governorate: 'Damascus', weight: 1, deliveryCost: 1)['refused']);

            return Http::response(['success' => true, 'parcel_id' => 'P-1', 'tracking_number' => 'T-1']);
        };

        $parcels->ordersPlaced(orderIds: [$order->id]);
        $parcels->ordersPlaced(orderIds: [$order->id]);

        $this->assertCount(1, $this->sent);
        $this->assertSame('P-1', $this->parcel()->parcel_id);
    }

    public function test_the_parcel_of_a_transfer_waits_for_its_confirmation_and_leaves_with_nothing_to_collect(): void
    {
        $order = $this->anOrderNotSentYet(['payment_status' => 'unpaid', 'payment_method' => 'offline_payment']);
        $parcels = app(ParcelDispatch::class);

        $parcels->ordersPlaced(orderIds: [$order->id]);
        $this->theClockComesRoundAfter(minutes: 400);
        $this->assertSame([[], 'waits_for_payment'], [$this->sent, $this->parcel()->dispatch_state]);
        $this->assertTrue($parcels->sendByHand(order: $order, governorate: 'Damascus', weight: 1, deliveryCost: 1)['refused'], 'and no button sends it');

        app(OrderPaymentStatusByHand::class)->receiveAll(orderId: $order->id, note: 'the desk');

        $this->assertCount(1, $this->sent);
        $this->assertSame(['0', '0'], [$this->sent[0]['cash_collection'], $this->sent[0]['cod_amount2']]);
    }

    public function test_a_shop_may_let_the_parcel_of_a_transfer_go_earlier_and_still_nothing_is_collected(): void
    {
        $this->theCourierIsOn(['send_before_payment_is_confirmed' => 1]);
        $order = $this->anOrderNotSentYet(['payment_status' => 'unpaid', 'payment_method' => 'offline_payment']);

        app(ParcelDispatch::class)->ordersPlaced(orderIds: [$order->id]);

        $this->assertSame('0', $this->sent[0]['cash_collection']);
    }

    public function test_the_parcel_of_an_order_that_was_canceled_meanwhile_stays(): void
    {
        $this->courierAnswers = static fn () => throw new ConnectionException('timed out');
        $order = $this->placeAnOrder();
        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'canceled']);
        $this->courierAnswers = null;

        $this->theClockComesRoundAfter(minutes: 5);

        $this->assertCount(1, $this->sent);
        $this->assertSame('not_needed', $this->parcel()->dispatch_state);
    }

    public function test_the_columns_come_and_go_and_a_shop_without_them_still_sends(): void
    {
        $this->migrations[1]->down();
        $this->assertFalse(Schema::hasColumn('delivery_syria_parcels', 'dispatch_state'));

        $this->placeAnOrder();

        $this->assertSame(['the customer was answered', 'the courier was called with 0 in the basket'], $this->happened);
        $this->assertSame('P-1', $this->parcel()->parcel_id);

        $this->migrations[1]->up();
        $this->assertNull($this->parcel()->dispatch_state, 'a parcel from before is left as it is');
        $this->assertTrue(DeliverySyriaParcel::first()->isWithTheCourier());
    }
}
