<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplReconciliation;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAnOrderPaidLater;

/**
 * What happens to a pay-later promise because of the orders it pays for (D2-09, third criterion).
 *
 * The orders of a promise are cancelled: what was not taken yet is given up, once, by the path that cancels them or by the next
 * sweep. A refund is decided for an order that was paid later: its share of the payment goes back through the provider, once, and never to the
 * wallet.
 */
class APromiseFollowsTheOrdersItPaysForTest extends ApiAddressTestCase
{
    use BuildsAnOrderPaidLater;

    /** @var list<string> the attempts somebody was told about, because their provider would not take the promise back */
    private array $stillStanding = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheDeskOfOrdersPaidLater();
        $this->provider->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));
        $this->provider->willAnswerTo('refund', $this->done());

        Event::listen(function (MessageLogged $message): void {
            if ($message->level === 'warning' && $message->message === 'bnpl.the_promise_of_a_cancelled_order_still_stands') {
                $this->stillStanding[] = $message->context['attempt'];
            }
        });
    }

    private function desk(): BnplOrderDesk
    {
        return app(BnplOrderDesk::class);
    }

    /** What the path that cancels an order does once the cancellation is committed. */
    private function cancel(int $order): ?BnplOperationResult
    {
        $this->theOrderIsCancelled($order);

        return $this->desk()->orderWasCancelled(Order::withoutGlobalScopes()->findOrFail($order));
    }

    private function givenUpByTheSweep(?int $limit = null): int
    {
        return app(BnplReconciliation::class)->sweep(limit: $limit)['given_up'];
    }

    private function refuses(string $operation): void
    {
        $this->provider->willAnswerTo($operation, new BnplProviderOutcome(
            status: AttemptStatus::Failed,
            errorCode: 'not_possible',
            errorMessage: 'It is too late for that.',
        ));
    }

    private function aRefundOf(string $amount, int $order = 101, string $status = 'approved'): RefundRequest
    {
        return RefundRequest::query()->findOrFail(DB::table('refund_requests')->insertGetId([
            'order_id' => $order, 'amount' => $amount, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /** What the refund desk does before it records a refund. */
    private function decide(RefundRequest $refund, int $order = 101): ?BnplOperationResult
    {
        return $this->desk()->refundWasDecided(order: Order::withoutGlobalScopes()->findOrFail($order), refund: $refund);
    }

    // ---- the orders are cancelled ------------------------------------------------------------------------------------------------

    public function test_the_promise_of_an_order_that_is_cancelled_is_given_up_once_whoever_brings_the_news(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise);

        $this->assertTrue($this->cancel(101)?->isDone());
        $this->assertNull($this->cancel(101), 'said twice, there is nothing left to give up');
        $this->assertSame(0, $this->givenUpByTheSweep());

        $this->assertSame(1, $this->provider->timesAsked('cancel'));
        $this->assertSame('cancelled', $promise->refresh()->status);
        $given = BnplAttemptOperation::query()->sole();
        $this->assertSame(
            ['cancel', 'orders-cancelled', 'system', null],
            [$given->operation, $given->idempotency_key, $given->requested_by_type, $given->requested_by],
        );
    }

    public function test_a_cart_of_two_orders_keeps_its_promise_until_the_second_is_cancelled_too(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise, id: 101, amount: '40');
        $this->anOrderPaidBy($promise, id: 102, amount: '60');

        $this->assertNull($this->cancel(101));
        $this->assertSame(0, $this->givenUpByTheSweep());
        $this->assertSame([], $this->provider->calls, 'the other order is still going out');

        $this->assertTrue($this->cancel(102)?->isDone());
    }

    /** What an employee or a seller is shown of the orders narrows every read of them. It must not narrow this one. */
    public function test_an_order_the_person_who_cancels_cannot_see_still_stands(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise, id: 101);
        $this->anOrderPaidBy($promise, id: 102);

        $this->assertNull($this->whileOnlySeeing(101, fn (): ?BnplOperationResult => $this->cancel(101)));
        $this->assertSame([], $this->provider->calls);
    }

    private function whileOnlySeeing(int $order, Closure $act): mixed
    {
        $scopes = Order::getAllGlobalScopes();
        Order::addGlobalScope('what_this_person_is_shown', static fn (Builder $orders): Builder => $orders->where('orders.id', $order));

        try {
            return $act();
        } finally {
            Order::setAllGlobalScopes($scopes);
        }
    }

    /** Nobody owes the rest of an order that is not delivered. What was taken stays: how much of it goes back is a decision about an amount. */
    public function test_after_a_partial_capture_a_cancelled_order_gives_the_rest_up_and_moves_none_of_what_was_taken(): void
    {
        $promises = [];
        foreach ([101 => 'said by the path that cancels', 102 => 'found by the sweep'] as $order => $how) {
            $promises[$how] = $this->aPromiseWithAPaidPayment();
            $this->anOrderPaidBy($promises[$how], id: $order);
            $this->wasCapturedBefore($promises[$how], amount: '30.000');
        }

        $this->assertTrue($this->cancel(101)?->isDone());
        $this->theOrderIsCancelled(102);
        $this->assertSame([1, 0], [$this->givenUpByTheSweep(), $this->givenUpByTheSweep()]);

        $this->assertSame(['cancel', 'cancel'], array_column($this->provider->calls, 'operation'));
        foreach ($promises as $how => $promise) {
            $promise->refresh();
            $this->assertSame(['partly_captured', '30.000', '0.000'], array_values($promise->only(['status', 'captured_amount', 'refunded_amount'])), $how);
            $this->assertSame(['0.000', '30.000'], [$promise->capturableRemainder(), $promise->refundableRemainder()], $how);
        }
    }

    public function test_after_everything_was_captured_a_cancelled_order_moves_nothing_by_itself(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise);
        $this->wasCapturedBefore($promise, amount: '100.000');

        $this->assertNull($this->cancel(101));
        $this->assertSame(0, $this->givenUpByTheSweep());

        $this->assertSame([], $this->provider->calls);
        $this->assertSame('captured', $promise->refresh()->status);
    }

    /** No path that cancels an order has to say so for its customer to be released. */
    public function test_what_no_path_said_the_sweep_finds_and_asks_about_once(): void
    {
        $promises = [];
        foreach ([101, 102, 103] as $order) {
            $promises[$order] = $this->aPromiseWithAPaidPayment();
            $this->anOrderPaidBy($promises[$order], id: $order);
        }
        $this->theOrderIsCancelled(101);
        $this->theOrderIsCancelled(103);

        $this->assertSame([1, 1, 0], [$this->givenUpByTheSweep(limit: 1), $this->givenUpByTheSweep(limit: 1), $this->givenUpByTheSweep()]);

        $this->assertSame(
            ['cancelled', 'authorised', 'cancelled'],
            array_map(static fn (BnplPaymentAttempt $promise): string => $promise->refresh()->status, array_values($promises)),
        );
        $this->assertSame(2, $this->provider->timesAsked('cancel'));
    }

    /** One whose orders cannot be found is a person's, and so is one whose cart stopped half way of becoming its orders. */
    public function test_a_promise_whose_orders_are_not_all_there_is_not_one_whose_orders_are_all_cancelled(): void
    {
        $this->aPromiseWithAPaidPayment();
        $halfWay = $this->aPromiseWithAPaidPayment(overrides: ['hook_completed_at' => null, 'hook_attempts' => 3]);
        $this->anOrderPaidBy($halfWay, id: 101);

        $this->assertNull($this->cancel(101), 'the first of its orders, and nobody built the second');
        $this->assertSame(0, $this->givenUpByTheSweep());
        $this->assertSame([], $this->provider->calls);
    }

    public function test_a_provider_that_will_not_take_the_promise_back_is_said_once_and_left_to_a_person(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $order = $this->anOrderPaidBy($promise);
        $this->refuses('cancel');
        $this->theOrderIsCancelled(101);

        $this->assertSame([0, 0], [$this->givenUpByTheSweep(), $this->givenUpByTheSweep()]);

        $this->assertSame([$promise->external_identifier], $this->stillStanding);
        $this->assertSame(1, $this->provider->timesAsked('cancel'));
        $this->assertSame(['authorised', 'not_possible'], [$promise->refresh()->status, $promise->operations()->value('last_error_code')]);

        $this->provider->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));
        $paid = $this->desk()->open($order->refresh());
        $this->assertTrue($this->desk()->mayGiveUp($paid), 'the order offers it');
        $this->assertTrue($this->desk()->giveUp(paid: $paid, requestKey: 'asked-again', by: 1)->isDone());
    }

    public function test_what_cannot_be_given_up_does_not_keep_a_run_from_the_next(): void
    {
        $captured = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($captured, id: 101, status: 'canceled');
        $this->wasCapturedBefore($captured, amount: '100.000');
        $this->anOrderPaidBy($this->aPromiseWithAPaidPayment(), id: 102, status: 'canceled');
        $this->refuses('cancel');

        $this->assertSame(0, $this->givenUpByTheSweep(limit: 1), 'the captured one is not asked about, and the next is refused');

        $this->anOrderPaidBy($this->aPromiseWithAPaidPayment(), id: 103, status: 'canceled');
        $this->provider->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));
        $this->assertSame(1, $this->givenUpByTheSweep(limit: 1), 'and what was refused is not asked about again');
        $this->assertSame(2, $this->provider->timesAsked('cancel'));
    }

    public function test_a_lost_answer_is_asked_about_and_the_promise_is_not_given_up_twice(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise);
        $this->provider->willNotAnswer('cancel');

        $this->assertTrue($this->cancel(101)?->isUnanswered);
        $this->assertSame([], $this->stillStanding, 'nobody knows yet whether it stands');
        $this->assertSame(0, $this->givenUpByTheSweep());

        $this->travel(16)->minutes();
        $this->provider->willAnswerTo('readOperation', $this->done(AttemptStatus::Cancelled));
        app(BnplReconciliation::class)->sweep();

        $this->assertSame('cancelled', $promise->refresh()->status);
        $this->assertSame(1, $this->provider->timesAsked('cancel'));
    }

    public function test_without_an_adapter_nothing_is_written_and_the_first_run_that_has_one_gives_it_up(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise, status: 'canceled');
        app()->offsetUnset('bnpl.provider.tabby');

        $this->assertSame(0, $this->givenUpByTheSweep());
        $this->assertSame(0, BnplAttemptOperation::query()->count());

        app()->instance('bnpl.provider.tabby', $this->provider);
        $this->assertSame(1, $this->givenUpByTheSweep());
    }

    // ---- a refund is decided -----------------------------------------------------------------------------------------------------

    /** The order is kept as 40 of the platform's own money and was paid with 100.000 dinars, so a line of 10 is worth 25.000 of them. */
    public function test_a_refund_sends_its_share_of_the_payment_back_through_the_provider_once(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise, amount: '40');
        $this->wasCapturedBefore($promise, amount: '100.000');
        $refund = $this->aRefundOf('10');

        $this->assertTrue($this->decide($refund)->isDone());
        $this->assertTrue(
            $this->decide($refund)->isDone(),
            'asked again it is still done, so a refund that was not recorded the first time can be recorded now',
        );

        $this->assertSame([['operation' => 'refund', 'amount' => '25.000', 'key' => "refund_request_{$refund->id}-1"]], $this->provider->calls);
        $this->assertSame(['captured', '25.000'], array_values($promise->refresh()->only(['status', 'refunded_amount'])));
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'and no wallet was credited');
    }

    /** Three thirds of ten dinars are 3.333, 3.334 and 3.333: together exactly what was paid, and not a fils more than was taken. */
    public function test_the_refunds_of_one_order_add_up_to_what_was_paid(): void
    {
        $promise = $this->aPromiseWithAPaidPayment('10.000');
        $this->anOrderPaidBy($promise, amount: '9');
        $this->wasCapturedBefore($promise, amount: '10.000');

        foreach (range(1, 3) as $ignored) {
            $refund = $this->aRefundOf('3');
            $this->assertTrue($this->decide($refund)->isDone());
            $refund->forceFill(['status' => 'refunded'])->save();
        }

        $this->assertSame(['3.333', '3.334', '3.333'], array_column($this->provider->calls, 'amount'));
        $this->assertSame('10.000', $promise->refresh()->refunded_amount);
    }

    public function test_a_refund_without_an_answer_is_not_done_and_is_not_asked_for_again(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise);
        $this->wasCapturedBefore($promise, amount: '100.000');
        $refund = $this->aRefundOf('10');
        $this->provider->willNotAnswer('refund');

        $this->assertFalse($this->decide($refund)->isDone());
        $this->assertFalse($this->decide($refund)->isDone());
        $this->assertSame(1, $this->provider->timesAsked('refund'));

        $this->travel(16)->minutes();
        $this->provider->willAnswerTo('readOperation', $this->done());
        app(BnplReconciliation::class)->sweep();

        $this->assertTrue($this->decide($refund)->isDone(), 'the provider had done it, and now the refund may be recorded');
        $this->assertSame(1, $this->provider->timesAsked('refund'));
    }

    public function test_a_refund_the_provider_refused_is_asked_for_anew_when_it_is_decided_again(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise);
        $this->wasCapturedBefore($promise, amount: '100.000');
        $refund = $this->aRefundOf('10');
        $this->refuses('refund');

        $refused = $this->decide($refund);
        $this->assertSame([false, 'The provider refused it.'], [$refused->isDone(), $refused->inWords()]);

        $this->provider->willAnswerTo('refund', $this->done());
        $this->assertTrue($this->decide($refund)->isDone());
        $this->assertSame(["refund_request_{$refund->id}-1", "refund_request_{$refund->id}-2"], array_column($this->provider->calls, 'key'));
        $this->assertSame('10.000', $promise->refresh()->refunded_amount);
    }

    /** Before a capture there is nothing to send back: the promise is what stands between the customer and the money. */
    public function test_a_refund_of_money_nobody_took_is_refused(): void
    {
        $this->anOrderPaidBy($this->aPromiseWithAPaidPayment());

        $refused = $this->decide($this->aRefundOf('10'));

        $this->assertSame([false, BnplOperationResult::NOTHING_CAPTURED_TO_REFUND], [$refused->isDone(), $refused->refusal]);
        $this->assertSame([], $this->provider->calls);
    }

    /** The orders under the reference are not one cart, and this one records no money of its own: what its refund is worth is anybody's guess. */
    public function test_a_refund_whose_worth_cannot_be_told_is_nobodys_to_guess(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise, id: 101, amount: '40', overrides: ['order_group_id' => 'one-cart']);
        $this->anOrderPaidBy($promise, id: 102, amount: '60', overrides: ['order_group_id' => 'another-cart']);
        $this->wasCapturedBefore($promise, amount: '100.000');

        $refused = $this->decide($this->aRefundOf('10'));

        $this->assertSame([false, BnplOperationResult::NO_SHARE_OF_THE_PAYMENT], [$refused->isDone(), $refused->refusal]);
        $this->assertSame([], $this->provider->calls);
    }

    /** The promise is in dinars. A payment that says riyals is not what it paid for, and 10.00 riyals are not 10.000 dinars. */
    public function test_a_share_in_another_currency_than_the_promise_is_not_sent(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise);
        $this->wasCapturedBefore($promise, amount: '100.000');
        DB::table('payment_requests')->update(['currency_code' => 'SAR']);

        $this->assertSame(BnplOperationResult::NO_SHARE_OF_THE_PAYMENT, $this->decide($this->aRefundOf('10'))->refusal);
        $this->assertSame([], $this->provider->calls);
    }

    // ---- an order that was not paid later ----------------------------------------------------------------------------------------

    public function test_an_order_that_was_not_paid_later_is_none_of_this_and_costs_no_statement(): void
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise, id: 101, status: 'canceled', overrides: ['payment_method' => 'paytabs']);
        $paidLater = $this->anOrderPaidBy($promise, id: 102, status: 'canceled');
        $paidOtherwise = Order::withoutGlobalScopes()->findOrFail(101);
        $refund = $this->aRefundOf('10');

        DB::enableQueryLog();
        $this->assertNull($this->desk()->orderWasCancelled($paidOtherwise));
        $this->assertNull($this->desk()->refundWasDecided(order: $paidOtherwise, refund: $refund));

        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $this->assertNull($this->desk()->orderWasCancelled($paidLater));
        $this->assertNull($this->desk()->refundWasDecided(order: $paidLater, refund: $refund));

        $this->assertSame([], DB::getQueryLog());
        $this->assertSame([], $this->provider->calls);
    }

}
