<?php

namespace Tests\Feature\Refund;

use App\Models\Admin;
use App\Models\Order;
use App\Models\User;
use App\Services\Coupon\CouponsOfCancelledOrders;
use App\Services\Refund\MoneyOwedAfterACancellation;
use App\Services\Refund\WhatACancellationGaveBack;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Wallet\WalletTables;

/**
 * A paid order that is cancelled either pays its customer's wallet by itself or comes on a list, and its money goes back once whichever way it goes.
 *
 * The sums are worked out by hand beside each test.
 */
class TheMoneyOfACancelledOrderWaitsOnAListTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;

    private const LIST = '/admin/refund-section/refund/cancelled-orders';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->buildWhatACancellationReads();
        $this->shopSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
        $this->underRule(WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('cancellation_returns');
        Schema::dropIfExists('refund_objections');
        $this->dropWhatACancellationReads();

        parent::tearDown();
    }

    /** @return array{0: User, 1: int} an order of that amount, paid with a card in the shop of that country */
    private function paidWithACard(float $amount, string $country = 'SA', bool $byAGuest = false): array
    {
        $customer = $this->makeCustomer(['wallet_balance' => 1000]);
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: $amount);
        [$order] = $this->payFromTheWallet($customer);
        DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 0]);
        DB::table('wallet_transactions')->delete();
        DB::table('orders')->where('id', $order)->update([
            'payment_method' => 'myfatoorah', 'payment_status' => 'paid', 'storefront_country' => $country, 'is_guest' => $byAGuest,
        ]);

        return [$customer, $order];
    }

    private function owed(): MoneyOwedAfterACancellation
    {
        return app(MoneyOwedAfterACancellation::class);
    }

    private function giveBack(int $order, string $way, ?string $note = 'as agreed'): TestResponse
    {
        $this->leaveTheCheckoutBehind();

        return $this->actingAs(Admin::findOrFail(1), 'admin')->post(self::LIST . '/' . $order . '/give-back', ['way' => $way, 'note' => $note]);
    }

    public function test_the_wallet_gets_the_whole_amount_and_the_list_stays_empty(): void
    {
        [$customer, $order] = $this->paidWithACard(45.125);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame([['order_cancel_' . $order, 45.125]], $this->givenBackTo($customer));
        $this->assertSame(0, $this->owed()->count());
    }

    public function test_in_the_european_union_a_card_payment_waits_for_the_customers_word(): void
    {
        [$customer, $order] = $this->paidWithACard(100, country: 'BE');
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame([], $this->givenBackTo($customer), 'no money of a card went to the wallet by itself');
        $this->assertSame(1, $this->owed()->count());

        $this->giveBack($order, MoneyOwedAfterACancellation::INTO_THE_WALLET)->assertRedirect();
        $this->giveBack($order, MoneyOwedAfterACancellation::INTO_THE_WALLET)->assertRedirect();
        $this->giveBack($order, MoneyOwedAfterACancellation::IN_CASH)->assertRedirect();

        $this->assertSame([['order_cancel_' . $order, 100.0]], $this->givenBackTo($customer), 'pressed three times and paid once');
        $this->assertSame(100.0, WalletTables::walletBalance($customer->id));
        $this->assertSame(0, $this->owed()->count());
    }

    public function test_a_guests_money_is_written_down_by_hand_and_only_once(): void
    {
        // 60.375 paid, the desk gave 10.250 back before the order was cancelled: 50.125 is left.
        [, $order] = $this->paidWithACard(60.375, byAGuest: true);
        DB::table('refund_requests')->insert(['order_id' => $order, 'order_details_id' => 1, 'customer_id' => 0, 'amount' => 10.25, 'status' => 'refunded', 'product_id' => 11, 'refund_reason' => 'broken']);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame(50.125, $this->owed()->owedOn(Order::findOrFail($order)));

        $this->giveBack($order, MoneyOwedAfterACancellation::BY_BANK_TRANSFER, note: null)->assertSessionHasErrors('note');
        $this->giveBack($order, MoneyOwedAfterACancellation::BY_BANK_TRANSFER, note: 'transfer 4711');
        $this->giveBack($order, MoneyOwedAfterACancellation::IN_CASH, note: 'again');

        $this->assertDatabaseCount('cancellation_returns', 1);
        $this->assertDatabaseHas('cancellation_returns', ['order_id' => $order, 'way' => 'by_bank_transfer', 'amount' => 50.125, 'admin_id' => 1]);
        $this->assertSame(50.125, (new WhatACancellationGaveBack())->forOrder(Order::findOrFail($order)), 'the desk and a second cancellation are told that it went back');
        $this->assertSame(0, $this->owed()->count());
    }

    public function test_an_order_given_back_by_hand_does_not_pay_the_wallet_when_it_is_cancelled_again(): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);
        [$customer, $order] = $this->paidWithACard(80);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        $this->giveBack($order, MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID);
        $this->underRule(WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION);
        DB::table('orders')->where('id', $order)->update(['order_status' => 'pending']);
        $this->moveAsTheAdministrator($order, 'canceled');

        $this->assertSame([], $this->givenBackTo($customer));
    }

    public function test_nothing_owed_takes_an_order_off_the_list_and_moves_no_money(): void
    {
        [$customer, $order] = $this->paidWithACard(80, country: 'BE');
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        $this->giveBack($order, MoneyOwedAfterACancellation::NOTHING_IS_OWED, note: 'the bank took the payment back');

        $this->assertDatabaseHas('cancellation_returns', ['order_id' => $order, 'way' => 'nothing_is_owed', 'amount' => 0]);
        $this->assertSame([[], 0], [$this->givenBackTo($customer), $this->owed()->count()]);
    }

    public function test_an_unpaid_or_living_order_is_never_on_the_list(): void
    {
        [, $living] = $this->paidWithACard(80, country: 'BE');
        $this->assertSame(0, $this->owed()->count());
        $this->giveBack($living, MoneyOwedAfterACancellation::IN_CASH);
        $this->assertDatabaseCount('cancellation_returns', 0);

        DB::table('orders')->where('id', $living)->update(['order_status' => 'canceled', 'payment_status' => 'unpaid']);
        $this->assertSame(0, $this->owed()->count());
    }

    public function test_the_page_shows_who_waits_for_how_much(): void
    {
        [, $order] = $this->paidWithACard(100, country: 'BE');
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        $this->leaveTheCheckoutBehind();
        View::getFinder()->prependLocation(base_path('tests/Support/views'));

        $this->actingAs(Admin::findOrFail(1), 'admin')->get(self::LIST)->assertOk()->assertSee((string) $order)->assertSee('value="into_the_wallet"', false);
    }

    public function test_a_coupon_comes_back_with_the_order_only_while_the_shop_says_so(): void
    {
        [$customer, $order] = $this->paidWithACard(100);
        DB::table('orders')->where('id', $order)->update(['coupon_code' => 'ONCE', 'order_group_id' => 'group-1']);
        $this->assertSame(1, OrderManager::countCouponUses($customer->id, 'ONCE'));

        DB::table('orders')->where('id', $order)->update(['order_status' => 'canceled']);
        $this->assertSame(1, OrderManager::countCouponUses($customer->id, 'ONCE'), 'today a cancelled order keeps the use');

        WalletTables::setSetting(CouponsOfCancelledOrders::RULE, '1');
        $this->assertSame(0, OrderManager::countCouponUses($customer->id, 'ONCE'));
        $this->assertSame([], OrderManager::couponUsesOfEach($customer->id, ['ONCE']));
        $this->assertFalse(OrderManager::customerHasOrderedBefore($customer->id));

        // The other shop of the same checkout still delivers, so the coupon was used.
        $twin = (array) DB::table('orders')->find($order);
        DB::table('orders')->insert(['id' => $order + 1, 'order_status' => 'pending'] + $twin);
        $this->assertSame(1, OrderManager::countCouponUses($customer->id, 'ONCE'));
    }
}
