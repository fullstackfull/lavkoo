<?php

namespace Tests\Feature\Refund;

use App\Events\DigitalProductOtpVerificationEvent;
use App\Models\Order;
use App\Services\Refund\GuestOrderKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\Wallet\WalletTables;

/** A guest calls their order off or sends goods back after a code that went to the contact of the order. Its number and phone alone open neither. */
class AGuestOpensTheirOrderWithACodeTest extends ApiAddressTestCase
{
    use BuildsTheSettlementTables;
    use FollowsASaleThroughTheSellersAccounts;

    private const PHONE = '+966500000321';

    private const EMAIL = 'guest@example.test';

    private object $order;

    private ?string $code = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheLedgerOfTheCustomersWallet();
        $this->createTheSettlementTables();
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
        WalletTables::setSetting(GuestOrderKey::RULE, '1');
        WalletTables::setSetting('mail_config', json_encode(['status' => 1]));
        WalletTables::setSetting('refund_day_limit', '14');
        if (!Schema::hasTable('guest_users')) {
            Schema::create('guest_users', static function (Blueprint $table): void {
                $table->id();
                $table->string('ip_address')->nullable();
                $table->string('fcm_token')->nullable();
                $table->timestamps();
            });
        }
        Event::forget(DigitalProductOtpVerificationEvent::class);
        Event::listen(DigitalProductOtpVerificationEvent::class, function (DigitalProductOtpVerificationEvent $sent): bool {
            $this->assertSame(self::EMAIL, $sent->email);
            $this->code = $sent->data['verificationCode'];

            return false;
        });

