<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Events\OrderChangedStatus;
use App\Models\Order;
use App\Models\PaymentFollowUp;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\EndsAnAttempt;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\PaymentFollowUps;
use DomainException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnectorOfManyWays;

/** What becomes of a code a customer holds when the order is cancelled, or when a person ends the payment. */
final class ACancelledOrderEndsItsPaymentTest extends PaymentEngineTestCase
{
    private FakeConnectorOfManyWays $connector;

    private int $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectors($this->fake = $this->connector = new FakeConnectorOfManyWays(['methods' => PaymentMethodKind::cases()]));
        $this->connector->shows = new ShownToPay(as: ShownToPay::CODE, text: '770011');
        $account = $this->aShopThatCollects();
        $this->order = $this->anOrderOf('AE', (int) $account->legal_entity_id);
    }

    #[DataProvider('doorsThatCancel')]
    public function test_the_code_is_ended_at_the_provider_after_the_answer_has_gone_out(string $door): void
    {
        $attempt = $this->sent();

        $this->cancel(door: $door);
        self::assertSame(0, $this->connector->provider->timesCalled('end'), 'Whoever cancels does not wait for the provider.');
        $this->app->terminate();

        self::assertSame([PaymentState::CANCELLED, null, 1], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised, $this->connector->provider->timesCalled('end')]);
        self::assertSame(0, PaymentFollowUp::query()->count());
    }

    /** @return array<string, array{string}> */
    public static function doorsThatCancel(): array
    {
        return ['a model that is saved' => ['model'], 'a writer that tells of it' => ['event']];
    }

    public function test_one_that_told_nobody_is_found_by_whoever_follows_the_payments(): void
    {
        $attempt = $this->sent();
        DB::table('orders')->where('id', $this->order)->update(['order_status' => 'canceled']);
        $this->travel(10)->minutes();

        app(FollowsAttempts::class)->follow();

        self::assertSame(PaymentState::CANCELLED, $this->rowOf($attempt)->state);
    }

    #[DataProvider('endsThatAreNone')]
    public function test_what_was_not_ended_stays_open_says_so_once_and_is_tried_again(bool $isDown): void
    {
        $attempt = $this->sent();
        $this->connector->endsAs = PaymentState::WAITING;
        $this->connector->provider->isDown = $isDown;

        $this->cancel();
        $this->app->terminate();
        $this->travel(40)->minutes();
        app(FollowsAttempts::class)->follow();

        self::assertSame([PaymentState::WAITING, AttemptRaised::OPEN_AFTER_THE_ORDER_WAS_CANCELLED], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        $case = PaymentFollowUp::query()->sole();
        self::assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::STILL_OPEN_AT_THE_GATEWAY, 1], [$case->state, $case->reason, $case->build_attempts]);

        $this->connector->endsAs = PaymentState::CANCELLED;
        $this->connector->provider->isDown = false;
        $this->travel(40)->minutes();
        app(FollowsAttempts::class)->follow();
        self::assertSame([PaymentState::CANCELLED, null, PaymentFollowUp::CLOSED], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised, $case->refresh()->state]);
    }

    /** @return array<string, array{bool}> */
    public static function endsThatAreNone(): array
    {
        return ['the provider says it is still open' => [false], 'nobody answered' => [true]];
    }

    public function test_money_that_came_first_is_recorded_and_writes_and_returns_nothing_by_itself(): void
    {
        $attempt = $this->sent();
        $this->connector->provider->collect($attempt->id);

        $this->cancel();
        $this->app->terminate();

        self::assertSame([PaymentState::COLLECTED, AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        self::assertSame([[], [], PaymentFollowUps::ORDER_WAS_CANCELLED], [CountsWhatWasPaidFor::$times, $this->connector->provider->refunds, PaymentFollowUp::query()->sole()->reason]);
    }

    public function test_a_payment_of_an_order_that_was_cancelled_is_not_sent_any_more(): void
    {
        $attempt = $this->anAttempt(order: $this->order);
        DB::table('orders')->where('id', $this->order)->update(['order_status' => 'canceled']);

        $this->start($attempt);

        self::assertSame([PaymentState::CREATED, []], [$this->rowOf($attempt)->state, $this->connector->provider->calls]);
    }

    public function test_a_group_is_let_go_of_only_when_all_its_orders_were_cancelled(): void
    {
        $attempt = $this->sent();
        $other = $this->anOrderOf('AE', null);
        DB::table('orders')->whereIn('id', [$this->order, $other])->update(['order_group_id' => 'G-1']);
        DB::table('payment_attempts')->where('id', $attempt->id)->update(['order_id' => null, 'order_group_id' => 'G-1']);

        $this->cancel();
        $this->app->terminate();
        self::assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);

        $this->order = $other;
        $this->cancel();
        $this->app->terminate();
        self::assertSame(PaymentState::CANCELLED, $this->rowOf($attempt)->state);
    }

    public function test_the_promise_of_a_lender_is_left_to_the_ledger_that_keeps_it(): void
    {
        $attempt = $this->sent();
        $this->rowOf($attempt)->forceFill(['state' => PaymentState::AUTHORISED, 'carried_out_at' => now()])->save();

        $this->cancel();
        $this->app->terminate();
        $this->travel(40)->minutes();
        app(FollowsAttempts::class)->follow();

        self::assertSame([PaymentState::AUTHORISED, null, 0], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised, $this->connector->provider->timesCalled('end')]);
    }

    public function test_money_that_is_only_held_and_cannot_be_let_go_of_is_said(): void
    {
        $attempt = $this->sent();
        $this->connector->provider->become($attempt->id, PaymentState::AUTHORISED);

        $this->cancel();
        $this->app->terminate();

        self::assertSame([PaymentState::AUTHORISED, AttemptRaised::OPEN_AFTER_THE_ORDER_WAS_CANCELLED], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
    }

    public function test_an_order_that_moves_on_ends_nothing(): void
    {
        $attempt = $this->sent();

        event(new OrderChangedStatus(orderId: $this->order, status: 'confirmed'));
        $this->app->terminate();

        self::assertSame([PaymentState::WAITING, ['start']], [$this->rowOf($attempt)->state, $this->connector->provider->calls]);
    }

    public function test_a_person_ends_it_at_the_provider_as_well(): void
    {
        $attempt = $this->sent();
        $this->travel(31)->minutes();

        app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'The customer asked', by: 12);

        $row = $this->rowOf($attempt);
        self::assertSame([PaymentState::CANCELLED, 12, 'The customer asked', 1], [$row->state, $row->ended_by, $row->ended_because, $this->connector->provider->timesCalled('end')]);
    }

    #[DataProvider('endsThatAreNone')]
    public function test_what_the_provider_did_not_end_stays_open_until_the_person_says_they_know(bool $isDown): void
    {
        $attempt = $this->sent();
        $this->connector->endsAs = PaymentState::WAITING;
        $this->connector->provider->isDown = $isDown;
        $this->travel(31)->minutes();
        $end = fn (bool $knowing): Attempt => app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'The customer asked', by: 12, knowingItIsOpen: $knowing);

        try {
            $end(false);
            self::fail('It was ended.');
        } catch (DomainException $refused) {
            self::assertSame('the_gateway_did_not_end_this_payment_so_it_can_still_be_paid_there', $refused->getMessage());
        }
        self::assertSame([PaymentState::WAITING, null], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->ended_at]);

        $end(true);
        $this->connector->provider->isDown = false;
        $this->connector->provider->collect($attempt->id);
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        self::assertSame([PaymentState::COLLECTED, AttemptRaised::AFTER_A_PERSON_ENDED_IT, []], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised, CountsWhatWasPaidFor::$times]);
    }

    private function sent(): Attempt
    {
        $attempt = $this->anAttempt(order: $this->order);
        $this->start($attempt);

        return $this->rowOf($attempt)->toAttempt();
    }

    private function start(Attempt $attempt): void
    {
        app(AsksTheProvider::class)->start(attemptId: $attempt->id, returnTo: 'https://shop.test/back', notifyAt: '');
    }

    private function cancel(string $door = 'event'): void
    {
        if ($door === 'model') {
            Order::withoutGlobalScopes()->findOrFail($this->order)->forceFill(['order_status' => 'canceled'])->save();

            return;
        }
        DB::table('orders')->where('id', $this->order)->update(['order_status' => 'canceled']);
        event(new OrderChangedStatus(orderId: $this->order, status: 'canceled'));
    }
}
