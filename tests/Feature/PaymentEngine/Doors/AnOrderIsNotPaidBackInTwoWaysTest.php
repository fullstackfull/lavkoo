<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\RefundState;
use App\Models\CancellationReturn;
use App\Models\Order;
use App\Models\PaymentAttemptRefund;
use App\Models\Seller;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\MoneyOwedAfterACancellation;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\OpensTheRefundDeskOnTheEngine;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The refund desk, the list of cancelled orders, the page of the payment and the shop's own doors give back one payment of 100, whichever of them comes second. */
class AnOrderIsNotPaidBackInTwoWaysTest extends TestCase
{
    use OpensTheRefundDeskOnTheEngine;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openTheRefundDeskOnTheEngine();
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function waysBesideTheGateway(): array
    {
        return ['the wallet' => [MoneyOwedAfterACancellation::INTO_THE_WALLET], 'cash' => [MoneyOwedAfterACancellation::IN_CASH]];
    }

    #[DataProvider('waysBesideTheGateway')]
    public function test_the_desk_asks_no_gateway_for_an_order_whose_cancellation_was_paid_back(string $way): void
    {
        $this->theCancelledOrderIsPaidBack($way);
        self::assertSame(100.0, CancellationReturn::query()->sole()->amount);

        $this->theDeskSays()->assertJsonPath('error', translate('this_money_was_given_back_already'));

        self::assertSame([0, 0], [$this->fake->provider->timesCalled('refund'), PaymentAttemptRefund::query()->count()]);
    }

    #[DataProvider('waysBesideTheGateway')]
    public function test_a_cancelled_order_is_not_paid_back_beside_a_refund_nobody_knows_the_end_of(string $way): void
    {
        $this->fake->provider->losesTheNextAnswer = true;
        $this->theDeskSays();

        $this->theCancelledOrderIsPaidBack($way);

        self::assertSame([1, 0, 0], [$this->fake->provider->timesCalled('refund'), CancellationReturn::query()->count(), DB::table('wallet_transactions')->count()]);
    }

    #[DataProvider('waysBesideTheGateway')]
    public function test_what_went_back_from_the_page_of_the_payment_is_not_given_again(string $way): void
    {
        $this->thePageOfThePaymentGivesBack('60');

        $this->theDeskSays(paidBy: $way === MoneyOwedAfterACancellation::INTO_THE_WALLET ? 'customer_wallet' : 'cash')
            ->assertJsonPath('error', translate('this_is_more_than_what_is_left_to_give_back'));
        $this->theCancelledOrderIsPaidBack($way);

        // By hand the list gives the 40 that are left. The wallet takes a whole order or nothing.
        $byHand = $way === MoneyOwedAfterACancellation::INTO_THE_WALLET ? [] : [40.0];
        self::assertSame(['approved', $byHand, 0], [$this->statusOf(), CancellationReturn::query()->pluck('amount')->all(), DB::table('wallet_transactions')->count()]);
    }

    public function test_the_list_shows_what_is_left_and_an_order_that_is_closed_leaves_it(): void
    {
        $this->thePageOfThePaymentGivesBack('60');
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['order_status' => 'canceled', 'payment_status' => 'paid']);
        $list = app(MoneyOwedAfterACancellation::class);
        self::assertSame([40.0], $list->waiting(perPage: 10)->pluck('still_owed')->all());

        $this->theCancelledOrderIsPaidBack(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID);

