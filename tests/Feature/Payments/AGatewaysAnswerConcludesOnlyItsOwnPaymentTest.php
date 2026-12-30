<?php

namespace Tests\Feature\Payments;

use App\Events\AddFundToWalletEvent;
use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\GatewayTransactionState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/** The failure hook of the payments of this test: it counts, because what matters here is whether it ran at all. */
function theFailureHookOfThisTest(PaymentRequest $payment): void
{
    AGatewaysAnswerConcludesOnlyItsOwnPaymentTest::$failed[] = $payment->id;
}

/**
 * What a gateway answered about a transaction settles the payment it is about, once, and nothing else (D2-11).
 *
 * The gateway's answer is given here as it reaches the shop's own code -- paid, refused or unknown, with the gateway's reference, the amount
 * and the currency it took and the payment it names -- because that is the part every gateway shares. Whether a particular gateway's answer
 * is read into that shape is each gateway's own test. A wallet top-up is the payment, because what follows it is one number to read.
 */
class AGatewaysAnswerConcludesOnlyItsOwnPaymentTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    private const OPENING_BALANCE = 10.0;

    private const GATEWAY = 'paytabs';

    /** @var list<string> */
    public static array $failed = [];

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        self::$failed = [];
        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheConfirmationRegister();
        Schema::dropIfExists('payment_follow_ups');
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
        $this->customer = $this->aCustomer(balance: self::OPENING_BALANCE);
        Event::fake([AddFundToWalletEvent::class]);
    }

    public function test_a_paid_answer_about_this_payment_settles_it_and_runs_what_follows_once(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $this->conclude($payment, $this->paid(reference: 'T-1', amount: 100, about: $payment)));

        $this->assertSame(1, (int) $payment->is_paid, 'the payment handed in is the one the page is built from, so it must be re-read');
        $this->assertSame('T-1', $payment->transaction_id);
        $this->assertSame(self::OPENING_BALANCE + 100, $this->walletBalanceOf($this->customer));
        $this->assertSame([], self::$failed);
    }

    public function test_the_same_answer_delivered_again_is_still_true_and_changes_nothing(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);
        $answer = $this->paid(reference: 'T-1', amount: 100, about: $payment);

        $this->conclude($payment, $answer);
        $again = $this->conclude(PaymentRequest::findOrFail($payment->id), $answer);

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $again);
        $this->assertSame(self::OPENING_BALANCE + 100, $this->walletBalanceOf($this->customer));
        $this->assertSame(1, DB::table('wallet_transactions')->count());
    }

    public function test_an_answer_that_names_another_payment_neither_settles_this_one_nor_fails_it(): void
    {
        $this->theShopIsTold('gateway.confirmation_names_another_payment');
        $payment = $this->aWaitingTopUp(amount: 100);
        $another = $this->aWaitingTopUp(amount: 100);

        $this->assertSame(ConcludesAGatewayReturn::FAIL, $this->conclude($payment, $this->paid(reference: 'T-1', amount: 100, about: $another)));
        $this->assertNothingHappenedTo($payment);
        $this->assertNothingHappenedTo($another);
    }

    public function test_a_refusal_that_names_another_payment_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);
        $another = $this->aWaitingTopUp(amount: 100);

        $this->conclude($payment, GatewayTransactionState::refused(reference: 'T-1', merchantReference: $another->id));

        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{string}> the reference a payment started before its id was sent to the gateway comes back with */
    public static function aReferenceThatIsNoPaymentOfOurs(): array
    {
        return ['none' => [''], 'the second it was started in' => ['1766390400'], 'a random word' => ['REF1766390400RANDOM']];
    }

    #[DataProvider('aReferenceThatIsNoPaymentOfOurs')]
    public function test_a_payment_started_before_its_id_was_sent_still_settles_on_its_amount_and_currency(string $reference): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $this->conclude($payment, GatewayTransactionState::paid(reference: 'T-1', minorUnits: 10000, currency: 'SAR', merchantReference: $reference)));
        $this->assertSame(self::OPENING_BALANCE + 100, $this->walletBalanceOf($this->customer));
    }

    /** @return array<string, array{mixed, string}> what the gateway says it took for a payment of 100.00 riyals */
    public static function somethingOtherThanThePayment(): array
    {
        return [
            'less' => [9999, 'SAR'],
            'more' => [10001, 'SAR'],
            'nothing' => [0, 'SAR'],
            'no amount at all' => [null, 'SAR'],
            'another currency' => [10000, 'AED'],
            'no currency' => [10000, ''],
        ];
    }

    #[DataProvider('somethingOtherThanThePayment')]
    public function test_an_answer_of_another_amount_or_currency_settles_nothing(mixed $minorUnits, string $currency): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);

        $page = $this->conclude($payment, GatewayTransactionState::paid(reference: 'T-1', minorUnits: $minorUnits, currency: $currency, merchantReference: $payment->id));

        $this->assertSame(ConcludesAGatewayReturn::FAIL, $page);
        $this->assertNothingHappenedTo($payment);
    }

    public function test_one_transaction_settles_one_payment_and_no_second_one_of_the_same_amount(): void
    {
        $first = $this->aWaitingTopUp(amount: 100);
        $second = $this->aWaitingTopUp(amount: 100);

        $this->conclude($first, $this->paid(reference: 'T-1', amount: 100));

        $this->assertSame(ConcludesAGatewayReturn::FAIL, $this->conclude($second, $this->paid(reference: 'T-1', amount: 100)));
        $this->assertNothingHappenedTo($second);
        $this->assertSame(self::OPENING_BALANCE + 100, $this->walletBalanceOf($this->customer));
    }

    /** A transaction from before the register was asked is not in it; it is on the payment it settled, and that is read as well. */
    public function test_a_transaction_that_settled_a_payment_before_there_was_a_register_settles_no_second_one(): void
    {
        Schema::drop(GatewayConfirmations::TABLE);
        $this->theShopIsTold('gateway.confirmation_presented_again');
        $settled = $this->aWaitingTopUp(amount: 100);
        DB::table('payment_requests')->where('id', $settled->id)->update(['is_paid' => 1, 'transaction_id' => 'T-1']);
        $waiting = $this->aWaitingTopUp(amount: 100);

        $this->assertSame(ConcludesAGatewayReturn::FAIL, $this->conclude($waiting, $this->paid(reference: 'T-1', amount: 100)));
        $this->assertNothingHappenedTo($waiting);
    }

    /** The customer paid, so the page says so; that they paid twice stands in the list of the administration, with both amounts and references. */
    public function test_a_second_transaction_for_a_settled_payment_is_listed_once_and_credits_nothing(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);
        $this->conclude($payment, $this->paid(reference: 'T-1', amount: 100, about: $payment));

        foreach ([1, 2] as $delivery) {
            $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $this->conclude($payment, $this->paid(reference: 'T-2', amount: 90, about: $payment)), "delivery {$delivery}");
        }

        $case = PaymentFollowUp::query()->openCases()->sole();
        $this->assertSame([PaymentFollowUp::TWICE, 100.0, 'T-2', 90.0, 'SAR'], [$case->state, $case->paid_amount, $case->second_reference, $case->second_amount, $case->second_currency]);
        app(FollowsUpPayments::class)->run();
        $this->assertTrue($case->refresh()->isOpen(), 'only a person closes it');

        $this->assertSame('T-1', DB::table('payment_requests')->where('id', $payment->id)->value('transaction_id'));
        $this->assertSame(self::OPENING_BALANCE + 100, $this->walletBalanceOf($this->customer));
    }

    public function test_a_refusal_runs_the_failure_hook_of_a_payment_that_is_still_waiting(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);

        $this->assertSame(ConcludesAGatewayReturn::FAIL, $this->conclude($payment, GatewayTransactionState::refused(reference: 'T-1', merchantReference: $payment->id)));

        $this->assertSame([$payment->id], self::$failed);
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $payment->id)->value('is_paid'));
    }

    public function test_a_refusal_does_not_fail_a_payment_that_is_settled(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);
        $this->conclude($payment, $this->paid(reference: 'T-1', amount: 100, about: $payment));

        $page = $this->conclude($payment, GatewayTransactionState::refused(reference: 'T-0', merchantReference: $payment->id));

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $page, 'the customer is told what is true of the payment, and it is paid');
        $this->assertSame([], self::$failed);
        $this->assertSame(1, (int) DB::table('payment_requests')->where('id', $payment->id)->value('is_paid'));
    }

    public function test_an_unknown_outcome_settles_nothing_and_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);

        $this->assertSame(ConcludesAGatewayReturn::FAIL, $this->conclude($payment, GatewayTransactionState::unknown()));
        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{GatewayTransactionState, string, array<string, mixed>}> the answer, how loud the line is, and what it says */
    public static function anOutcomeNobodyKnows(): array
    {
        return [
            'no answer' => [GatewayTransactionState::unknown(), 'warning', ['reference' => '', 'said' => '', 'says_taken' => false]],
            'an answer that is neither a yes nor a no' => [
                GatewayTransactionState::unknown(reference: 'T-1', said: 'pending'),
                'warning',
                ['reference' => 'T-1', 'said' => 'pending', 'says_taken' => false],
            ],
            'a yes nobody can tell the payment from' => [
                GatewayTransactionState::unknown(reference: 'T-1', said: 'paid', saysTaken: true),
                'critical',
                ['reference' => 'T-1', 'said' => 'paid', 'says_taken' => true],
            ],
        ];
    }

    /** Many gateways tell this shop once. Whoever finds out what became of the payment starts from a line that says which one it is. */
    #[DataProvider('anOutcomeNobodyKnows')]
    public function test_an_unknown_outcome_is_written_down_with_the_payment_it_leaves_open(
        GatewayTransactionState $answer,
        string $level,
        array $says,
    ): void {
        $payment = $this->aWaitingTopUp(amount: 100);
        Log::shouldReceive($level)->once()->with('gateway.outcome_not_known', ['gateway' => self::GATEWAY, 'payment' => $payment->id] + $says);

        $this->assertSame(ConcludesAGatewayReturn::FAIL, $this->conclude($payment, $answer));

        $this->assertNothingHappenedTo($payment);
    }

    /** The answer is not known and the payment is: another delivery of the same news settled it while this one was asking. */
    public function test_an_unknown_outcome_does_not_put_a_settled_payment_in_doubt(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);
        $asThisReturnReadIt = PaymentRequest::findOrFail($payment->id);
        $this->conclude($payment, $this->paid(reference: 'T-1', amount: 100, about: $payment));

        $this->assertSame(ConcludesAGatewayReturn::SUCCESS, $this->conclude($asThisReturnReadIt, GatewayTransactionState::unknown()));

        $this->assertSame(self::OPENING_BALANCE + 100, $this->walletBalanceOf($this->customer));
        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'and nothing runs a second time');
        $this->assertSame([], self::$failed);
    }

    public function test_a_payment_of_another_gateway_is_not_settled_by_this_one(): void
    {
        $payment = $this->aWaitingTopUp(amount: 100);
        DB::table('payment_requests')->where('id', $payment->id)->update(['payment_method' => 'paypal']);

        $this->assertSame(ConcludesAGatewayReturn::FAIL, $this->conclude($payment, $this->paid(reference: 'T-1', amount: 100, about: $payment)));
        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{bool, string, float}> the switch, the currency, and what a gateway handed a decimal is asked for on 10.234 */
    public static function whatAGatewayIsAskedFor(): array
    {
        return [
            'dinars, as it ships' => [false, 'KWD', 10.23],
            'dinars, counted in fils' => [true, 'KWD', 10.234],
            'riyals, as it ships' => [false, 'SAR', 10.23],
            'riyals, whatever the switch says' => [true, 'SAR', 10.23],
        ];
    }

    /** The amount asked for is the count of coins the confirmation is checked against, written in whole units. */
    #[DataProvider('whatAGatewayIsAskedFor')]
    public function test_what_a_gateway_is_asked_for_is_what_its_confirmation_is_checked_against(bool $exact, string $currency, float $asked): void
    {
        config([CurrencyMinorUnit::SWITCH => $exact]);

        $this->assertSame($asked, CurrencyMinorUnit::inWholeUnits(amount: '10.23400000000000000000', currencyCode: $currency));
        $this->assertEqualsWithDelta(
            (float) CurrencyMinorUnit::of(amount: '10.234', currencyCode: $currency),
            CurrencyMinorUnit::inWholeUnits(amount: '10.234', currencyCode: $currency) * CurrencyMinorUnit::inOneUnitOf($currency),
            0.000001,
        );
    }

    /** @return array<string, array{string}> amounts whose second decimal is a matter of rounding, as an unrounded database column holds them */
    public static function anUnroundedAmount(): array
    {
        return ['a half coin' => ['10.005'], 'below a half' => ['0.614999999999'], 'a third' => ['33.33333333333333333333'], 'a large one' => ['98765.43500000000000000000'], 'a whole' => ['120.00000000000000000000']];
    }

    /** As it ships, the figure is the one these gateways have always been handed: `round($amount, 2)`. */
    #[DataProvider('anUnroundedAmount')]
    public function test_as_it_ships_a_gateway_is_asked_for_the_figure_it_was_always_asked_for(string $amount): void
    {
        $this->assertSame(round((float) $amount, 2), CurrencyMinorUnit::inWholeUnits(amount: $amount, currencyCode: 'SAR'));
    }

    private function conclude(PaymentRequest $payment, GatewayTransactionState $answer): string
    {
        return app(ConcludesAGatewayReturn::class)->pageFor(gateway: self::GATEWAY, payment: $payment, state: $answer);
    }

    private function paid(string $reference, float $amount, ?PaymentRequest $about = null): GatewayTransactionState
    {
        return GatewayTransactionState::paid(reference: $reference, minorUnits: (int) round($amount * 100), currency: 'SAR', merchantReference: $about?->id);
    }

    private function aWaitingTopUp(float $amount): PaymentRequest
    {
        $payment = $this->aPaidTopUp(customer: $this->customer, amount: $amount);
        DB::table('payment_requests')->where('id', $payment->id)->update(['is_paid' => 0, 'payment_method' => self::GATEWAY, 'failure_hook' => __NAMESPACE__ . '\theFailureHookOfThisTest']);

        return $payment->refresh();
    }

    private function assertNothingHappenedTo(PaymentRequest $payment): void
    {
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $payment->id)->value('is_paid'), 'a payment nobody paid must not be settled');
        $this->assertNotContains($payment->id, self::$failed, 'and nobody said it failed');
    }

    private function theShopIsTold(string $line): void
    {
        Log::shouldReceive('critical')->once()->withArgs(static fn (string $message): bool => $message === $line);
        Log::shouldReceive('warning', 'info', 'error', 'debug')->zeroOrMoreTimes();
    }
}
