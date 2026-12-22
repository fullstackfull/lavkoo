<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplOrderRelease;
use App\Services\Payments\Bnpl\BnplSettlement;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMyFatoorahSchema;
use Tests\Support\DrivesABnplPayment;
use Tests\TestCase;

/**
 * A verified promise becomes an order, once, and a promise that did not become one is not lost sight of (D2-09, second criterion).
 *
 * Marking the payment paid is a database write and building the order is not: it takes stock, books a courier and can die between any two of
 * those. So the release is two marks, and everything here is about the distance between them -- what happens when nobody runs the hook,
 * when it throws, when it returns without an order, and when a second delivery arrives in the middle of it.
 *
 * The hook is the stand-in the MyFatoorah tests use, whose effects can be counted one by one. The real hook, over a real basket and a real
 * order, is driven in {@see APayLaterOrderFromCheckoutToRefundTest}.
 */
class AReleasedPromiseHasItsOrderTest extends TestCase
{
    use BuildsMyFatoorahSchema;
    use DrivesABnplPayment;

    private const HOOK = 'myfatoorah_test_success_hook';

    /** @var list<MessageLogged> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        require_once base_path('tests/Support/myfatoorah_test_hooks.php');
        unset($GLOBALS['myfatoorah_success_should_throw'], $GLOBALS['myfatoorah_success_throw_after'], $GLOBALS['myfatoorah_success_reentry']);
        $GLOBALS['myfatoorah_success_calls'] = [];
        $GLOBALS['myfatoorah_effects'] = [];

        $this->buildMyFatoorahSchema();
        $this->buildBnplSchema();
        $this->buyNowPayLaterIsPrepared();

        Event::listen(MessageLogged::class, function (MessageLogged $message): void {
            $this->logged[] = $message;
        });
    }

    /** @param array<string, mixed> $payment */
    private function aPromiseTheProviderConfirms(array $payment = []): BnplPaymentAttempt
    {
        $attempt = $this->anAttempt(overrides: ['payment_request_id' => $this->aPaymentRow($payment + ['success_hook' => self::HOOK])]);
        $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($attempt));

