<?php

namespace Tests\Feature\MyFatoorah;

use App\Enums\MyFatoorah\AttemptStatus;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\MyFatoorah\Money;
use App\Services\MyFatoorah\PaymentInitiationService;
use App\Services\MyFatoorah\PaymentVerificationService;
use App\Services\MyFatoorah\RefundMoney;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\ThreeDecimalGateways;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsPaymentRequestsTable;

/**
 * The MyFatoorah invoice, its stored snapshot and the check that reads it back, in the smallest coin the currency has (owner register 21).
 *
 * `AThreeDecimalPaymentIsTruncatedWhenItStartsTest` is the REPRODUCER and still measures the shipped state. This is the fix, behind
 * `gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit`, which ships OFF: nothing here changes any shipped behaviour, and every
 * case that turns the row on says so in its first line.
 *
 * **The two defects, both measured in that reproducer before this existed.** For KWD, BHD and OMR, 1,000 fils or baisa make one unit:
 *
 *  - the invoice was created with `round($amount, 2)`, so a basket of 10.234 KWD was charged 10.230 -- four fils per basket uncollected;
 *  - the acceptance check converted both sides to whole halalas, a tolerance of FIVE FILS either way, so a gateway reporting 10.229 for an
 *    expected 10.234 read as EXACT and the order was released as fully paid.
 *
 * **Why ONE switch covers both, which is the case this file exists to make.** Widening only the check turns the truncation into a fault:
 * an `expected_amount` of 10.23 against a `payment_requests` row of 10.234 is a drift of four fils at three places, so
 * `amountDriftedFromRequest` refuses the payment with *"the payment needs a refund or a deliberate decision"* -- every dinar payment,
 * every time. {@see test_widening_only_the_check_would_have_refused_every_dinar_payment} drives exactly that state and shows the refusal,
 * so the claim is a measurement rather than an argument.
 *
 * **One switch per DECISION, though, and the three are kept apart on purpose.** What a customer is charged on the gateways that are sent a
 * count of coins ({@see CurrencyMinorUnit}), what a refund may be paid back at ({@see RefundMoney}) and what is accepted as settled here
 * are three decisions and three rows. Turning any one on must move neither of the others; the refund class has asserted that in one
 * direction since it went in, and the last section here asserts it in the other two.
 *
 * Nothing here reaches a production gateway: every HTTP call is faked, and the amounts are the ones the fake was handed.
 */
class TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest extends MyFatoorahTestCase
{
    use BuildsPaymentRequestsTable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureGateway();
        $this->dinarIsTheGatewaysCurrency();
    }

    /** The row's shipped value, read rather than assumed, because every case below is a departure from it. */
    public function test_the_switch_ships_off(): void
    {
        self::assertFalse((bool) config(Money::SWITCH));
        self::assertSame(Money::TWO_PLACES, Money::places('KWD'));
    }

    private function theCurrencysOwnCoin(): void
    {
        config([Money::SWITCH => true]);
    }

    // ---- 1. the invoice ---------------------------------------------------------------------------------------------------------------

    /**
     * The headline: 10.234 dinars owed, 10.234 asked for.
     *
     * Read off the body that left the server, not off a helper, because the figure the gateway is told is the only thing that decides what
     * the customer pays.
     */
    public function test_a_dinar_invoice_is_created_for_the_whole_amount(): void
    {
        $this->theCurrencysOwnCoin();
        $this->fakePaymentCreated();

        $result = app(PaymentInitiationService::class)->start(
            PaymentRequest::find($this->makePaymentRequest(['payment_amount' => '10.234', 'currency_code' => 'KWD'])),
        );

        self::assertTrue($result['ok']);
        self::assertSame(10.234, $this->theLastCreatePaymentBody()['Order']['Amount'], 'the four fils are charged');
        self::assertSame('10.234', (string) $result['attempt']->expected_amount, 'and the snapshot records what was charged');
    }

    public function test_the_bahraini_dinar_and_the_omani_rial_follow_their_own_coin_too(): void
    {
        $this->theCurrencysOwnCoin();

        foreach (['BHD' => '10.234', 'OMR' => '7.555'] as $currency => $amount) {
            $this->dinarIsTheGatewaysCurrency($currency);
            $this->fakePaymentCreated();

            $result = app(PaymentInitiationService::class)->start(
                PaymentRequest::find($this->makePaymentRequest(['payment_amount' => $amount, 'currency_code' => $currency])),
            );

            self::assertTrue($result['ok'], "the gateway accepted the {$currency} payment");
            self::assertSame((float) $amount, $this->theLastCreatePaymentBody()['Order']['Amount'], "{$currency} keeps its third decimal");
        }
    }

    /**
     * The riyal does not move, in either switch state, and this is the Saudi guarantee.
     *
     * It is not a coincidence that it holds: SAR has two places, so `Money::minorUnits()` takes the same branch for it whatever the row
     * says. Asserted in both states all the same, because "the same branch" is a claim about the code and this is the measurement.
     */
    public function test_a_riyal_invoice_is_the_same_figure_in_both_states(): void
    {
        foreach ([false, true] as $switch) {
            config([Money::SWITCH => $switch]);
            $this->dinarIsTheGatewaysCurrency('SAR');
            $this->fakePaymentCreated();

            app(PaymentInitiationService::class)->start(
                PaymentRequest::find($this->makePaymentRequest(['payment_amount' => '150.00', 'currency_code' => 'SAR'])),
            );

            self::assertSame(150.0, $this->theLastCreatePaymentBody()['Order']['Amount'], 'the riyal is unmoved');
            self::assertSame('SAR', $this->theLastCreatePaymentBody()['Order']['Currency']);
        }
    }

    // ---- 2. the acceptance check -------------------------------------------------------------------------------------------------------

    /** A payment for the whole amount is released, which is the case that must not regress into a false mismatch. */
    public function test_a_dinar_payment_for_the_whole_amount_is_released(): void
    {
        $this->theCurrencysOwnCoin();
        $attempt = $this->aDinarAttemptAwaitingVerification();

        Http::fake(['*/v3/payments/*' => Http::response(
            $this->paymentDetails($attempt->external_identifier, amount: '10.234', currency: 'KWD'),
        )]);

        $verified = app(PaymentVerificationService::class)->verify($attempt, 'PAY-1');

        self::assertSame(AttemptStatus::Paid, $verified['status']);
        self::assertSame('KWD', $attempt->refresh()->captured_currency);
    }

    /**
     * THE CASE THAT USED TO LOSE MONEY: the gateway says paid, five fils short, and the check could not see it.
     *
     * Both states are driven in one case on purpose. With the row off the same payment is RELEASED -- which is the defect, still there and
     * still shipped -- and with it on the same payment is flagged. A case that only asserted the flag could not tell a working switch from
     * a test that would pass either way.
     */
    public function test_a_dinar_payment_five_fils_short_is_released_today_and_flagged_once_the_row_is_on(): void
    {
        foreach ([false => AttemptStatus::Paid, true => AttemptStatus::Mismatch] as $switch => $expected) {
            config([Money::SWITCH => (bool) $switch]);
            $attempt = $this->aDinarAttemptAwaitingVerification('pk-short-' . (int) $switch);

            Http::fake(['*/v3/payments/*' => Http::response(
                $this->paymentDetails($attempt->external_identifier, amount: '10.229', currency: 'KWD'),
            )]);

            $verified = app(PaymentVerificationService::class)->verify($attempt, 'PAY-1');

            self::assertSame(
                $expected,
                $verified['status'],
                $switch
                    ? 'five fils short of 10.234 is not 10.234'
                    : 'the shipped state: 1023 halalas either way, so the order is released as fully paid',
            );
        }
    }

    /**
     * The mismatch an operator reads names both figures to the fils, because a message that printed 10.23 twice explained nothing.
     *
     * And the RECORD of what the gateway took keeps its third decimal: `mismatch()` wrote `captured_amount` through a hardcoded
     * `number_format($amount, 2)`, so the one row that says what was actually captured would have stored a dinar five fils short.
     */
    public function test_the_mismatch_message_and_the_recorded_capture_keep_the_third_decimal(): void
    {
        $this->theCurrencysOwnCoin();
        $attempt = $this->aDinarAttemptAwaitingVerification();

        Http::fake(['*/v3/payments/*' => Http::response(
            $this->paymentDetails($attempt->external_identifier, amount: '10.229', currency: 'KWD'),
        )]);

        app(PaymentVerificationService::class)->verify($attempt, 'PAY-1');
        $message = (string) $attempt->refresh()->last_error_message;

        self::assertStringContainsString('10.229', $message);
        self::assertStringContainsString('10.234', $message);
        self::assertSame('10.229', (string) $attempt->captured_amount, 'what the gateway took, to the fils');
        self::assertSame(
            '10.229',
            (string) $attempt->getRawOriginal('captured_amount'),
            'and in the column, not only through the cast -- a truncating write cannot be undone by a widened read',
        );
    }

    // ---- 3. why both halves move together ----------------------------------------------------------------------------------------------

    /** An order the invoice matches to the fils is not reported as having drifted, which is the whole-amount path end to end. */
    public function test_no_drift_is_reported_for_an_order_the_invoice_matches(): void
    {
        $this->theCurrencysOwnCoin();
        $attempt = $this->aDinarAttemptAwaitingVerification();

        Http::fake(['*/v3/payments/*' => Http::response(
            $this->paymentDetails($attempt->external_identifier, amount: '10.234', currency: 'KWD'),
        )]);

        $verified = app(PaymentVerificationService::class)->verify($attempt, 'PAY-1');

        self::assertSame(AttemptStatus::Paid, $verified['status']);
        self::assertNull($attempt->refresh()->last_error_code, 'nothing drifted');
    }

    /**
     * The state this change was deliberately NOT allowed to ship in: a widened check over an invoice still created short.
     *
     * The attempt here holds `10.23`, which is exactly what `PaymentInitiationService` stored before {@see Money::asStored()} existed, and
     * the order owes 10.234. Four fils apart at three places, so the check refuses a payment that the gateway took correctly against the
     * figure it was given. This is why the invoice and the check read one row.
     */
    public function test_widening_only_the_check_would_have_refused_every_dinar_payment(): void
    {
        $this->theCurrencysOwnCoin();
        $attempt = $this->aDinarAttemptAwaitingVerification(expectedAmount: '10.23');

        Http::fake(['*/v3/payments/*' => Http::response(
            $this->paymentDetails($attempt->external_identifier, amount: '10.23', currency: 'KWD'),
        )]);

        $verified = app(PaymentVerificationService::class)->verify($attempt, 'PAY-1');

        self::assertSame(AttemptStatus::Mismatch, $verified['status']);
        self::assertSame('request_amount_changed', $attempt->refresh()->last_error_code);
        self::assertStringContainsString(
            'needs a refund or a deliberate decision',
            (string) $attempt->last_error_message,
            'the operator sentence every dinar payment would have earned',
        );
    }

    /** And with the row off that same pair settles, because both sides round to 10.23 -- the four fils nobody can see. */
    public function test_the_same_pair_settles_while_the_row_is_off(): void
    {
        $attempt = $this->aDinarAttemptAwaitingVerification(expectedAmount: '10.23');

        Http::fake(['*/v3/payments/*' => Http::response(
            $this->paymentDetails($attempt->external_identifier, amount: '10.23', currency: 'KWD'),
        )]);

        self::assertSame(AttemptStatus::Paid, app(PaymentVerificationService::class)->verify($attempt, 'PAY-1')['status']);
    }

    /** An attempt whose amount differs by one fils is not reused, so a basket edited by a fils starts a new invoice. */
    public function test_an_attempt_one_fils_out_is_not_reused(): void
    {
        $this->theCurrencysOwnCoin();
        $this->fakePaymentCreated();
        $request = PaymentRequest::find($this->makePaymentRequest(['payment_amount' => '10.234', 'currency_code' => 'KWD']));

        MyFatoorahPaymentAttempt::create([
            'payment_request_id' => (string) $request->id,
            'attempt_number' => 1,
            'external_identifier' => 'pk-reuse-1',
            'expected_amount' => '10.233',
            'expected_currency' => 'KWD',
            'status' => AttemptStatus::Redirected->value,
            'payment_url' => 'https://portal.myfatoorah.com/pay/old',
            'live_slot' => 1,
            'mode' => 'test',
        ]);

        $result = app(PaymentInitiationService::class)->start($request);

        self::assertTrue($result['ok']);
        self::assertSame(2, (int) $result['attempt']->attempt_number, 'a fils is a different amount, so a new invoice was created');
        self::assertSame(
            AttemptStatus::Cancelled->value,
            (string) MyFatoorahPaymentAttempt::where('external_identifier', 'pk-reuse-1')->value('status'),
            'and the old invoice is abandoned rather than left able to settle against this order',
        );
    }

    // ---- 4. one switch per decision ---------------------------------------------------------------------------------------------------

    /** This row does not move a refund. The mirror of the promise `ARefundIsExactInTheCurrencysMinorUnitTest` has held since D2-10. */
    public function test_the_refund_scale_is_untouched_by_this_row(): void
    {
        $this->theCurrencysOwnCoin();

        self::assertFalse((bool) config(RefundMoney::EXACT_MINOR_UNIT_SWITCH), 'the refund row is its own and still off');
        self::assertSame(RefundMoney::TWO_PLACES, RefundMoney::places('KWD'));
        self::assertSame('10.23', RefundMoney::asked('10.234', 'KWD')->toStorage(), 'a refund is still rounded to two decimals');
    }

    /** Nor the amount any other gateway is charged, which is a different approval with a different blast radius. */
    public function test_the_outbound_count_of_coins_is_untouched_by_this_row(): void
    {
        $this->theCurrencysOwnCoin();

        self::assertFalse((bool) config(CurrencyMinorUnit::SWITCH), 'the shared count-of-coins row is its own and still off');
        self::assertSame(CurrencyMinorUnit::AS_IT_ALWAYS_WAS, CurrencyMinorUnit::inOneUnitOf('KWD'));
        self::assertSame(1023.0, CurrencyMinorUnit::of('10.234', 'KWD'), 'still a tenth, for the gateways that row governs');
    }

    /**
     * And the gate that lets a dinar reach a gateway at all asks THIS row for THIS gateway.
     *
     * Four states, because the point is the conjunction: the list alone is not enough, the row alone is not enough, both together are, and
     * a gateway sent a count of coins is still judged by the row that governs counts of coins.
     */
    public function test_the_three_decimal_gate_asks_this_row_for_this_gateway(): void
    {
        $gate = app(ThreeDecimalGateways::class);

        self::assertFalse($gate->mayBeHandedAnAmountIn(gateway: 'fatoorah', currencyCode: 'KWD'), 'the shipped list is empty');

        config([ThreeDecimalGateways::SETTING => ['fatoorah']]);
        self::assertFalse(
            $gate->mayBeHandedAnAmountIn(gateway: 'fatoorah', currencyCode: 'KWD'),
            'verified, but its arithmetic is still counting the dinar in hundredths',
        );

        $this->theCurrencysOwnCoin();
        self::assertTrue($gate->mayBeHandedAnAmountIn(gateway: 'fatoorah', currencyCode: 'KWD'), 'verified AND counting in fils');

        config([ThreeDecimalGateways::SETTING => ['paymob_accept']]);
        self::assertFalse(
            $gate->mayBeHandedAnAmountIn(gateway: 'paymob_accept', currencyCode: 'KWD'),
            'this row says nothing about a gateway sent a count of coins, and that row is off',
        );

        self::assertTrue(
            $gate->mayBeHandedAnAmountIn(gateway: 'paymob_accept', currencyCode: 'SAR'),
            'and a two-place currency is never gated by any of this',
        );
    }

    // ---- the world --------------------------------------------------------------------------------------------------------------------

    private function aDinarAttemptAwaitingVerification(
        string $externalIdentifier = 'pk-fils-1',
        string $expectedAmount = '10.234',
    ): MyFatoorahPaymentAttempt {
        $id = $this->makePaymentRequest(['payment_amount' => '10.234', 'currency_code' => 'KWD']);

        self::assertSame(
            '10.234',
            number_format((float) DB::table('payment_requests')->where('id', $id)->value('payment_amount'), 3, '.', ''),
            'the order owes a dinar amount with a third decimal, which is the premise of every case here',
        );

        return MyFatoorahPaymentAttempt::create([
            'payment_request_id' => $id,
            'attempt_number' => 1,
            'external_identifier' => $externalIdentifier,
            'expected_amount' => $expectedAmount,
            'expected_currency' => 'KWD',
            'status' => AttemptStatus::Redirected->value,
            'mode' => 'test',
            'invoice_id' => 'INV-1',
        ]);
    }
}