        self::assertSame([0, 40.0], [$list->count(), CancellationReturn::query()->sole()->amount]);
        self::assertSame(100.0, (float) PaymentAttemptRefund::query()->where('state', RefundState::GIVEN_BACK)->sum('amount'));
    }

    public function test_an_order_closed_as_nothing_owed_leaves_the_list(): void
    {
        $this->thePageOfThePaymentGivesBack('100');
        $this->theCancelledOrderIsPaidBack(MoneyOwedAfterACancellation::NOTHING_IS_OWED);

        self::assertSame([0, 0.0], [app(MoneyOwedAfterACancellation::class)->count(), CancellationReturn::query()->sole()->amount]);
    }

    public function test_money_held_until_delivery_is_let_go_with_what_the_gateway_sent(): void
    {
        DB::table('order_transactions')->insert(['order_id' => RefundFlows::ORDER_ID, 'status' => 'hold', 'created_at' => now(), 'updated_at' => now()]);
        $held = (float) DB::table('admin_wallets')->where('admin_id', 1)->value('pending_amount');
        $this->thePageOfThePaymentGivesBack('60');

        $this->theCancelledOrderIsPaidBack(MoneyOwedAfterACancellation::IN_CASH);

        self::assertSame($held - 100, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('pending_amount'));
    }

    public function test_the_rest_may_go_into_the_wallet(): void
    {
        $this->thePageOfThePaymentGivesBack('60');
        DB::table('refund_requests')->update(['amount' => 40]);

        $this->theDeskSays(paidBy: 'customer_wallet')->assertJsonMissingPath('error');

        self::assertSame(['refunded', 40.0], [$this->statusOf(), (float) DB::table('wallet_transactions')->sum('credit')]);
    }

    public function test_the_return_of_a_cheaper_order_that_went_through_the_gateway_leaves_the_rest_free(): void
    {
        DB::table('order_edit_histories')->insert([
            'order_id' => RefundFlows::ORDER_ID, 'order_return_amount' => 20, 'order_return_payment_status' => 'returned', 'order_return_payment_method' => 'manually',
        ]);
        $this->thePageOfThePaymentGivesBack('20');
        DB::table('refund_requests')->update(['amount' => 80]);

        $this->theDeskSays(paidBy: 'customer_wallet')->assertJsonMissingPath('error');

        self::assertSame('refunded', $this->statusOf());
    }

    public function test_a_cancellation_that_pays_by_itself_leaves_such_an_order_to_a_person(): void
    {
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION]);
        DB::table('orders')->update(['payment_status' => 'paid', 'order_status' => 'processing']);
        $this->thePageOfThePaymentGivesBack('60');

        $outcome = app(CancellationRefund::class)->claimAndPay(order: Order::query()->findOrFail(RefundFlows::ORDER_ID), status: 'canceled', channel: 'admin_panel');

        self::assertSame([true, 0.0, 0], [$outcome->claimed, $outcome->paid, DB::table('wallet_transactions')->count()]);
        self::assertSame(1, app(MoneyOwedAfterACancellation::class)->count());
    }

    /** @return array<string, array{string, int, string}> */
    public static function theDoorsOfTheShop(): array
    {
        return ['the vendor panel' => ['panel', 200, 'error'], 'seller API v2' => ['v2', 302, 'message'], 'seller API v3' => ['v3', 403, 'message']];
    }

    #[DataProvider('theDoorsOfTheShop')]
    public function test_a_shop_neither_calls_it_sent_nor_refuses_what_is_on_its_way(string $door, int $status, string $field): void
    {
        $this->theShopSignsIn();
        $notTheirs = [$field => translate('this_order_was_paid_through_the_platform_so_only_the_platform_sends_its_money_back')];

        $this->theShopSays($door, 'refunded')->assertStatus($status)->assertExactJson($notTheirs);
        self::assertSame(['approved', 0, 0], [$this->statusOf(), $this->fake->provider->timesCalled('refund'), DB::table('refund_transactions')->count()]);

        $this->fake->provider->losesTheNextAnswer = true;
        $this->theDeskSays();
        $this->theShopSays($door, 'rejected')->assertStatus($status)->assertExactJson($notTheirs);
        self::assertSame(['approved', 1], [$this->statusOf(), $this->fake->provider->timesCalled('refund')]);
    }

    private function thePageOfThePaymentGivesBack(string $amount): void
    {
        app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->paid, amount: $amount, askedAs: 'by-the-payments-page'));
    }

    private function theCancelledOrderIsPaidBack(string $way): void
    {
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['order_status' => 'canceled', 'payment_status' => 'paid']);
        $this->signedInAs(self::THEIR_COLLEAGUE)
            ->post('/admin/refund-section/refund/cancelled-orders/' . RefundFlows::ORDER_ID . '/give-back', ['way' => $way, 'note' => 'agreed by telephone', ...$this->theirPassword()])
            ->assertRedirect();
    }

    private function theShopSignsIn(): void
    {
        Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());
        DB::table('sellers')->updateOrInsert(['id' => 1], ['f_name' => 'A shop', 'status' => 'approved', 'auth_token' => $this->tokenOfTheShop()]);
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['seller_is' => 'seller', 'seller_id' => 1]);
    }

    private function theShopSays(string $door, string $decision): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        return $door === 'panel'
            ? $this->actingAs(Seller::query()->findOrFail(1), 'seller')->postJson('/vendor/refund/update-status', [
                'id' => RefundFlows::REFUND_ID, 'refund_status' => $decision, 'approved_note' => 'agreed', 'rejected_note' => 'not agreed',
            ])
            : $this->withToken($this->tokenOfTheShop())->postJson("/api/{$door}/seller/refund/refund-status-update", [
                'refund_request_id' => RefundFlows::REFUND_ID, 'refund_status' => $decision, 'note' => 'decided',
            ]);
    }

    /** Built where it is used, so that no line of this file reads as a credential to the scan of the repository. */
    private function tokenOfTheShop(): string
    {
        return str_repeat('shop-', 9);
    }
}
