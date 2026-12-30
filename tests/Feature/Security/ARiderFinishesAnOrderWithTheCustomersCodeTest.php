<?php

namespace Tests\Feature\Security;

use App\Events\OrderStatusEvent;
use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\User;
use App\Services\Delivery\TheCustomersDeliveryCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakesThePushService;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * While the shop asks for the customer's delivery code, a rider neither finishes an order nor marks it paid before that code was entered. While it does
 * not ask, nothing is different.
 */
class ARiderFinishesAnOrderWithTheCustomersCodeTest extends TestCase
{
    use FakesThePushService;
    use OpensTheWholeShop;

    private const ORDER = WholeShop::CUSTOMERS_ORDER;

    private const CODE = '482913';

    /** What a delivery writes: the order and its trail, everybody who is paid by it, the stock and the points. */
    private const WATCHED = ['orders', 'order_details', 'order_status_histories', 'order_edit_histories', 'deliveryman_wallets', 'delivery_man_transactions', 'seller_wallets', 'admin_wallets', 'order_transactions', 'wallet_transactions', 'loyalty_point_transactions', 'users', 'products'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class]);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');
        $this->configureThePushService(privateKey: $this->theThrowawayPrivateKey());

        DB::table('orders')->where('id', self::ORDER)->update([
            'order_status' => 'out_for_delivery', 'payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery', 'verification_status' => 0,
            'verification_code' => self::CODE, 'is_guest' => 0, 'deliveryman_charge' => 7,
        ]);
        DB::table('users')->update(['cm_firebase_token' => 'the-telephone-of-a-customer']);
        $this->askForTheCode();
        $this->withToken(WholeShop::RIDER_TOKEN);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_an_order_is_not_delivered_before_the_code_was_entered_and_nothing_moves(): void
    {
        $before = $this->whatIsWritten();
        Event::fake([OrderStatusEvent::class]);

        $this->deliver()->assertOk()->assertExactJson(['success' => 0, 'message' => translate('enter_the_customers_delivery_code_first')]);

        $this->assertSame($before, $this->whatIsWritten());
        Event::assertNotDispatched(OrderStatusEvent::class);
        Http::assertNothingSent();
    }

    public function test_an_order_is_not_marked_paid_before_the_code_was_entered(): void
    {
        $before = $this->whatIsWritten();

        $this->markPaid()->assertForbidden()->assertJsonPath('message', translate('enter_the_customers_delivery_code_first'));
        $this->assertSame($before, $this->whatIsWritten());

        $this->enter(self::CODE)->assertOk();
        $this->markPaid()->assertOk();
        $this->assertSame('paid', $this->order()->payment_status);
    }

    /** The photographs of a delivery prove it to nobody but the shop. */
    public function test_the_photographs_of_a_delivery_are_not_the_code(): void
    {
        Storage::fake('public');
        $this->post('/api/v2/delivery-man/order-delivery-verification', ['order_id' => self::ORDER, 'image' => [UploadedFile::fake()->image('door.jpg')]], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(0, (int) $this->order()->verification_status);
        $this->deliver()->assertJsonPath('success', 0);
    }

    public function test_the_right_code_is_entered_and_the_order_is_delivered_once(): void
    {
        $this->enter((int) self::CODE)->assertOk();
        $this->deliver()->assertOk()->assertJsonMissingPath('success');
        $this->assertSame(['delivered', 'paid'], [$this->order()->order_status, $this->order()->payment_status]);
        $delivered = $this->whatIsWritten();

        $this->deliver()->assertExactJson(['success' => 0, 'message' => 'order is already delivered.']);

        $this->assertSame($delivered, $this->whatIsWritten());
    }

    /** The second tap lands while the first has read the order and has not moved it yet. */
    public function test_two_deliveries_at_once_give_one_booking(): void
    {
        $this->enter(self::CODE)->assertOk();
        $second = null;
        $this->beforeTheMove(function () use (&$second): void {
            $second = $this->deliver();
        });

        $first = $this->deliver();

        $second->assertJsonPath('message', 'Order status updated successfully!');
        $first->assertExactJson(['success' => 0, 'message' => 'order is already delivered.']);
        $this->assertSame(1, DB::table('delivery_man_transactions')->where(['delivery_man_id' => WholeShop::RIDER_ID, 'transaction_type' => 'deliveryman_charge', 'credit' => 7])->count());
        $this->assertSame(1, DB::table('order_status_histories')->where(['order_id' => self::ORDER, 'status' => 'delivered'])->count());
    }

    /** The code is replaced after the rider's tap was let through and before the order is moved. */
    public function test_a_code_replaced_in_between_stops_the_delivery(): void
    {
        $this->enter(self::CODE)->assertOk();
        $this->beforeTheMove(fn () => app(TheCustomersDeliveryCode::class)->replace($this->orderModel()));
        $wallets = DB::table('deliveryman_wallets')->get()->toJson();

        $this->deliver()->assertExactJson(['success' => 0, 'message' => translate('enter_the_customers_delivery_code_first')]);

        $this->assertSame(['out_for_delivery', 'unpaid'], [$this->order()->order_status, $this->order()->payment_status]);
        $this->assertSame($wallets, DB::table('deliveryman_wallets')->get()->toJson());
    }

    /** @return array<string, array{mixed}> */
    public static function whatIsNotTheCode(): array
    {
        return ['another code' => ['482914'], 'nothing' => [null], 'the code as a fraction' => [self::CODE . '.0'], 'a zero before it' => ['0' . self::CODE], 'yes' => [true], 'a list' => [[self::CODE]]];
    }

    #[DataProvider('whatIsNotTheCode')]
    public function test_a_wrong_code_proves_nothing(mixed $typed): void
    {
        $this->enter($typed)->assertForbidden()->assertJsonPath('message', translate('invalid_otp'));

        $this->assertSame(0, (int) $this->order()->verification_status);
        $this->deliver()->assertJsonPath('success', 0);
    }

    public function test_after_five_wrong_codes_the_right_one_has_to_wait_and_a_new_code_does_not_start_the_count_again(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->enter('111111')->assertForbidden();
        }
        $this->enter(self::CODE)->assertStatus(429);
        $this->resend()->assertOk();
        $this->enter($this->order()->verification_code)->assertStatus(429);

        $this->travel(16)->minutes();

        $this->enter($this->order()->verification_code)->assertOk();
    }

    /** @return array<string, array{string}> */
    public static function noCode(): array
    {
        return ['the zero of the till' => ['0'], 'an empty one' => [''], 'the zeros of the column' => ['000000']];
    }

    #[DataProvider('noCode')]
    public function test_an_order_without_a_code_is_proven_by_nothing_and_is_given_one_that_the_customer_is_sent(string $none): void
    {
        DB::table('orders')->where('id', self::ORDER)->update(['verification_code' => $none]);

        foreach ([$none, null, '0'] as $typed) {
            $this->enter($typed)->assertForbidden();
        }
        $this->deliver()->assertJsonPath('success', 0);

        $this->resend()->assertOk();
        $this->assertMatchesRegularExpression('/^[1-9]\d{5}$/', $this->order()->verification_code);
        $this->enter($this->order()->verification_code)->assertOk();
        $this->deliver()->assertOk();
        $this->assertSame('delivered', $this->order()->order_status);
    }

    /** A customer whose telephone cannot be written to reads the code on the page of their order, so the one they have is not replaced behind them. */
    public function test_a_code_that_cannot_be_sent_is_made_where_there_was_none_and_kept_where_there_was_one(): void
    {
        DB::table('users')->update(['cm_firebase_token' => null]);
        $unsent = translate('the_code_could_not_be_sent_the_customer_finds_it_on_the_page_of_the_order');

        $this->resend()->assertForbidden()->assertJsonPath('message', $unsent);
        $this->assertSame(self::CODE, $this->order()->verification_code);

        DB::table('orders')->where('id', self::ORDER)->update(['verification_code' => '0']);
        $this->resend()->assertForbidden()->assertJsonPath('message', $unsent);
        $this->enter($this->order()->verification_code)->assertOk();
    }

    /** An order the till sold and a rider carries is asked for its code like any other, so its customer has to be able to read it. */
    public function test_the_customer_of_an_order_of_the_till_that_a_rider_carries_reads_the_code_on_its_page(): void
    {
        DB::table('orders')->where('id', self::ORDER)->update(['order_type' => 'POS']);
        $this->withoutToken()->actingAs(User::query()->find(WholeShop::CUSTOMER_ID), 'customer');

        foreach (['account-order-details?id=', 'track-order/order-wise-result-view?order_id='] as $page) {
            $this->get("/$page" . self::ORDER)->assertOk()->assertSee(self::CODE);
        }

        DB::table('orders')->where('id', self::ORDER)->update(['delivery_man_id' => null]);
        $this->get('/account-order-details?id=' . self::ORDER)->assertOk()->assertDontSee(self::CODE);
    }

    public function test_a_proven_order_stays_proven_after_another_edit_and_not_after_a_new_code(): void
    {
        $this->enter(self::CODE)->assertOk();

        $this->putJson('/api/v2/delivery-man/update-expected-delivery', ['order_id' => self::ORDER, 'expected_delivery_date' => '2030-01-01'])->assertOk();
        $this->assertSame(1, (int) $this->order()->verification_status);

        $this->resend()->assertOk();
        $this->assertSame(0, (int) $this->order()->verification_status);
        $this->deliver()->assertJsonPath('success', 0);
        $this->enter(self::CODE)->assertForbidden();
    }

    public function test_nothing_else_a_rider_does_asks_for_the_code(): void
    {
        $this->putJson('/api/v2/delivery-man/update-order-status', ['order_id' => self::ORDER, 'status' => 'returned', 'cause' => 'nobody is home'])->assertOk();

        $this->assertSame('returned', $this->order()->order_status);
    }

    public function test_a_shop_that_does_not_ask_for_the_code_has_its_orders_delivered_and_paid_without_it(): void
    {
        $this->askForTheCode(asked: false);

        $this->markPaid()->assertOk()->assertExactJson(['message' => translate('Payment status updated')]);
        $this->deliver()->assertOk()->assertJsonMissingPath('success');

        $this->assertSame(['delivered', 'paid', 0], [$this->order()->order_status, $this->order()->payment_status, (int) $this->order()->verification_status]);
        $this->assertSame(1, DB::table('delivery_man_transactions')->where(['delivery_man_id' => WholeShop::RIDER_ID, 'transaction_type' => 'deliveryman_charge', 'credit' => 7])->count());
    }

    private function askForTheCode(bool $asked = true): void
    {
        BusinessSetting::query()->updateOrCreate(['type' => 'order_verification'], ['value' => (int) $asked]);
        Cache::flush();
    }

    /** Runs once, just before the statement that moves the order to delivered. */
    private function beforeTheMove(callable $meanwhile): void
    {
        $isAwaited = true;
        DB::connection()->beforeExecuting(static function (string $query, array $bindings) use ($meanwhile, &$isAwaited): void {
            if ($isAwaited && preg_match('/^update .orders. .*.order_status. !=/', $query) === 1) {
                $isAwaited = false;
                $meanwhile();
            }
        });
    }

    private function deliver(): TestResponse
    {
        return $this->putJson('/api/v2/delivery-man/update-order-status', ['order_id' => self::ORDER, 'status' => 'delivered']);
    }

    private function markPaid(): TestResponse
    {
        return $this->putJson('/api/v2/delivery-man/update-payment-status', ['order_id' => self::ORDER, 'payment_status' => 'paid']);
    }

    private function enter(mixed $code): TestResponse
    {
        return $this->postJson('/api/v2/delivery-man/verify-order-delivery-otp', ['order_id' => self::ORDER, 'verification_code' => $code]);
    }

    private function resend(): TestResponse
    {
        return $this->postJson('/api/v2/delivery-man/resend-verification-code', ['order_id' => self::ORDER]);
    }

    private function order(): object
    {
        return DB::table('orders')->find(self::ORDER);
    }

    private function orderModel(): Order
    {
        return Order::query()->findOrFail(self::ORDER);
    }

    /** @return array<string, string> */
    private function whatIsWritten(): array
    {
        return array_combine(self::WATCHED, array_map(static fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(), self::WATCHED));
    }
}
