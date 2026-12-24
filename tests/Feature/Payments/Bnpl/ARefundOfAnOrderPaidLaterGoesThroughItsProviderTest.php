<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\Admin;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\RefundRequest;
use App\Models\Seller;
use App\Models\User;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplReconciliation;
use App\Services\Refund\WhatAnOrderGaveBack;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAnOrderPaidLater;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Refund\MovesOrdersThroughEveryDoor;
use Tests\Support\Wallet\WalletTables;

/**
 * An order paid later is refunded and cancelled over the routes the panels and the apps call (D2-09, third criterion; d:467, d:468).
 *
 * The money of such an order comes from a provider and goes back to it: the refund desk asks the provider first and records what it confirmed, the
 * wallet of the customer is never credited, a shop's own door cannot call the refund paid, and whoever cancels the order releases its customer
 * at once. With the mode off, which is how it ships, every one of these doors is the door it was.
 *
 * The order was placed at the checkout the app calls. What is added is the promise that pays for it.
 */
class ARefundOfAnOrderPaidLaterGoesThroughItsProviderTest extends ApiAddressTestCase
{
    use BuildsAnOrderPaidLater;
    use CancelsPlacedOrders;
    use MovesOrdersThroughEveryDoor;

    private const OPENING = 1000.0;

    private const CHOOSE_DIGITAL = 'This order was paid later, so its money goes back through the provider. Choose "Digitally paid" as the payment method.';

    private const NOT_THE_SHOPS = 'This order was paid later, and the platform sends its money back through the provider.';

    private User $customer;

    private int $order;

