<?php

namespace Tests\Feature\Refund;

use App\Models\User;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\SellsPaysEditsAndGivesBack;

/**
 * SEL-05: an order of 100 that was paid in advance is edited, and the shop settles the difference with nothing but its app.
 *
 * Every status of such an order waits for the difference, so an app that could not settle it left the order standing. The two addresses go through
 * the service of the panel's own buttons, and what they leave is compared with what the panel leaves.
 */
class AShopSettlesAnEditFromItsAppTest extends ApiAddressTestCase
{
    use SellsPaysEditsAndGivesBack;

    private const SHOP = 7;

    private const ANOTHER_SHOP = 8;

    private const GIVE_BACK = '/api/v3/seller/orders/return-amount-to-customer';

    private const RECEIVED = '/api/v3/seller/orders/due-amount-mark-as-paid';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildASaleAndWhatCanHappenToItsMoney();
        $this->theRecordOfPaymentsIsInstalled();
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        $this->anAccountFor('SA', $this->aCompanyIn('SA')->id);
        $this->theShopConvertsAtTheRateOfTheDay('SAR', 2);
        $this->theRateOfBecomes('SAR', 1.0);
        Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());
    }

    protected function tearDown(): void
    {
        $this->dropASaleAndWhatCanHappenToItsMoney();
        parent::tearDown();
    }

    /** @return iterable<string, array{0: string, 1: float}> */
    public static function howItGoesBack(): iterable
    {
        yield 'into the wallet of the customer' => ['wallet', 40.0];
        yield 'out of the hand of the shop' => ['manually', 0.0];
    }

    #[DataProvider('howItGoesBack')]
    public function test_what_an_edit_left_over_goes_back_once_and_the_order_can_move_on(string $method, float $credited): void
    {
        [$customer, $orderId] = $this->aHundredEditedTo(oneOfEach: false);
        $asked = ['order_id' => $orderId, 'amount' => 40, 'order_return_payment_method' => $method, 'order_return_payment_note' => 'after the edit'];

        $this->fromTheApp(self::GIVE_BACK, $asked)->assertOk()->assertJson(['status' => 'success']);
        $this->fromTheApp(self::GIVE_BACK, $asked)->assertForbidden();

        $order = DB::table('orders')->find($orderId);
        $edit = DB::table('order_edit_histories')->where('order_id', $orderId)->latest('id')->first();
        $this->assertEquals([0, 60], [$order->edit_return_amount, $order->order_amount]);
        $this->assertSame(['returned', $method, 'seller', self::SHOP], [$edit->order_return_payment_status, $edit->order_return_payment_method, $edit->edit_by, (int) $edit->edited_user_id]);
        $this->assertSame($credited, $this->creditedTo($customer));
    }

    public function test_an_amount_the_order_does_not_owe_and_a_wallet_that_is_closed_move_nothing(): void
    {
        [$customer, $orderId] = $this->aHundredEditedTo(oneOfEach: false);
        $asked = ['order_id' => $orderId, 'amount' => 40, 'order_return_payment_method' => 'wallet', 'order_return_payment_note' => 'after the edit'];

        $this->fromTheApp(self::GIVE_BACK, ['amount' => 41] + $asked)->assertForbidden()->assertJsonPath('errors.0.code', 'order');
        $this->fromTheApp(self::GIVE_BACK, ['order_return_payment_note' => ''] + $asked)->assertForbidden()->assertJsonPath('errors.0.code', 'order_return_payment_note');
        $this->shopSetting('wallet_status', 0);
        $this->fromTheApp(self::GIVE_BACK, $asked)->assertForbidden();

        $this->assertEquals(40, DB::table('orders')->where('id', $orderId)->value('edit_return_amount'));
        $this->assertSame(0.0, $this->creditedTo($customer));
    }

    public function test_cash_the_customer_pays_for_what_an_edit_added_is_recorded_and_added_to_the_order(): void
    {
        [, $orderId] = $this->aHundredEditedTo(oneOfEach: true);
        $this->assertEquals(60, DB::table('orders')->where('id', $orderId)->value('edit_due_amount'));

        // Nobody chose cash yet, so the balance is the customer's to pay in the app and nothing the shop could have in hand.
        $this->fromTheApp(self::RECEIVED, ['order_id' => $orderId])->assertForbidden();
        $this->fromTheApp('/api/v3/seller/orders/assign-order-in-cod', ['order_id' => $orderId])->assertOk();
        $this->fromTheApp(self::RECEIVED, ['order_id' => $orderId])->assertOk();
        $this->fromTheApp(self::RECEIVED, ['order_id' => $orderId])->assertForbidden();

        $order = DB::table('orders')->find($orderId);
        $this->assertEquals(['paid', 0, 160], [$order->payment_status, $order->edit_due_amount, $order->order_amount]);
        $this->assertSame('paid', DB::table('order_edit_histories')->where('order_id', $orderId)->latest('id')->value('order_due_payment_status'));
    }

    public function test_an_order_of_another_shop_is_not_found_and_nothing_of_it_moves(): void
    {
        [$customer, $orderId] = $this->aHundredEditedTo(oneOfEach: false);
        $before = DB::table('orders')->find($orderId);

        $this->fromTheApp(self::GIVE_BACK, ['order_id' => $orderId, 'amount' => 40, 'order_return_payment_method' => 'wallet', 'order_return_payment_note' => 'x'], self::ANOTHER_SHOP)
            ->assertNotFound()->assertJsonPath('errors.0.code', 'order');
        $this->fromTheApp(self::RECEIVED, ['order_id' => $orderId], self::ANOTHER_SHOP)->assertNotFound();

        $this->assertEquals($before, DB::table('orders')->find($orderId));
        $this->assertSame(0.0, $this->creditedTo($customer));
    }

    /** @return array{0: User, 1: int} an order of 60 and 40 that was paid, and then has only the first of them left, or a second piece of the first */
    private function aHundredEditedTo(bool $oneOfEach): array
    {
        [$kept, $second] = $products = $this->productsAt([60, 40], 'vendor');
        [$customer, $orderId] = $this->payFrom('SA', $products, 'TXN-1', self::GATEWAY, 'SAR');
        $this->editItTo($orderId, $oneOfEach ? [$kept => 2, $second => 1] : [$kept => 1], 'vendor');

        return [$customer, $orderId];
    }

    private function fromTheApp(string $address, array $asked, int $shop = self::SHOP): TestResponse
    {
        if (DB::table('sellers')->where('id', $shop)->doesntExist()) {
            DB::table('sellers')->insert(['id' => $shop, 'f_name' => 'Another', 'status' => 'approved']);
        }
        $token = str_repeat('token-of-shop-' . $shop . '-', 3);
        DB::table('sellers')->where('id', $shop)->update(['auth_token' => $token]);
        $this->flushHeaders();
        auth('seller')->forgetUser();

        return $this->withToken($token)->postJson($address, $asked);
    }
}
