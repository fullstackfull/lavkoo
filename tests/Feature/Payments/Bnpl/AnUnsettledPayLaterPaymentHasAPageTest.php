<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\AuditLog;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOrderRelease;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplReconciliation;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\BuildsAnOrderPaidLater;

/**
 * A pay-later payment nothing settles by itself is counted for as long as it is not settled, and a person can settle it (D2-09).
 *
 * It usually has no order, so the order page cannot show it: the customer signed and the order could not be built, or what they signed is not what
 * was asked for. It is on a list of its own, over real routes: ask the provider again, give up what is left, send back what was taken.
 */
class AnUnsettledPayLaterPaymentHasAPageTest extends ApiAddressTestCase
{
    use BuildsAdminEmployees;
    use BuildsAnOrderPaidLater;

    private const LIST = '/admin/orders/pay-later-promises';

    protected function setUp(): void
    {
        parent::setUp();

        require_once base_path('tests/Support/myfatoorah_test_hooks.php');
        unset($GLOBALS['myfatoorah_success_should_throw'], $GLOBALS['myfatoorah_success_throw_after'], $GLOBALS['myfatoorah_success_reentry']);
        $GLOBALS['myfatoorah_success_calls'] = [];
        $GLOBALS['myfatoorah_effects'] = [];

        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->buildTheDeskOfOrdersPaidLater();
        $this->provider->willAnswerTo('cancel', $this->done(AttemptStatus::Cancelled));
    }

    /** Signed for, confirmed, and every run the sweep had for its order is used up. */
    private function aPaymentWithoutAnOrder(): BnplPaymentAttempt
    {
        $promise = $this->aPromiseWithAPaidPayment(overrides: ['hook_completed_at' => null, 'hook_attempts' => BnplOrderRelease::MOST_RUNS]);
        DB::table('payment_requests')->where('id', $promise->payment_request_id)->update(['success_hook' => 'myfatoorah_test_success_hook']);
        $this->provider->willAnswerTo('read', $this->theProviderAuthorised($promise));

        return $promise;
    }

    /** What the customer signed is not what was asked for, and some of it was taken when they did. */
    private function aPaymentThatIsNotTheOneAskedFor(string $taken = '20.000'): BnplPaymentAttempt
    {
        $attempt = $this->anAttempt(AttemptStatus::Redirected);
        $this->provider->willAnswerTo('read', new BnplProviderOutcome(
            status: AttemptStatus::PartlyCaptured, providerReference: $attempt->provider_reference, amount: '90.000', currency: 'KWD', capturedAmount: $taken,
        ));
        $this->postJson('/api/payments/bnpl/tabby/notification', ['external_identifier' => $attempt->external_identifier])->assertOk();

        return $attempt->refresh();
    }

    /** @param array<string, mixed> $form */
    private function ask(BnplPaymentAttempt $attempt, string $what, array $form = []): TestResponse
    {
        return $this->from(self::LIST)->post(self::LIST . "/{$attempt->id}/{$what}", $form + ['request_key' => (string) Str::uuid()]);
    }

    private function theList(): string
    {
        return (string) $this->get(self::LIST)->assertOk()->getContent();
    }

    private function sweep(): int
    {
        return app(BnplReconciliation::class)->sweep()['waiting_for_a_person'];
    }

    // ---------------------------------------------------------------- it is counted, said and shown

    public function test_it_is_counted_on_every_run_said_once_a_day_and_listed_until_it_is_settled(): void
    {
        $noOrder = $this->aPaymentWithoutAnOrder();
        $notAskedFor = $this->aPaymentThatIsNotTheOneAskedFor();
        $settled = $this->aPromiseWithAPaidPayment();
        $said = [];
        Event::listen(static function (MessageLogged $message) use (&$said): void {
            if ($message->message === 'bnpl.a_promise_waits_for_a_person') {
                $said[] = [$message->level, $message->context['about']];
            }
        });

        $this->assertSame([2, 2], [$this->sweep(), $this->sweep()]);
        $this->assertSame([['critical', $noOrder->external_identifier], ['critical', $notAskedFor->external_identifier]], $said);
        $this->travel(25)->hours();
        $this->sweep();
        $this->assertCount(4, $said);

        $page = $this->theList();
        $this->assertStringContainsString($noOrder->provider_reference, $page);
        $this->assertStringContainsString($notAskedFor->provider_reference, $page);
        $this->assertStringContainsString('the_authorised_amount_is_not_the_one_requested', $page);
        $this->assertStringNotContainsString($settled->provider_reference, $page);
        $this->artisan('payments:reconcile-bnpl')->expectsOutputToContain('2 payment(s) wait for a person');
    }