        $this->order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100);
        $address = json_encode(['contact_person_name' => 'A guest', 'phone' => self::PHONE, 'email' => self::EMAIL, 'country' => 'SA']);
        DB::table('orders')->where('id', $this->order->id)->update([
            'is_guest' => 1, 'customer_id' => 77, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery', 'shipping_address_data' => $address, 'billing_address_data' => $address,
        ]);
        $this->nobodyIsSignedIn();
    }

    public function test_the_number_and_the_phone_alone_open_nothing(): void
    {
        $this->post(route('guest-order.call-off', ['id' => $this->order->id]))->assertForbidden();
        $this->askForACode('+966500000999');
        $this->assertNull($this->code);

        $this->askForACode()->assertRedirect(route('guest-order.show', ['id' => $this->order->id]));
        $this->assertNotNull($this->code);
        $this->post(route('guest-order.call-off', ['id' => $this->order->id]))->assertForbidden();
        $this->post(route('guest-order.send-back', ['id' => $this->order->id]), ['order_details_id' => 1, 'refund_reason' => 'x'])->assertForbidden();
        $this->assertSame('pending', DB::table('orders')->value('order_status'));
    }

    public function test_with_the_code_an_order_nobody_started_on_is_called_off(): void
    {
        $this->askForACode();
        $this->enter($this->code);
        $this->post(route('guest-order.call-off', ['id' => $this->order->id]))->assertRedirect();

        $this->assertSame('canceled', DB::table('orders')->where('id', $this->order->id)->value('order_status'));
        $this->assertDatabaseHas('order_status_histories', ['order_id' => $this->order->id, 'status' => 'canceled', 'user_type' => 'customer']);
    }

    public function test_a_code_opens_once_and_five_wrong_ones_end_it(): void
    {
        $keys = app(GuestOrderKey::class);
        $order = Order::query()->find($this->order->id);
        $this->askForACode();
        $wrong = $this->code === '111111' ? '222222' : '111111';
        foreach (range(1, 5) as $try) {
            $this->assertNull($keys->openWith(order: $order, code: $wrong), "try {$try}");
        }
        $this->assertNull($keys->openWith(order: $order, code: $this->code), 'the right one comes too late');

        Cache::forget("guest-order-wait:{$order->id}");
        $this->askForACode();
        $key = $keys->openWith(order: $order, code: $this->code);
        $this->assertTrue($keys->opens(order: $order, key: $key));
        $this->assertNull($keys->openWith(order: $order, code: $this->code), 'the same code twice');
        $this->travel(31)->minutes();
        $this->assertFalse($keys->opens(order: $order, key: $key));
    }

    public function test_another_code_has_to_wait_and_only_so_many_go_out_in_an_hour(): void
    {
        $keys = app(GuestOrderKey::class);
        $order = Order::query()->find($this->order->id);

        $this->assertSame([GuestOrderKey::SENT, GuestOrderKey::WAIT], [$keys->send($order), $keys->send($order)]);
        foreach (range(2, 5) as $time) {
            Cache::forget("guest-order-wait:{$order->id}");
            $this->assertSame(GuestOrderKey::SENT, $keys->send($order));
        }
        Cache::forget("guest-order-wait:{$order->id}");
        $this->assertSame(GuestOrderKey::WAIT, $keys->send($order));
    }

    public function test_what_arrived_is_sent_back_and_its_money_does_not_go_to_a_wallet(): void
    {
        $this->deliverTheOrder($this->order);
        $this->nobodyIsSignedIn();
        $line = DB::table('order_details')->where('order_id', $this->order->id)->value('id');
        DB::table('order_details')->update(['refund_started_at' => now()]);
        $this->askForACode();
        $this->enter($this->code);
        View::addLocation(resource_path('themes/default'));

        $this->post(route('guest-order.send-back', ['id' => $this->order->id]), ['order_details_id' => $line, 'refund_reason' => 'It leaks'])->assertRedirect(route('guest-order.show', ['id' => $this->order->id]));
        $this->get(route('guest-order.show', ['id' => $this->order->id]))->assertOk()->assertSee('It leaks');
        $refund = DB::table('refund_requests')->sole();
        $this->assertSame([1, 0, 100.0, 'pending'], [(int) $refund->is_guest, (int) $refund->customer_id, (float) $refund->amount, $refund->status]);

        $this->openTheAdminPanel();
        $decide = fn (string $way): TestResponse => $this->postJson(route('admin.refund-section.refund.refund-status-update'), ['id' => $refund->id, 'refund_status' => 'refunded', 'approved_note' => 'It leaks', 'payment_method' => $way, 'payment_info' => 'by hand']);
        $decide('customer_wallet')->assertOk()->assertJsonStructure(['error']);
        $this->assertSame('pending', DB::table('refund_requests')->value('status'));
        $decide('manual')->assertOk()->assertJsonMissingPath('error');
        $this->assertSame(['refunded', 100.0], [DB::table('refund_requests')->value('status'), (float) DB::table('refund_transactions')->sole()->amount]);
        $this->assertDatabaseCount('wallet_transactions', 0);
    }

    public function test_the_app_does_the_same_with_the_key_it_is_given(): void
    {
        $asked = ['order_id' => $this->order->id];
        $post = fn (string $what, array $with = []): TestResponse => $this->postJson("/api/v1/order/guest/{$what}", $asked + $with);

        $post('code', ['phone_number' => '+966500000999'])->assertStatus(403);
        $post('code', ['phone_number' => self::PHONE])->assertOk()->assertJson(['sent_to' => ['••••321', 'g••••@example.test']]);
        foreach (['show', 'call-off'] as $what) {
            $post($what, ['key' => 'x'])->assertStatus(403);
        }
        $post('open', ['code' => 'no'])->assertStatus(403);
        $key = $post('open', ['code' => $this->code])->assertOk()->json('key');
        $post('show', ['key' => $key])->assertOk()->assertJson(['may_be_called_off' => true, 'lines' => [['may_go_back' => false, 'pieces_left' => 1]]]);
        $post('call-off', ['key' => $key])->assertOk();
        $post('call-off', ['key' => $key])->assertStatus(403);
        $this->assertSame('canceled', DB::table('orders')->value('order_status'));
    }

    public function test_nothing_is_offered_while_it_is_off_or_for_an_order_of_an_account(): void
    {
        DB::table('orders')->update(['is_guest' => 0]);
        $this->askForACode();
        DB::table('orders')->update(['is_guest' => 1]);
        WalletTables::setSetting(GuestOrderKey::RULE, '0');
        $this->askForACode();

        $this->assertNull($this->code);
    }

    private function nobodyIsSignedIn(): void
    {
        $this->flushSession();
        $this->flushHeaders();
        app('auth')->forgetGuards();
    }

    private function askForACode(string $phone = self::PHONE): TestResponse
    {
        return $this->from('/track-order')->post(route('guest-order.code'), ['order_id' => $this->order->id, 'phone_number' => $phone]);
    }

    private function enter(string $code): void
    {
        $this->post(route('guest-order.open', ['id' => $this->order->id]), ['code' => $code])->assertRedirect(route('guest-order.show', ['id' => $this->order->id]));
    }
}