    private BnplPaymentAttempt $promise;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->buildWhatACancellationReads();
        $this->buildWhatTheAppsRead();
        $this->shopSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);

        $this->customer = $this->makeCustomer(['wallet_balance' => self::OPENING]);
        $this->putInTheCartFromTheShopOf($this->customer, seller: self::SHOP, price: 100);
        $this->asCustomer($this->customer)->getJson(self::PLACE_ORDER)->assertOk();
        $this->order = (int) DB::table('orders')->where('customer_id', $this->customer->id)->value('id');

        $this->buildBnplSchema();
        $this->buyNowPayLaterIsPrepared();
        $this->provider = $this->aProvider()->willAnswer($this->done());
        $this->provider->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));
        $this->promise = $this->aPromiseWithAPaidPayment();
        DB::table('orders')->where('id', $this->order)->update([
            'payment_method' => $this->promise->provider, 'transaction_ref' => $this->promise->provider_reference, 'payment_status' => 'paid',
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropWhatTheAppsRead();
        $this->dropWhatACancellationReads();

        parent::tearDown();
    }

    // ---- the refund desk ----------------------------------------------------------------------------------------------------------

    private function aRequestFor(string $amount): int
    {
        return DB::table('refund_requests')->insertGetId([
            'order_id' => $this->order, 'order_details_id' => DB::table('order_details')->where('order_id', $this->order)->value('id'),
            'customer_id' => $this->customer->id, 'product_id' => self::SHOP, 'status' => 'approved', 'amount' => $amount,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function refund(int $request, string $wayOfPaying = 'digitally_paid'): TestResponse
    {
        $this->leaveTheCheckoutBehind();

        return $this->refundItThroughTheAdminScreen(refundId: $request, paymentMethod: $wayOfPaying);
    }

    private function statusOfTheRequest(int $request): string
    {
        return (string) DB::table('refund_requests')->where('id', $request)->value('status');
    }

    /** @return list<string> what the provider was asked to send back, oldest first */
    private function sentBack(): array
    {
        return array_column(array_filter($this->provider->calls, static fn (array $call): bool => $call['operation'] === 'refund'), 'amount');
    }

    private function assertTheWalletIsUntouched(): void
    {
        $this->assertSame(self::OPENING, WalletTables::walletBalance($this->customer->id));
        $this->assertSame(0, DB::table('wallet_transactions')->count());
    }

    private function assertNothingIsRecordedOf(int $request): void
    {
        $this->assertSame('approved', $this->statusOfTheRequest($request));
        $this->assertSame(0, DB::table('refund_transactions')->count());
        $this->assertSame(0, DB::table('refund_statuses')->where('status', 'refunded')->count());
        $this->assertTheWalletIsUntouched();
    }

    public function test_the_desk_sends_the_whole_of_it_through_the_provider_and_records_it(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000');
        $request = $this->aRequestFor('100');

        $this->refund($request)->assertOk()->assertJsonPath('message', 'Refund status updated.');

        $this->assertSame(['100.000'], $this->sentBack());
        $this->assertSame('refunded', $this->statusOfTheRequest($request));
        $this->assertSame(1, DB::table('refund_transactions')->count());
        $this->assertSame('100.000', $this->promise->refresh()->refunded_amount);
        $this->assertTheWalletIsUntouched();
    }

    /** Two parts of one order: the second is not refused for what the first took, and what is given back in all is what was taken. */
    public function test_two_parts_go_back_as_two_and_no_third_goes_with_them(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000');
        [$first, $second, $third] = [$this->aRequestFor('40'), $this->aRequestFor('60'), $this->aRequestFor('10')];

        $this->refund($first)->assertJsonPath('message', 'Refund status updated.');
        $this->refund($second)->assertJsonPath('message', 'Refund status updated.');
        $this->refund($third)->assertJsonMissingPath('message');

        $this->assertSame(['40.000', '60.000'], $this->sentBack());
        $this->assertSame('approved', $this->statusOfTheRequest($third));
        $this->assertSame('100.000', $this->promise->refresh()->refunded_amount);
        $this->assertTheWalletIsUntouched();
    }

    /** The account of what a payment still holds reads the provider's refunds, and has to know which of them the desk has already counted. */
    public function test_what_was_sent_names_the_request_it_was_sent_for(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000', refunded: '5.000');
        $request = $this->aRequestFor('40');
        $this->refund($request)->assertJsonPath('message', 'Refund status updated.');

        $sent = WhatAnOrderGaveBack::sentThroughAGateway([$this->promise->payment_request_id])
            ->map(static fn (object $refund): array => [(float) $refund->amount, $refund->order_id === null ? null : (int) $refund->order_id, $refund->refund_request_id])
            ->all();

        $this->assertSame([[5.0, null, null], [40.0, $this->order, $request]], $sent);
    }

    public function test_pressed_twice_it_is_sent_once(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000');
        $request = $this->aRequestFor('100');

        $this->refund($request)->assertJsonPath('message', 'Refund status updated.');
        $this->refund($request)->assertJsonMissingPath('message');

        $this->assertSame(['100.000'], $this->sentBack());
        $this->assertSame(1, DB::table('refund_transactions')->count());
    }

    /** The provider may have sent it. The desk says so, records nothing, and the next press finds the same question and not another. */
    public function test_an_answer_that_was_lost_records_nothing_and_the_next_press_sends_nothing_twice(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000');
        $request = $this->aRequestFor('100');
        $this->provider->willNotAnswer('refund');

        $this->refund($request)->assertJsonPath(
            'error',
            'The provider has not answered yet. The amount stays reserved, and the provider will be asked what became of it.',
        );
        $this->assertNothingIsRecordedOf($request);

        $this->provider->willAnswerTo('refund', $this->done());
        $this->provider->willAnswerTo('readOperation', $this->done());
        $this->travel(16)->minutes();
        $this->refund($request);
        app(BnplReconciliation::class)->sweep();
        $this->refund($request);

        $this->assertSame('refunded', $this->statusOfTheRequest($request));
        $this->assertSame(1, BnplAttemptOperation::query()->where('operation', 'refund')->count(), 'one question, however often it was pressed');
        $this->assertSame('100.000', $this->promise->refresh()->refunded_amount);
        $this->assertSame(1, DB::table('refund_transactions')->count());
        $this->assertTheWalletIsUntouched();
    }

    public function test_a_refund_the_provider_refuses_is_not_recorded_and_may_be_asked_again(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000');
        $request = $this->aRequestFor('100');
        $this->provider->willAnswerTo('refund', new BnplProviderOutcome(status: AttemptStatus::Failed, errorCode: 'not_today', errorMessage: 'later'));

        $this->refund($request)->assertJsonPath('error', 'The provider refused it.');
        $this->assertNothingIsRecordedOf($request);

        $this->provider->willAnswerTo('refund', $this->done());
        $this->refund($request)->assertJsonPath('message', 'Refund status updated.');
        $this->assertSame('100.000', $this->promise->refresh()->refunded_amount);
    }

    #[DataProvider('waysThatAreNotTheProviders')]
    public function test_no_other_way_of_paying_is_taken_for_it(string $wayOfPaying): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000');
        $request = $this->aRequestFor('100');

        $this->refund($request, $wayOfPaying)->assertOk()->assertExactJson(['error' => self::CHOOSE_DIGITAL]);

        $this->assertSame([], $this->provider->calls);
        $this->assertNothingIsRecordedOf($request);
    }

    /** @return array<string, array{string}> */
    public static function waysThatAreNotTheProviders(): array
    {
        return ['the wallet' => ['customer_wallet'], 'cash' => ['cash']];
    }

    /** The dialog offers the one way that will be taken, and with the mode off the three it always had. */
    public function test_the_dialog_of_the_desk_offers_no_way_that_it_would_refuse(): void
    {
        $refund = RefundRequest::query()->findOrFail($this->aRequestFor('100'));
        $offered = static function () use ($refund): array {
            $dialog = view('admin-views.refund.partials._refund-modal', ['refund' => $refund, 'walletStatus' => 1, 'walletAddRefund' => 1])->render();
            preg_match_all('/<option value="(\w+)">/', $dialog, $ways);

            return $ways[1];
        };

        $this->assertSame(['digitally_paid'], $offered());

        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $this->assertSame(['cash', 'digitally_paid', 'customer_wallet'], $offered());
    }

    public function test_before_anything_was_taken_the_desk_says_that_there_is_nothing_to_send_back(): void
    {
        $request = $this->aRequestFor('100');

        $this->refund($request)->assertExactJson(['error' => 'Nothing has been taken of this promise yet, so there is nothing to send back.']);

        $this->assertSame([], $this->provider->calls);
        $this->assertNothingIsRecordedOf($request);
    }

    /** Off is how it ships. The gateway's name on an order is then a word like any other, and the wallet is credited as it always was. */
    public function test_with_the_mode_off_the_desk_is_the_desk_it_was(): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $request = $this->aRequestFor('100');
        $asked = $this->whatIsReadOfPayingLater(fn () => $this->refund($request, 'customer_wallet')->assertJsonPath('message', 'Refund status updated.'));

        $this->assertSame([], $asked);
        $this->assertSame([], $this->provider->calls);
        $this->assertSame(self::OPENING + 100.0, WalletTables::walletBalance($this->customer->id));
    }

    /** @return list<string> the statements of this act that touch a table of pay-later promises */
    private function whatIsReadOfPayingLater(callable $act): array
    {
        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            str_contains($query->sql, 'bnpl_') && $statements[] = $query->sql;
        });
        $act();

        return $statements;
    }

    // ---- the doors of the shop ----------------------------------------------------------------------------------------------------

    private function decideAsTheVendor(int $request, string $decision): TestResponse
    {
        $this->leaveTheCheckoutBehind();

        return $this->actingAs(Seller::findOrFail(self::SHOP), 'seller')->postJson('/vendor/refund/update-status', [
            'id' => $request, 'refund_status' => $decision, 'approved_note' => 'agreed', 'rejected_note' => 'not agreed',
        ]);
    }

    private function decideThroughSellerApiV2(int $request, string $decision): TestResponse
    {
        return $this->asTheSellersApp()->postJson('/api/v2/seller/refund/refund-status-update', [
            'refund_request_id' => $request, 'refund_status' => $decision, 'note' => 'decided',
        ]);
    }

    private function decideThroughSellerApiV3(int $request, string $decision): TestResponse
    {
        return $this->asTheSellersApp()->postJson('/api/v3/seller/refund/refund-status-update', [
            'refund_request_id' => $request, 'refund_status' => $decision, 'note' => 'decided',
        ]);
    }

    /** @return array<string, array{string, int, string}> */
    public static function theDoorsOfTheShop(): array
    {
        return [
            'the vendor panel' => ['decideAsTheVendor', 200, 'error'],
            'seller API v2' => ['decideThroughSellerApiV2', 302, 'message'],
            'seller API v3' => ['decideThroughSellerApiV3', 403, 'message'],
        ];
    }

    #[DataProvider('theDoorsOfTheShop')]
    public function test_a_shop_decides_on_the_return_and_does_not_call_its_money_sent(string $decide, int $status, string $field): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000');
        $request = $this->aRequestFor('100');

        $this->$decide($request, 'refunded')->assertStatus($status)->assertExactJson([$field => self::NOT_THE_SHOPS]);
        $this->assertSame([], $this->provider->calls);
        $this->assertNothingIsRecordedOf($request);

        $this->$decide($request, 'rejected')->assertOk();
        $this->assertSame('rejected', $this->statusOfTheRequest($request), 'the decision about the goods stays the shop\'s');
    }

    #[DataProvider('theDoorsOfTheShop')]
    public function test_with_the_mode_off_the_shop_marks_it_as_ever(string $decide): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $request = $this->aRequestFor('100');

        $asked = $this->whatIsReadOfPayingLater(fn () => $this->$decide($request, 'refunded')->assertOk());

        $this->assertSame([], $asked);
        $this->assertSame('refunded', $this->statusOfTheRequest($request));
    }

    // ---- an order that was edited down ---------------------------------------------------------------------------------------------

    private function owesTheCustomer(string $amount): void
    {
        DB::table('orders')->where('id', $this->order)->update(['edited_status' => 1, 'edit_return_amount' => $amount]);
        DB::table('order_edit_histories')->insert([
            'order_id' => $this->order, 'u_id' => 'an-edit', 'edit_by' => 'admin', 'order_return_amount' => $amount, 'order_return_payment_status' => 'pending',
        ]);
    }

    private function giveTheDifferenceBack(string $panel, string $way): TestResponse
    {
        $this->leaveTheCheckoutBehind();
        $person = $panel === 'admin' ? $this->actingAs(Admin::findOrFail(1), 'admin') : $this->actingAs(Seller::findOrFail(self::SHOP), 'seller');

        return $person->post(($panel === 'admin' ? '/admin' : '/vendor') . '/orders/customer-return-amount', [
            'order_id' => $this->order, 'amount' => 40, 'order_return_payment_method' => $way, 'order_return_payment_note' => 'a line was taken off',
        ]);
    }

    /** @return array<string, array{string}> */
    public static function bothPanels(): array
    {
        return ['the admin panel' => ['admin'], 'the vendor panel' => ['vendor']];
    }

    #[DataProvider('bothPanels')]
    public function test_the_difference_of_an_edited_order_is_not_put_in_the_wallet(string $panel): void
    {
        $this->owesTheCustomer('40');

        $this->giveTheDifferenceBack($panel, 'wallet')->assertRedirect();

        $this->assertStringStartsWith('error: This order was paid later. The difference goes back through the provider', $this->whatTheOperatorIsTold());
        $this->assertTheWalletIsUntouched();
        $this->assertSame(40.0, (float) DB::table('orders')->where('id', $this->order)->value('edit_return_amount'), 'and it is still owed');

        $this->giveTheDifferenceBack($panel, 'manually')->assertRedirect();
        $this->assertSame(0.0, (float) DB::table('orders')->where('id', $this->order)->value('edit_return_amount'), 'what was sent another way is recorded');
        $this->assertTheWalletIsUntouched();
    }

    #[DataProvider('bothPanels')]
    public function test_with_the_mode_off_the_difference_goes_to_the_wallet_as_ever(string $panel): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $this->owesTheCustomer('40');

        $asked = $this->whatIsReadOfPayingLater(fn () => $this->giveTheDifferenceBack($panel, 'wallet')->assertRedirect());

        $this->assertSame([], $asked);
        $this->assertSame(self::OPENING + 40.0, WalletTables::walletBalance($this->customer->id));
    }

    // ---- the doors that cancel ----------------------------------------------------------------------------------------------------

    /** @return array<string, array{string, string}> every door under every rule about what a cancellation gives back */
    public static function everyDoorUnderEveryRule(): array
    {
        $rules = [WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY, WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION, WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY];
        $cases = [];
        foreach (self::everyDoor() as $door => [$move]) {
            foreach ($rules as $rule) {
                $cases["{$door}, {$rule}"] = [$move, $rule];
            }
        }

        return $cases;
    }

    #[DataProvider('everyDoorUnderEveryRule')]
    public function test_whoever_cancels_it_the_customer_is_released_at_once_and_no_wallet_is_credited(string $move, string $rule): void
    {
        $this->underRule($rule);

        $this->$move($this->order, 'canceled')->assertOk();

        $this->assertSame('canceled', $this->statusOf($this->order));
        $this->assertSame(['cancel'], array_column($this->provider->calls, 'operation'));
        $this->assertSame('cancelled', $this->promise->refresh()->status);
        $this->assertTheWalletIsUntouched();

        $this->$move($this->order, 'canceled');
        $this->assertSame(1, $this->provider->timesAsked('cancel'), 'said again, there is nothing left to give up');
        $this->assertTheWalletIsUntouched();
    }

    /** The order is cancelled whatever the provider does: the sweep asks after a promise that still stands. */
    #[DataProvider('everyDoor')]
    public function test_a_provider_that_cannot_be_reached_keeps_nobody_from_cancelling(string $move): void
    {
        $this->provider->willNotAnswer('cancel');

        $this->$move($this->order, 'canceled')->assertOk();

        $this->assertSame('canceled', $this->statusOf($this->order));
        $this->assertSame('authorised', $this->promise->refresh()->status);
    }

    #[DataProvider('everyDoor')]
    public function test_a_move_that_is_no_cancellation_tells_the_provider_nothing(string $move): void
    {
        $this->$move($this->order, $this->aLiveStatusOf($move))->assertOk();

        $this->assertSame([], $this->provider->calls);
    }

    #[DataProvider('everyDoor')]
    public function test_with_the_mode_off_a_cancellation_reads_no_promise(string $move): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);

        $asked = $this->whatIsReadOfPayingLater(fn () => $this->$move($this->order, 'canceled')->assertOk());

        $this->assertSame([], $asked);
        $this->assertSame([], $this->provider->calls);
        $this->assertSame('authorised', $this->promise->refresh()->status);
    }
}