        return $attempt;
    }

    private function deliver(BnplPaymentAttempt $attempt): TestResponse
    {
        return $this->postJson('/api/payments/bnpl/tabby/notification', ['external_identifier' => $attempt->external_identifier]);
    }

    /** @return list<object> */
    private function ordersOf(BnplPaymentAttempt $attempt): array
    {
        return DB::table('orders')->where('transaction_ref', $attempt->provider_reference)->get()->all();
    }

    private function hookRuns(): int
    {
        return count($GLOBALS['myfatoorah_success_calls']);
    }

    /** The one critical line that says a customer is owed an order, or null. */
    private function theAlarm(): ?MessageLogged
    {
        foreach ($this->logged as $message) {
            if ($message->level === 'critical' && $message->message === 'bnpl.a_released_promise_has_no_order') {
                return $message;
            }
        }

        return null;
    }

    public function test_a_confirmed_promise_marks_the_payment_and_builds_its_order_however_often_it_is_delivered(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();

        $this->deliver($attempt)->assertOk()->assertJson(['status' => 'authorised', 'released' => true]);
        foreach (range(1, 4) as $ignored) {
            $this->deliver($attempt)->assertOk()->assertJson(['released' => false]);
        }

        $this->assertCount(1, $this->ordersOf($attempt), 'five deliveries of one promise, one order');
        $this->assertSame(1, $this->hookRuns());

        $attempt->refresh();
        $this->assertNotNull($attempt->released_at);
        $this->assertNotNull($attempt->hook_completed_at, 'the second mark says that the order exists');
        $this->assertSame(1, $attempt->hook_attempts);
        $this->assertNull($attempt->hook_error);

        $payment = DB::table('payment_requests')->where('id', $attempt->payment_request_id)->first();
        $this->assertSame(1, (int) $payment->is_paid);
        $this->assertSame($attempt->provider_reference, $payment->transaction_id, 'the order is found again by the provider reference');
        $this->assertSame('tabby', $payment->payment_method);
    }

    /** @return array<string, array{AttemptStatus}> */
    public static function answersThatAreNoPromise(): array
    {
        return [
            'still deciding' => [AttemptStatus::Pending],
            'the customer is still there' => [AttemptStatus::Redirected],
            'refused' => [AttemptStatus::Failed],
            'lapsed' => [AttemptStatus::Expired],
            'given up at the provider' => [AttemptStatus::Cancelled],
        ];
    }

    #[DataProvider('answersThatAreNoPromise')]
    public function test_no_order_and_no_payment_without_an_authorisation(AttemptStatus $answer): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($attempt, $answer));

        $this->deliver($attempt)->assertOk()->assertJson(['status' => $answer->value])->assertJsonMissing(['released' => true]);

        $this->assertSame([], $this->ordersOf($attempt));
        $this->assertSame(0, $this->hookRuns());
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    public function test_a_stored_payment_that_changed_after_it_was_asked_for_builds_no_order(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        DB::table('payment_requests')->where('id', $attempt->payment_request_id)->update(['payment_amount' => '100.001']);

        $this->deliver($attempt)->assertOk()->assertJson(['released' => false]);

        $this->assertSame([], $this->ordersOf($attempt), 'the promise is for the amount that was asked, and that is no longer the stored one');
        $this->assertSame(AttemptStatus::Mismatch, $attempt->refresh()->statusEnum());
        $this->assertSame('the_stored_payment_is_not_the_one_this_promise_was_asked_for', $attempt->last_error_code);
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    public function test_a_delivery_that_arrives_while_the_order_is_being_built_does_not_build_it_again(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $GLOBALS['myfatoorah_success_reentry'] = function () use ($attempt): void {
            $this->deliver($attempt)->assertOk()->assertJson(['released' => false]);
        };

        $this->deliver($attempt)->assertOk()->assertJson(['released' => true]);

        $this->assertSame(1, $this->hookRuns());
        $this->assertCount(1, $this->ordersOf($attempt));
        $this->assertSame(1, $attempt->refresh()->hook_attempts);
    }

    public function test_a_hook_that_dies_leaves_a_paid_payment_that_is_findable_and_says_nothing_about_the_customer(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $GLOBALS['myfatoorah_success_should_throw'] = true;

        $this->deliver($attempt)->assertOk()->assertJson(['released' => true]);

        $attempt->refresh();
        $this->assertTrue($attempt->hookIsUnfinished());
        $this->assertSame(1, BnplPaymentAttempt::query()->owedAnOrder()->count());
        $this->assertStringStartsWith('RuntimeException at myfatoorah_test_hooks.php:', (string) $attempt->hook_error);
        $this->assertStringNotContainsString('on purpose', (string) $attempt->hook_error, 'the message of a failure can carry the customer in it');

        $this->assertNotNull($this->theAlarm(), 'a payment that was taken and has no order is said out loud');
        $this->assertStringNotContainsString('on purpose', json_encode($this->theAlarm()->context));
        $this->assertSame(1, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    public function test_the_next_delivery_does_not_touch_a_hook_that_began(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $GLOBALS['myfatoorah_success_throw_after'] = 'stock_reservation';
        $this->deliver($attempt);
        unset($GLOBALS['myfatoorah_success_throw_after']);

        $this->deliver($attempt)->assertOk()->assertJson(['released' => false]);

        $this->assertSame(1, $this->hookRuns(), 'a delivery cannot tell a hook that died from one that is still running');
        $this->assertSame(1, myfatoorah_test_effect_count('stock_reservation'));
    }

    public function test_a_claim_whose_process_stopped_before_the_hook_is_picked_up_by_the_next_delivery(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $attempt->update(['status' => 'authorised', 'authorised_amount' => '100.000', 'authorised_currency' => 'KWD', 'released_at' => now()]);
        DB::table('payment_requests')->where('id', $attempt->payment_request_id)->update(['is_paid' => 1, 'transaction_id' => $attempt->provider_reference]);

        $this->deliver($attempt)->assertOk()->assertJson(['released' => false]);

        $this->assertCount(1, $this->ordersOf($attempt), 'the payment was marked paid and nobody had started its hook');
        $this->assertNotNull($attempt->refresh()->hook_completed_at);
    }

    public function test_a_hook_that_returns_without_an_order_has_not_finished(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms(['success_hook' => 'myfatoorah_concurrency_noop_hook']);

        $this->deliver($attempt)->assertOk();

        $this->assertNull($attempt->refresh()->hook_completed_at, 'the hook answers nothing, so the order is what says that it worked');
        $this->assertSame(BnplOrderRelease::NO_ORDER, $attempt->hook_error);
        $this->assertNotNull($this->theAlarm());
    }

    public function test_a_payment_that_names_no_hook_is_said_and_not_ignored(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms(['success_hook' => 'a_hook_that_does_not_exist']);

        $this->deliver($attempt)->assertOk();

        $this->assertSame(BnplOrderRelease::NO_HOOK, $attempt->refresh()->hook_error);
        $this->assertNotNull($this->theAlarm());
    }

    public function test_an_order_hook_that_stopped_is_run_again_until_there_is_an_order_and_not_for_ever(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $GLOBALS['myfatoorah_success_should_throw'] = true;
        $this->deliver($attempt);
        $release = app(BnplOrderRelease::class);

        $this->assertFalse($release->finish($attempt->refresh()), 'the second run dies as the first did');
        $GLOBALS['myfatoorah_success_should_throw'] = false;
        $this->assertTrue($release->finish($attempt->refresh()));
        $this->assertCount(1, $this->ordersOf($attempt));
        $this->assertNull($attempt->refresh()->hook_error);

        $this->assertFalse($release->finish($attempt), 'a finished release has nothing left to run');
        $this->assertSame(BnplOrderRelease::MOST_RUNS, $this->hookRuns());
    }

    /** Two sweeps read one unfinished release. The second goes by a figure the first has already moved, and leaves it alone. */
    public function test_of_two_that_read_the_same_unfinished_release_one_runs_it(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $GLOBALS['myfatoorah_success_should_throw'] = true;
        $this->deliver($attempt);
        $readByOne = BnplPaymentAttempt::query()->findOrFail($attempt->getKey());
        $readByTheOther = BnplPaymentAttempt::query()->findOrFail($attempt->getKey());

        app(BnplOrderRelease::class)->finish($readByOne);
        app(BnplOrderRelease::class)->finish($readByTheOther);

        $this->assertSame(2, $this->hookRuns(), 'the delivery ran it once and one of the two sweeps ran it again');
        $this->assertSame(2, $attempt->refresh()->hook_attempts);
    }

    public function test_after_the_last_run_it_is_a_persons(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $GLOBALS['myfatoorah_success_should_throw'] = true;
        $this->deliver($attempt);
        foreach (range(1, 5) as $ignored) {
            app(BnplOrderRelease::class)->finish($attempt->refresh());
        }

        $this->assertSame(BnplOrderRelease::MOST_RUNS, $this->hookRuns());
        $this->assertTrue($attempt->refresh()->hookIsUnfinished(), 'and it still says that it is owed an order');
    }

    /** Only the order hook has something that stops a second run from paying out a second time. */
    public function test_a_hook_that_builds_no_order_is_never_run_twice(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms(['attribute' => 'add_funds_to_wallet']);
        $GLOBALS['myfatoorah_success_throw_after'] = 'wallet_credit';
        $this->deliver($attempt);
        unset($GLOBALS['myfatoorah_success_throw_after']);

        $this->assertFalse(app(BnplOrderRelease::class)->finish($attempt->refresh()));

        $this->assertSame(1, myfatoorah_test_effect_count('wallet_credit'));
    }

    public function test_a_provider_that_does_not_answer_is_asked_for_the_same_delivery_again(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $provider = $this->aProvider()->willNotAnswer('read');

        $this->deliver($attempt)->assertStatus(503)->assertJson(['received' => false, 'reason' => 'the_provider_could_not_be_asked']);

        $this->assertSame(AttemptStatus::Pending, $attempt->refresh()->statusEnum(), 'silence is no answer, so nothing is written');
        $this->assertStringNotContainsString(ABnplProviderDouble::A_PERSONS_DETAIL, json_encode(array_map(
            static fn (MessageLogged $message): array => [$message->message, $message->context],
            $this->logged,
        )));

        $provider->willAnswerTo('read', $this->theProviderAuthorised($attempt));
        $this->deliver($attempt)->assertOk()->assertJson(['released' => true]);
        $this->assertCount(1, $this->ordersOf($attempt));
    }

    public function test_an_answer_that_comes_back_late_does_not_take_a_confirmed_promise_away(): void
    {
        $attempt = $this->anAttempt(overrides: ['payment_request_id' => $this->aPaymentRow(['success_hook' => self::HOOK])]);
        $provider = $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($attempt, AttemptStatus::Pending));
        // While the first reading is on its way back with "still deciding", a second one brings the authorisation home.
        $provider->whileTheNextIsHeld(function () use ($attempt, $provider): void {
            $provider->willAnswerTo('read', $this->theProviderAuthorised($attempt));
            $this->deliver($attempt)->assertJson(['released' => true]);
            $provider->willAnswerTo('read', $this->theProviderAuthorised($attempt, AttemptStatus::Pending));
        });

        $this->deliver($attempt)->assertOk();

        $this->assertSame(AttemptStatus::Authorised, $attempt->refresh()->statusEnum());
        $this->assertCount(1, $this->ordersOf($attempt));
    }

    public function test_money_taken_together_with_the_promise_is_a_capture_that_can_be_refunded(): void
    {
        $attempt = $this->aPromiseTheProviderConfirms();
        $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($attempt, AttemptStatus::Captured));

        $this->deliver($attempt)->assertOk()->assertJson(['status' => 'captured', 'released' => true]);

        $attempt->refresh();
        $this->assertCount(1, $this->ordersOf($attempt));
        $this->assertSame('100.000', $attempt->captured_amount);
        $this->assertSame('100.000', $attempt->settledTotalOf(Operation::Capture), 'the total and the rows agree');
        $this->assertSame('0.000', $attempt->capturableRemainder());
        $this->assertSame('100.000', $attempt->refundableRemainder());
    }

    public function test_a_promise_this_shop_gave_up_is_not_brought_back_by_a_reading_that_is_behind(): void
    {
        $attempt = $this->anAuthorisedAttempt(overrides: ['payment_request_id' => $this->aPaymentRow(['success_hook' => self::HOOK])]);
        $provider = $this->aProvider()->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));
        app(BnplSettlement::class)->cancel($attempt, $provider, 'given-up');
        $provider->willAnswerTo('read', $this->theProviderAuthorised($attempt));

        $this->deliver($attempt)->assertOk()->assertJson(['status' => 'cancelled']);

        $this->assertSame(0, $provider->timesAsked('read'));
        $this->assertSame([], $this->ordersOf($attempt));
    }
}