    public function test_the_list_offers_what_can_be_done_with_each(): void
    {
        $noOrder = $this->aPaymentWithoutAnOrder();
        $notAskedFor = $this->aPaymentThatIsNotTheOneAskedFor();

        $page = $this->theList();

        foreach ([[$noOrder, 'ask-again', 1], [$noOrder, 'cancel', 1], [$noOrder, 'refund', 0], [$notAskedFor, 'cancel', 1], [$notAskedFor, 'refund', 1]] as [$of, $what, $times]) {
            $this->assertSame($times, substr_count($page, self::LIST . "/{$of->id}/{$what}\""), "{$of->status} {$what}");
        }
        $this->assertStringContainsString('max="20.000"', $page);
    }

    // ---------------------------------------------------------------- ask again

    public function test_asked_again_after_what_stopped_it_was_put_right_it_gets_its_order(): void
    {
        $promise = $this->aPaymentWithoutAnOrder();
        $GLOBALS['myfatoorah_success_should_throw'] = true;
        $this->ask($promise, 'ask-again')->assertRedirect(self::LIST);
        $this->assertSame('warning: The provider was asked. This payment still has no order.', $this->whatTheOperatorIsTold());
        $this->assertSame(BnplOrderRelease::MOST_RUNS + 1, $promise->refresh()->hook_attempts);

        unset($GLOBALS['myfatoorah_success_should_throw']);
        $this->ask($promise, 'ask-again')->assertRedirect(self::LIST);

        $this->assertSame('success: The payment is confirmed and its order is there now.', $this->whatTheOperatorIsTold());
        $this->assertSame(1, DB::table('orders')->where('transaction_ref', $promise->provider_reference)->count());
        $this->assertSame([0, null], [$this->sweep(), $promise->refresh()->hook_error]);
        $line = AuditLog::query()->where('action', 'order.pay_later_asked_again')->latest('id')->first();
        $this->assertSame([1, $promise->id], [(int) $line->actor_id, (int) $line->subject_id]);
        $this->ask($promise, 'ask-again')->assertNotFound();
    }

    public function test_asked_again_about_a_payment_the_provider_now_reports_as_it_was_asked_for_it_gets_its_order(): void
    {
        $attempt = $this->anAttempt(AttemptStatus::Mismatch, ['last_error_code' => 'the_provider_named_no_currency']);
        DB::table('payment_requests')->where('id', $attempt->payment_request_id)->update(['success_hook' => 'myfatoorah_test_success_hook']);
        $this->provider->willAnswerTo('read', $this->theProviderAuthorised($attempt));

        $this->ask($attempt, 'ask-again');

        $this->assertSame('authorised', $attempt->refresh()->status);
        $this->assertSame([1, 1], [count($GLOBALS['myfatoorah_success_calls']), DB::table('orders')->count()], 'and it is built once');
    }

    public function test_asked_again_about_a_payment_that_is_over_it_leaves_the_list_without_an_order(): void
    {
        $promise = $this->aPaymentWithoutAnOrder();
        $this->provider->willAnswerTo('read', $this->theProviderAuthorised($promise, AttemptStatus::Expired));

        $this->ask($promise, 'ask-again');

        $this->assertSame(['expired', 0, 0], [$promise->refresh()->status, DB::table('orders')->count(), $this->sweep()]);
    }

    // ---------------------------------------------------------------- give it up, send it back

