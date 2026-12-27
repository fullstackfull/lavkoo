<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Console\ScheduleDefinition;
use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOrderRelease;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\BnplReconciliation;
use App\Services\Payments\Bnpl\BnplSettlement;
use App\Services\Payments\PaymentAccountBinding;
use ArrayObject;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsMyFatoorahSchema;
use Tests\Support\DrivesABnplPayment;
use Tests\TestCase;

/**
 * Whatever was sent to a pay-later provider and never answered is asked about, and an order release that stopped is finished (D2-09).
 *
 * The rows are the memory: a start is written before the provider is called, an operation is written before the money is asked for, and a
 * release leaves its first mark before the order is built. This drives the sweep that reads them, through the command an operator and the
 * schedule run.
 */
class WhatNeverCameBackIsAskedAboutTest extends TestCase
{
    use BuildsMyFatoorahSchema;
    use DrivesABnplPayment;

    private const NOTHING_FOUND = [
        'attempts' => 0, 'authorised' => 0, 'over' => 0, 'operations' => 0, 'settled' => 0, 'unanswered' => 0, 'orders' => 0, 'no_order' => 0, 'ended' => 0,
        'given_up' => 0, 'lapsing' => 0, 'waiting_for_a_person' => 0, 'orders_without_payment' => 0,
    ];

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
    }

    /** @param array<string, mixed> $overrides */
    private function aPaymentInFlight(array $overrides = [], AttemptStatus $status = AttemptStatus::Redirected): BnplPaymentAttempt
    {
        return $this->anAttempt($status, $overrides + ['payment_request_id' => $this->aPaymentRow(['success_hook' => 'myfatoorah_test_success_hook'])]);
    }

    /** Long enough for the process that wrote a row to have answered for it. */
    private function aWhileLater(int $minutes = 16): void
    {
        $this->travel($minutes)->minutes();
    }

    /** @return array<string, int> */
    private function sweep(?int $limit = null): array
    {
        return app(BnplReconciliation::class)->sweep(limit: $limit);
    }

    /**
     * @param array<string, int> $expected the figures that are not zero
     * @param array<string, int> $found
     */
    private function assertFound(array $expected, array $found): void
    {
        $this->assertSame(array_replace(self::NOTHING_FOUND, $expected), $found);
    }

    private function ordersOf(BnplPaymentAttempt $attempt): int
    {
        return DB::table('orders')->where('transaction_ref', $attempt->refresh()->provider_reference)->count();
    }

    public function test_an_authorisation_the_customer_never_came_back_from_becomes_its_order(): void
    {
        $attempt = $this->aPaymentInFlight();
        $provider = $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($attempt));

        $this->assertFound([], $this->sweep());
        $this->assertSame([], $provider->calls, 'a customer who is still at the provider is not an abandoned payment');

        $this->aWhileLater();
        $this->assertFound(['attempts' => 1, 'authorised' => 1, 'orders' => 1], $this->sweep());

        $this->assertSame(1, $this->ordersOf($attempt));
        $this->assertSame(1, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));

        $this->aWhileLater();
        $this->assertFound([], $this->sweep());
        $this->assertSame(1, $this->ordersOf($attempt), 'and nothing is left to ask or to build');
    }

    public function test_a_start_whose_answer_was_lost_is_found_by_the_name_this_platform_gave_it(): void
    {
        $attempt = $this->aPaymentInFlight(['provider_reference' => null, 'external_identifier' => 'ours-1'], AttemptStatus::Created);
        $provider = $this->aProvider()->willAnswerTo('find', new BnplProviderOutcome(
            status: AttemptStatus::Authorised, providerReference: 'theirs-1', amount: '100', currency: 'kwd',
        ));
        $this->aWhileLater();

        $this->assertFound(['attempts' => 1, 'authorised' => 1, 'orders' => 1], $this->sweep());

        $this->assertSame([['operation' => 'find', 'amount' => null, 'key' => 'ours-1']], $provider->calls);
        $this->assertSame('theirs-1', $attempt->refresh()->provider_reference, 'what the lost answer would have carried');
        $this->assertSame(1, $this->ordersOf($attempt));
    }

    public function test_a_start_the_provider_has_never_heard_of_is_over(): void
    {
        $attempt = $this->aPaymentInFlight(['provider_reference' => null], AttemptStatus::Created);
        $this->aProvider()->willAnswerTo('find', BnplProviderOutcome::failed('not_found', 'No such payment.'));
        $this->aWhileLater();

        $this->assertFound(['attempts' => 1, 'over' => 1], $this->sweep());

        $this->assertSame(AttemptStatus::Failed, $attempt->refresh()->statusEnum());
        $this->assertSame('not_found', $attempt->last_error_code);
        $this->aWhileLater();
        $this->assertFound([], $this->sweep());
    }

    public function test_a_promise_the_provider_cannot_name_is_a_persons_and_builds_no_order(): void
    {
        $attempt = $this->aPaymentInFlight(['provider_reference' => null], AttemptStatus::Created);
        $this->aProvider()->willAnswerTo('find', new BnplProviderOutcome(status: AttemptStatus::Authorised, amount: '100.000', currency: 'KWD'));
        $this->aWhileLater();

        $this->sweep();

        $this->assertSame(AttemptStatus::Mismatch, $attempt->refresh()->statusEnum());
        $this->assertSame('the_provider_named_no_reference_for_its_promise', $attempt->last_error_code);
        $this->assertSame(0, DB::table('orders')->count());
    }

    /** The row says that the provider was called, so an answer that knows nothing yet must not put it back to "never sent". */
    public function test_a_provider_that_cannot_say_yet_leaves_the_question_open(): void
    {
        $attempt = $this->aPaymentInFlight();
        $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($attempt, AttemptStatus::Created));
        $this->aWhileLater();

        $this->assertFound(['attempts' => 1, 'unanswered' => 1], $this->sweep());

        $this->assertSame(AttemptStatus::Pending, $attempt->refresh()->statusEnum());
    }

    /** @return array<string, array{BnplProviderOutcome, string, string, string}> answer, the operation's state, captured, left to capture */
    public static function whatBecameOfACapture(): array
    {
        return [
            'it was done' => [
                new BnplProviderOutcome(status: AttemptStatus::Captured, providerReference: 'cap-9'),
                BnplAttemptOperation::SUCCEEDED, '60.000', '40.000',
            ],
            'nobody can say yet' => [new BnplProviderOutcome(status: AttemptStatus::Pending), BnplAttemptOperation::REQUESTED, '0.000', '40.000'],
        ];
    }

    #[DataProvider('whatBecameOfACapture')]
    public function test_a_capture_that_never_came_back_is_asked_about_under_its_own_key(
        BnplProviderOutcome $answer,
        string $state,
        string $captured,
        string $left,
    ): void {
        $attempt = $this->anAuthorisedAttempt(overrides: ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1]);
        $provider = $this->aProvider()->willNotAnswer('capture')->willAnswerTo('readOperation', $answer);
        app(BnplSettlement::class)->capture($attempt, $provider, '60.000', 'cap-key');
        $this->aWhileLater();

        $found = $this->sweep();

        $this->assertSame(1, $found['operations']);
        $this->assertSame($state === BnplAttemptOperation::REQUESTED ? 1 : 0, $found['unanswered']);
        $this->assertSame($state === BnplAttemptOperation::REQUESTED ? 0 : 1, $found['settled']);
        $this->assertSame(1, $provider->timesAsked('capture'), 'the money is never asked for a second time');
        $this->assertSame(['operation' => 'readOperation', 'amount' => null, 'key' => 'cap-key'], $provider->calls[1]);

        $attempt->refresh();
        $this->assertSame($state, $attempt->operations()->sole()->state);
        $this->assertSame([$captured, $left], [$attempt->captured_amount, $attempt->capturableRemainder()]);
        $this->assertSame($attempt->captured_amount, $attempt->settledTotalOf(Operation::Capture));
    }

    /** The request may still be on its way there when the provider is first asked about it, and then "no" is true for a moment. */
    public function test_a_provider_that_says_no_when_it_is_asked_later_is_believed_the_second_time(): void
    {
        $attempt = $this->anAuthorisedAttempt(overrides: ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1]);
        $provider = $this->aProvider()->willNotAnswer('capture')->willAnswerTo('readOperation', BnplProviderOutcome::failed('not_found', 'No.'));
        app(BnplSettlement::class)->capture($attempt, $provider, '60.000', 'cap-key');

        $this->aWhileLater();
        $this->assertFound(['operations' => 1, 'unanswered' => 1], $this->sweep());
        $this->assertSame('40.000', $attempt->refresh()->capturableRemainder(), 'so what was asked for is held a little longer');
        $this->assertFound([], $this->sweep());

        $this->aWhileLater();
        $this->assertFound(['operations' => 1, 'settled' => 1], $this->sweep());
        $this->assertSame([BnplAttemptOperation::FAILED, 'not_found'], array_values($attempt->operations()->sole()->only(['state', 'last_error_code'])));
        $this->assertSame('100.000', $attempt->refresh()->capturableRemainder());
    }

    public function test_a_no_that_was_followed_by_a_yes_is_a_yes(): void
    {
        $attempt = $this->anAuthorisedAttempt(overrides: ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1]);
        $provider = $this->aProvider()->willNotAnswer('capture')->willAnswerTo('readOperation', BnplProviderOutcome::failed('not_found', 'No.'));
        app(BnplSettlement::class)->capture($attempt, $provider, '60.000', 'cap-key');
        $this->aWhileLater();
        $this->sweep();

        $provider->willAnswerTo('readOperation', $this->done());
        $this->aWhileLater();
        $this->sweep();

        $this->assertSame(['60.000', '40.000'], [$attempt->refresh()->captured_amount, $attempt->capturableRemainder()]);
        $this->assertSame([BnplAttemptOperation::SUCCEEDED, null], array_values($attempt->operations()->sole()->only(['state', 'last_error_code'])));
    }

    public function test_an_interrupted_release_is_finished_and_so_is_one_nobody_claimed(): void
    {
        $interrupted = $this->aPaymentInFlight();
        $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($interrupted));
        $GLOBALS['myfatoorah_success_throw_after'] = 'stock_reservation';
        $this->postJson('/api/payments/bnpl/tabby/notification', ['external_identifier' => $interrupted->external_identifier])->assertOk();
        unset($GLOBALS['myfatoorah_success_throw_after']);
        $unclaimed = $this->anAuthorisedAttempt(overrides: ['payment_request_id' => $this->aPaymentRow(['success_hook' => 'myfatoorah_test_success_hook'])]);
        $this->assertSame([0, 0], [$this->ordersOf($interrupted), $this->ordersOf($unclaimed)]);

        $this->assertFound([], $this->sweep());
        $this->aWhileLater();
        $this->assertFound(['orders' => 2], $this->sweep());

        $this->assertSame([1, 1], [$this->ordersOf($interrupted), $this->ordersOf($unclaimed)]);
        $this->aWhileLater();
        $this->assertFound([], $this->sweep());
    }

    public function test_an_order_that_can_not_be_built_is_counted_until_it_is_left_to_a_person(): void
    {
        $attempt = $this->anAuthorisedAttempt(overrides: ['payment_request_id' => $this->aPaymentRow(['success_hook' => 'myfatoorah_test_success_hook'])]);
        $GLOBALS['myfatoorah_success_should_throw'] = true;

        foreach (range(1, BnplOrderRelease::MOST_RUNS) as $run) {
            $this->aWhileLater();
            $this->assertFound(['no_order' => 1, 'waiting_for_a_person' => $run === BnplOrderRelease::MOST_RUNS ? 1 : 0], $this->sweep());
        }

        $this->aWhileLater();
        $this->assertFound(['waiting_for_a_person' => 1], $this->sweep());
        $this->assertSame(BnplOrderRelease::MOST_RUNS, $attempt->refresh()->hook_attempts);
        $this->assertSame(1, BnplPaymentAttempt::query()->owedAnOrder()->count(), 'and a person finds it where it was left');
    }

    public function test_a_provider_that_answers_nothing_about_one_payment_does_not_keep_the_next_from_being_asked_about(): void
    {
        $first = $this->aPaymentInFlight(['updated_at' => now()->subHours(2)]);
        $second = $this->aPaymentInFlight(['updated_at' => now()->subHour()]);
        $provider = $this->aProvider()->willNotAnswer('read');

        $this->assertFound(['attempts' => 1, 'unanswered' => 1], $this->sweep(limit: 1));
        $provider->willAnswerTo('read', $this->theProviderAuthorised($second));
        $this->assertFound(['attempts' => 1, 'authorised' => 1, 'orders' => 1], $this->sweep(limit: 1));

        $this->assertSame([$first->provider_reference, $second->provider_reference], array_column($provider->calls, 'key'));
        $this->assertSame([0, 1], [$this->ordersOf($first), $this->ordersOf($second)]);
    }

    public function test_a_payment_this_shop_can_no_longer_ask_about_does_not_keep_the_others_from_being_asked_about(): void
    {
        $unreadable = $this->aPaymentStartedAgainstTheAccountOf('KW', now()->subHours(3));
        $next = $this->aPaymentStartedAgainstTheAccountOf('BH', now()->subHours(2));
        $provider = $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($next));
        $provider->cannotSpeakThrough = ['KW'];
        $said = $this->whatIsLogged();

        $this->assertFound(['attempts' => 2, 'authorised' => 1, 'unanswered' => 1, 'orders' => 1], $this->sweep());

        $this->assertSame([0, 1], [$this->ordersOf($unreadable), $this->ordersOf($next)]);
        $this->assertContains('bnpl.an_adapter_could_not_be_made', array_column($said->getArrayCopy(), 0));
        $this->assertStringNotContainsString(ABnplProviderDouble::A_PERSONS_DETAIL, (string) json_encode($said));
        $this->assertFound([], $this->sweep(), 'and its turn is over, so the next run is not the same one again');
    }

    /** Whatever goes wrong with one row, in any of the parts of the sweep. */
    public function test_a_row_that_fails_here_is_counted_named_and_followed_by_the_next(): void
    {
        $ordered = ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1];
        foreach ([1, 2] as $ignored) {
            $attempt = $this->anAuthorisedAttempt(overrides: $ordered);
            app(BnplSettlement::class)->capture($attempt, $this->aProvider()->willNotAnswer('capture'), '60.000', 'cap-key');
        }
        $this->aProvider()->willAnswerTo('readOperation', $this->done());
        $failing = BnplAttemptOperation::query()->min('id');
        BnplAttemptOperation::updating(static function (BnplAttemptOperation $operation) use ($failing): void {
            if ($operation->getKey() === $failing) {
                throw new RuntimeException('A value of the row: ' . ABnplProviderDouble::A_PERSONS_DETAIL);
            }
        });
        $said = $this->whatIsLogged();
        $this->aWhileLater();

        $this->assertFound(['operations' => 2, 'settled' => 1, 'unanswered' => 1], $this->sweep());

        $this->assertSame(
            [$failing => BnplAttemptOperation::REQUESTED, $failing + 1 => BnplAttemptOperation::SUCCEEDED],
            BnplAttemptOperation::query()->orderBy('id')->pluck('state', 'id')->all(),
        );
        $named = array_values(array_filter($said->getArrayCopy(), static fn (array $line): bool => $line[0] === 'bnpl.the_sweep_could_not_finish_with_a_row'));
        $this->assertSame(['bnpl_attempt_operations', $failing], [$named[0][1]['table'], $named[0][1]['id']]);
        $this->assertStringNotContainsString(ABnplProviderDouble::A_PERSONS_DETAIL, (string) json_encode($said));
    }

    private function aPaymentStartedAgainstTheAccountOf(string $country, Carbon $lastHeardOf): BnplPaymentAttempt
    {
        $account = $this->anAccountWithTheProvider($country);

        return $this->anAttempt(AttemptStatus::Redirected, [
            'payment_request_id' => $this->aPaymentRow([
                'success_hook' => 'myfatoorah_test_success_hook',
                'additional_data' => json_encode([PaymentAccountBinding::KEY => ['market' => $country, 'account_id' => $account->id, 'gateway' => 'tabby']]),
            ]),
            'storefront_country' => $country,
            'updated_at' => $lastHeardOf,
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropTheAccountsWithTheProvider();
        BnplAttemptOperation::flushEventListeners();

        parent::tearDown();
    }

    /** @return ArrayObject<int, array{string, array<string, mixed>}> */
    private function whatIsLogged(): ArrayObject
    {
        $said = new ArrayObject();
        Event::listen(static fn (MessageLogged $message) => $said->append([$message->message, $message->context]));

        return $said;
    }

    public function test_a_payment_abandoned_long_ago_is_left_alone_and_a_capture_never_is(): void
    {
        $this->aPaymentInFlight(['created_at' => now()->subDays(8), 'updated_at' => now()->subDays(8)]);
        $attempt = $this->anAuthorisedAttempt(overrides: ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1]);
        $provider = $this->aProvider()->willNotAnswer('capture')->willAnswerTo('readOperation', $this->done());
        app(BnplSettlement::class)->capture($attempt, $provider, '60.000', 'cap-key');
        $this->travel(30)->days();

        $this->assertFound(['operations' => 1, 'settled' => 1], $this->sweep());
    }

    #[DataProvider('figuresOfTheOperator')]
    public function test_the_payments_asked_about_are_the_ones_the_operators_figure_lets_through(string $figure, int $withoutThem, int $withThem, int $askedAbout, string $startedAgo): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->aPaymentInFlight()->forceFill(['created_at' => now()->modify($startedAgo), 'updated_at' => now()->subMinutes(20)])->saveQuietly();
        }

        foreach ([$withoutThem => $askedAbout, $withThem => 3] as $value => $asked) {
            config(["gcc.payments.bnpl.reconciliation.$figure" => $value]);
            $provider = $this->aProvider();
            $this->sweep();
            $this->assertCount($asked, $provider->calls, "$figure $value");
            BnplPaymentAttempt::query()->update(['status' => AttemptStatus::Redirected->value, 'updated_at' => now()->subMinutes(20)]);
        }
    }

    public static function figuresOfTheOperator(): array
    {
        return [
            'as many at a time' => ['batch', 2, 5, 2, '-30 minutes'],
            'quiet for so many minutes' => ['minimum_age_minutes', 45, 10, 0, '-60 minutes'],
            'no older than so many days' => ['oldest_days', 3, 10, 0, '-5 days'],
        ];
    }

    public function test_a_promise_about_to_lapse_uncaptured_is_said_once(): void
    {
        $ordered = ['released_at' => now(), 'hook_completed_at' => now(), 'hook_attempts' => 1];
        $soon = $this->anAuthorisedAttempt(overrides: $ordered + ['expires_at' => now()->addHours(20)]);
        $this->anAuthorisedAttempt(overrides: $ordered + ['expires_at' => now()->addDays(20)]);
        $this->anAttempt(AttemptStatus::Captured, $ordered + ['expires_at' => now()->addHours(20)]);
        $warnings = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $message) use (&$warnings): void {
            if ($message->message === 'bnpl.a_promise_lapses_uncaptured_within_a_day') {
                $warnings[] = $message->context['attempt'];
            }
        });

        $this->assertFound(['lapsing' => 1], $this->sweep());
        $this->assertFound(['lapsing' => 1], $this->sweep());

        $this->assertSame([$soon->external_identifier], $warnings);
    }

    public function test_the_command_says_what_it_found_and_that_an_order_is_missing(): void
    {
        $this->anAuthorisedAttempt(overrides: ['payment_request_id' => $this->aPaymentRow(['success_hook' => 'no_such_hook'])]);
        $this->aWhileLater();

        $this->artisan('payments:reconcile-bnpl')
            ->expectsTable(array_keys(self::NOTHING_FOUND), [array_values(array_replace(self::NOTHING_FOUND, ['no_order' => 1]))])
            ->expectsOutputToContain('1 paid payment(s) still have no order')
            ->assertSuccessful();
    }

    public function test_with_the_mode_off_it_is_not_scheduled_and_asks_reads_and_writes_nothing(): void
    {
        $attempt = $this->aPaymentInFlight();
        $provider = $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($attempt));
        $this->aWhileLater();
        $this->assertContains('payments:reconcile-bnpl', $this->scheduledCommands());

        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });

        $this->assertNotContains('payments:reconcile-bnpl', $this->scheduledCommands());
        $this->artisan('payments:reconcile-bnpl')->expectsOutputToContain('switched off')->assertSuccessful();
        $this->assertFound([], $this->sweep());

        $this->assertSame([0, []], [$queries, $provider->calls]);
        $this->assertSame(AttemptStatus::Redirected, $attempt->refresh()->statusEnum());
    }

    /** @return list<string> */
    private function scheduledCommands(): array
    {
        $schedule = new Schedule();
        ScheduleDefinition::define($schedule);

        return array_map(
            static fn (ScheduledEvent $event): string => trim((string) preg_replace("/^.*artisan'?\\s+/", '', (string) $event->command)),
            $schedule->events(),
        );
    }
}
