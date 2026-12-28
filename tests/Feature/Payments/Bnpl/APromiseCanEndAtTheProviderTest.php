<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Services\Fulfillment\FulfillmentOrderGuard;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplReconciliation;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAnOrderPaidLater;
use Tests\Support\BuildsOrderCurrencySurfaces;

/**
 * A confirmed promise that is over is known to be over, and no order goes out on the strength of it (D2-09, second and third criterion).
 *
 * It ends at the provider -- it lapses, the provider withdraws it, the customer cancels it there -- or here, when it was given up. Whoever brings
 * the news, it is recorded as the operation it is, and the order that is left without its money stays in the shop until somebody pays for it.
 */
class APromiseCanEndAtTheProviderTest extends ApiAddressTestCase
{
    use BuildsAnOrderPaidLater;
    use BuildsOrderCurrencySurfaces;

    private const NO_MONEY = 'The buy now, pay later payment of this order is over and what was captured does not cover it. It cannot go out until it is paid for.';

    /** @var list<array{string, mixed}> */
    private array $alarms = [];

    private BnplPaymentAttempt $promise;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheDeskOfOrdersPaidLater();
        $this->provider->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));
        $this->promise = $this->aPromiseWithAPaidPayment();
        $this->order = $this->anOrderPaidBy($this->promise);
        $this->theProviderSays(AttemptStatus::Authorised);
        Event::listen(function (MessageLogged $message): void {
            if ($message->level === 'critical') {
                $this->alarms[] = [$message->message, $message->context['attempt'] ?? $message->context['about'] ?? null];
            }
        });
    }

    private function theProviderSays(AttemptStatus $status, ?BnplPaymentAttempt $about = null): void
    {
        $this->provider->willAnswerTo('read', $this->theProviderAuthorised($about ?? $this->promise, $status));
    }

    /** @return array<string, int> */
    private function sweep(): array
    {
        return app(BnplReconciliation::class)->sweep();
    }

    private function whyNot(string $status, int $order = 101): ?string
    {
        return app(FulfillmentOrderGuard::class)->statusChangeBlockedReason($order, $status);
    }

    private function notify(): int
    {
        return $this->postJson('/api/payments/bnpl/tabby/notification', ['external_identifier' => $this->promise->external_identifier])->status();
    }

    // ---------------------------------------------------------------- the news

    /** @return array<string, array{AttemptStatus}> */
    public static function waysAPromiseEnds(): array
    {
        return ['it lapsed' => [AttemptStatus::Expired], 'it was cancelled there' => [AttemptStatus::Cancelled], 'it was withdrawn' => [AttemptStatus::Failed]];
    }

    #[DataProvider('waysAPromiseEnds')]
    public function test_a_delivery_that_a_confirmed_promise_is_over_is_recorded_once_and_the_order_is_left_as_it_is(AttemptStatus $end): void
    {
        $this->theProviderSays($end);

        $this->assertSame([200, 200], [$this->notify(), $this->notify()]);

        $this->assertSame([$end->value, true, '0.000'], [$this->promise->refresh()->status, $this->promise->isOver(), $this->promise->capturableRemainder()]);
        $ended = $this->promise->operations()->sole();
        $this->assertSame(
            ['cancel', 'ended-by-the-provider', 'provider', 'succeeded', $end->value],
            [$ended->operation, $ended->idempotency_key, $ended->requested_by_type, $ended->state, $ended->last_error_code],
        );
        $this->assertSame('pending', DB::table('orders')->value('order_status'), 'what happens to the goods is a person\'s decision');
        $this->assertSame([['bnpl.a_provider_ended_a_confirmed_promise', $this->promise->external_identifier]], $this->alarms);
        $this->assertSame(0, $this->provider->timesAsked('cancel'), 'and nobody asks the provider to end it once more');
    }

    public function test_nothing_the_delivery_says_ends_a_promise_that_stands_at_the_provider(): void
    {
        $this->assertSame(200, $this->postJson('/api/payments/bnpl/tabby/notification', [
            'external_identifier' => $this->promise->external_identifier, 'status' => 'expired',
        ])->status());

        $this->assertSame(['authorised', 0], [$this->promise->refresh()->status, $this->promise->operations()->count()]);
    }

    public function test_when_the_provider_does_not_answer_the_delivery_is_asked_for_again(): void
    {
        $this->provider->willNotAnswer('read');

        $this->assertSame([503, 'authorised'], [$this->notify(), $this->promise->refresh()->status]);
    }

    public function test_the_sweep_asks_about_a_promise_that_stands_once_a_day(): void
    {
        $this->theProviderSays(AttemptStatus::Cancelled);

        $this->assertSame([0, []], [$this->sweep()['ended'], $this->provider->calls]);
        $this->travel(25)->hours();
        $this->assertSame(1, $this->sweep()['ended']);
        $this->assertSame('cancelled', $this->promise->refresh()->status);

        $this->travel(25)->hours();
        $this->assertSame([0, 1], [$this->sweep()['ended'], $this->provider->timesAsked('read')], 'and one that is over is not asked about again');
    }

    public function test_the_sweep_asks_as_soon_as_the_day_it_was_to_lapse_on_has_passed_and_not_on_every_run_after_it(): void
    {
        $this->promise->update(['expires_at' => now()->addHours(2)]);
        $this->sweep();
        $this->assertSame(0, $this->provider->timesAsked('read'));

        $this->travel(121)->minutes();
        $this->sweep();
        $this->sweep();

        $this->assertSame([1, 'authorised'], [$this->provider->timesAsked('read'), $this->promise->refresh()->status], 'the provider gives it a little longer');
    }

    public function test_what_was_taken_before_the_end_stays_the_shops(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '30.000');
        $this->theProviderSays(AttemptStatus::Expired);

        $this->notify();

        $this->assertSame(['partly_captured', '30.000'], array_values($this->promise->refresh()->only(['status', 'captured_amount'])));
        $this->assertSame(['0.000', '30.000'], [$this->promise->capturableRemainder(), $this->promise->refundableRemainder()]);
    }

    /** What the provider says then may be the answer to that request, and it has a row of its own. */
    public function test_while_a_capture_or_a_cancel_has_no_answer_the_end_is_not_read_off_the_payment(): void
    {
        $this->theProviderSays(AttemptStatus::Cancelled);
        foreach (['capture', 'cancel'] as $operation) {
            $asked = $this->promise->operations()->create([
                'operation' => $operation, 'idempotency_key' => $operation, 'amount' => '0', 'currency' => 'KWD', 'state' => 'requested',
            ]);

            $this->assertSame(200, $this->notify());

            $this->assertSame(['authorised', 1, 0], [
                $this->promise->refresh()->status, $this->promise->operations()->count(), $this->provider->timesAsked('read'),
            ], $operation);
            $asked->delete();
        }
    }

    // ---------------------------------------------------------------- the order

    private const GOES_OUT = ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered'];

    public function test_an_order_whose_promise_is_over_does_not_go_out(): void
    {
        foreach (self::GOES_OUT as $status) {
            $this->assertNull($this->whyNot($status), "{$status}, while the promise stands");
        }
        $this->theProviderSays(AttemptStatus::Expired);
        $this->notify();

        foreach (self::GOES_OUT as $status) {
            $this->assertSame(self::NO_MONEY, $this->whyNot($status), $status);
        }
        foreach (['canceled', 'returned', 'failed'] as $status) {
            $this->assertNull($this->whyNot($status), $status);
        }
    }

    public function test_the_panel_refuses_it_with_that_reason_and_writes_nothing(): void
    {
        $this->createInvoicePageTables();
        $this->theProviderSays(AttemptStatus::Expired);
        $this->notify();

        DB::table('orders')->where('id', 101)->update(['is_guest' => 1]);

        $answer = $this->post(route('admin.orders.status'), ['id' => 101, 'order_status' => 'confirmed']);

        $this->assertStringContainsString(self::NO_MONEY, (string) $answer->getContent());
        $this->assertSame('pending', DB::table('orders')->value('order_status'));
    }

    public function test_a_cancelled_order_does_not_come_back_as_a_paid_one_after_its_promise_was_given_up(): void
    {
        $this->theOrderIsCancelled(101);
        $this->assertNull($this->whyNot('confirmed'), 'while the promise stands it may');

        app(BnplOrderDesk::class)->orderWasCancelled($this->order->refresh());

        $this->assertSame(self::NO_MONEY, $this->whyNot('confirmed'));
    }

    public function test_an_order_that_was_taken_in_full_before_the_end_goes_out(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '100.000');
        $this->theProviderSays(AttemptStatus::Expired);
        $this->notify();
        $this->assertNull($this->whyNot('delivered'));

        $this->promise->operations()->create([
            'operation' => 'cancel', 'idempotency_key' => 'whatever-ended-it', 'amount' => '0', 'currency' => 'KWD', 'state' => 'succeeded',
        ]);
        $this->assertNull($this->whyNot('delivered'), 'it is paid for');
        $this->promise->update(['refunded_amount' => '0.001']);
        $this->assertSame(self::NO_MONEY, $this->whyNot('delivered'), 'until some of that went back');
    }

    /** What was taken covers one of the two, and then it does not pay for both. */
    public function test_what_was_taken_pays_for_the_orders_it_covers_and_for_no_more(): void
    {
        DB::table('orders')->where('id', 101)->update(['order_amount' => '60']);
        $this->anOrderPaidBy($this->promise, id: 102, amount: '40', status: 'canceled');
        $this->wasCapturedBefore($this->promise, amount: '60.000');
        $this->theProviderSays(AttemptStatus::Cancelled);
        $this->notify();

        $this->assertNull($this->whyNot('confirmed'));
        $this->assertSame(self::NO_MONEY, $this->whyNot('confirmed', order: 102));
    }

    public function test_a_person_may_send_the_one_order_out_for_what_was_taken_so_far(): void
    {
        $this->wasCapturedBefore($this->promise, amount: '30.000');
        $page = '/admin/orders/pay-later/101/cancel';

        $this->post($page, ['request_key' => (string) Str::uuid()])->assertRedirect();

        $this->assertTrue($this->promise->refresh()->isOver());
        $this->assertNull($this->whyNot('delivered'), 'they said so when they gave the rest up');
        $this->assertSame(0, $this->sweep()['orders_without_payment']);
    }

    /** @return array<string, array{string, bool}> what was taken, and whether the rest may be given up */
    public static function whatWasTakenForTwoOrders(): array
    {
        return ['nothing' => ['0.000', false], 'less than the one that stands costs' => ['59.999', false], 'what it costs' => ['60.000', true]];
    }

    #[DataProvider('whatWasTakenForTwoOrders')]
    public function test_of_several_orders_the_rest_is_given_up_only_when_what_stands_is_paid_for(string $taken, bool $may): void
    {
        DB::table('orders')->where('id', 101)->update(['order_amount' => '60']);
        $this->anOrderPaidBy($this->promise, id: 102, amount: '40', status: 'canceled');
        if ((float) $taken > 0) {
            $this->wasCapturedBefore($this->promise, amount: $taken);
        }
        $desk = app(BnplOrderDesk::class);
        $paid = $desk->open(Order::withoutGlobalScopes()->findOrFail(101));

        $this->assertSame($may, $desk->mayGiveUp($paid));
        $this->assertSame($may, $desk->giveUp(paid: $paid, requestKey: 'by-a-person', by: 1)->isDone());
        $this->assertSame($may ? 1 : 0, $this->provider->timesAsked('cancel'));
    }

    // ---------------------------------------------------------------- who hears of it

    public function test_an_order_that_stands_without_its_money_is_counted_on_every_run_and_said_once_a_day(): void
    {
        $this->theProviderSays(AttemptStatus::Expired);
        $this->notify();
        $this->alarms = [];

        $this->assertSame([1, 1], [$this->sweep()['orders_without_payment'], $this->sweep()['orders_without_payment']]);
        $this->assertSame([['bnpl.an_order_stands_whose_promise_is_over', '101']], $this->alarms);
        $this->travel(25)->hours();
        $this->sweep();
        $this->assertCount(2, $this->alarms);

        $this->artisan('payments:reconcile-bnpl')->expectsOutputToContain('1 order(s) stand although the promise that paid for them is over.');
        $this->theOrderIsCancelled(101);
        $this->assertSame(0, $this->sweep()['orders_without_payment']);
    }

    public function test_the_order_page_says_that_the_payment_is_over_and_that_the_order_is_not_paid_for(): void
    {
        $card = fn (): string => View::make('admin-views.order._pay-later-card', ['order' => $this->order->refresh()])->render();
        $this->assertStringNotContainsString(self::NO_MONEY, $card());

        $this->theProviderSays(AttemptStatus::Expired);
        $this->notify();

        $this->assertStringContainsString(self::NO_MONEY, $card());
        $this->assertMatchesRegularExpression('~pay later <small dir="auto">tabby</small></h2>.*?Expired~s', $card());
        $this->theOrderIsCancelled(101);
        $this->assertStringNotContainsString(self::NO_MONEY, $card(), 'a cancelled order goes nowhere');
    }

    public function test_with_the_mode_off_no_order_is_read_to_ask(): void
    {
        $this->theProviderSays(AttemptStatus::Expired);
        $this->notify();
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        DB::enableQueryLog();

        $this->assertNull($this->whyNot('confirmed'));

        // The one read of the order is the ledger's question, whether a cancellation has paid it back, and it is asked of a CLOSED order alone.
        $this->assertSame([], preg_grep('/bnpl_|from [`"]orders[`"](?!.*order_status[`"] in)/', array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();
    }

    public function test_an_answer_that_only_names_another_payment_does_not_end_this_one(): void
    {
        $this->provider->willAnswerTo('read', new BnplProviderOutcome(status: AttemptStatus::Expired, providerReference: 'somebody-elses'));

        $this->notify();

        $this->assertSame(['authorised', false], [$this->promise->refresh()->status, $this->promise->isOver()]);
    }
}