    public function test_a_payment_without_an_order_is_given_up_once_and_is_nobodys_work_any_more(): void
    {
        $promise = $this->aPaymentWithoutAnOrder();
        $form = ['request_key' => (string) Str::uuid()];

        $this->ask($promise, 'cancel', $form)->assertRedirect(self::LIST);

        $this->assertSame('success: The provider confirmed it.', $this->whatTheOperatorIsTold());
        $this->assertSame(['cancelled', 0], [$promise->refresh()->status, $this->sweep()]);
        $this->assertSame(1, $this->provider->timesAsked('cancel'));
        $this->assertSame([1, 'admin'], array_values($promise->operations()->sole()->only(['requested_by', 'requested_by_type'])));
        $this->assertSame(1, AuditLog::query()->where('action', 'order.pay_later_cancel_asked')->count());
    }

    public function test_what_was_taken_with_a_payment_nobody_asked_for_goes_back_and_the_rest_is_given_up(): void
    {
        $attempt = $this->aPaymentThatIsNotTheOneAskedFor();
        $this->assertSame(['mismatch', '20.000', null], [$attempt->status, $attempt->captured_amount, $attempt->authorised_amount]);

        $this->ask($attempt, 'cancel');
        $this->assertSame(1, $this->sweep(), 'the customer still has paid something');
        $this->ask($attempt, 'refund', ['amount' => '20.001']);
        $this->assertSame('error: This is more than is left.', $this->whatTheOperatorIsTold());
        $this->ask($attempt, 'refund', ['amount' => '20.000', 'reason' => 'not what they ordered']);

        $this->assertSame('success: The provider confirmed it.', $this->whatTheOperatorIsTold());
        $this->assertSame(['20.000', 'not what they ordered', 0], [$attempt->refresh()->refunded_amount, $this->provider->reason, $this->sweep()]);
    }

    public function test_a_payment_whose_order_stands_is_not_given_up_from_the_list(): void
    {
        $promise = $this->aPaymentWithoutAnOrder();
        $this->anOrderPaidBy($promise);

        $this->ask($promise, 'cancel');

        $this->assertStringStartsWith('error: ', $this->whatTheOperatorIsTold());
        $this->assertSame([0, 'authorised'], [$this->provider->timesAsked('cancel'), $promise->refresh()->status]);
    }

    public function test_a_refund_of_another_figure_than_was_asked_is_told_to_the_operator(): void
    {
        $attempt = $this->aPaymentThatIsNotTheOneAskedFor();
        $this->provider->willAnswerTo('refund', new BnplProviderOutcome(status: AttemptStatus::Captured, amount: '5.000', currency: 'KWD'));

        $this->ask($attempt, 'refund', ['amount' => '20.000']);

        $this->assertStringStartsWith('warning: The provider moved another amount than was asked for.', $this->whatTheOperatorIsTold());
        $this->assertSame(['5.000', 1], [$attempt->refresh()->refunded_amount, $this->sweep()]);
    }

    // ---------------------------------------------------------------- who may

    public function test_it_asks_for_the_permission_over_orders(): void
    {
        $promise = $this->aPaymentWithoutAnOrder();
        foreach ([['catalog'], ['orders']] as $which => $modules) {
            $this->actingAs($this->employeeHolding($modules), 'admin');
            $answers = [$this->get(self::LIST)->status(), $this->ask($promise, 'cancel')->isRedirect(self::LIST)];

            $this->assertSame($which === 1 ? 200 : 302, $answers[0], $modules[0]);
            $this->assertSame($which, $this->provider->timesAsked('cancel'), $modules[0]);
        }
    }

    public function test_with_the_mode_off_the_page_is_not_there_and_nothing_of_it_is_read(): void
    {
        $promise = $this->aPaymentWithoutAnOrder();
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        DB::enableQueryLog();

        $this->get(self::LIST)->assertNotFound();
        foreach (['ask-again', 'cancel', 'refund'] as $what) {
            $this->ask($promise, $what)->assertNotFound();
        }

        $this->assertSame([], preg_grep('/bnpl_/', array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();
        $this->assertSame([], array_filter($this->provider->calls, static fn (array $call): bool => $call['operation'] !== 'read'));
    }
}
