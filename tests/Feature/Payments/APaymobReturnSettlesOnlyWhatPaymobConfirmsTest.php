<?php

namespace Tests\Feature\Payments;

use App\Services\Analytics\Analytics;
use App\Services\Payments\GatewayConfirmations;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\Support\KeepsOrderDebugLogClean;

/**
 * D2-11: 'a return is accepted only after the provider confirms it and amount, currency and reference match the stored payment', for the payment this
 * shop takes every day: a Saudi order, paid through the one platform-wide Paymob settings row, with no company account on it.
 *
 * The order is started on the website, the customer is sent to Paymob by the pay page, and the return is a GET of the address Paymob sends browsers to,
 * signed with the platform's own secret. So the payment row, the reference Paymob holds and the session are what production writes, and Paymob is
 * replaced at the wire and nowhere nearer: it answers about a transaction of its own, and it answers about a reference of ours.
 *
 * What is asserted each time is the payment row, the orders and what they are made of, and the page the customer is sent to. Where nothing is settled,
 * the same return is opened again once Paymob does confirm it, because an answer that settles nothing must not have used up what the order needs.
 */
class APaymobReturnSettlesOnlyWhatPaymobConfirmsTest extends PaymentCurrencyTestCase
{
    use BuildsCompanyGatewayAccounts;
    use DrivesTheWebsitesPaymentPage;
    use KeepsOrderDebugLogClean;

    /** The secret of the platform settings row, which is what a payment of no company account is signed with. */
    private const PLATFORM_HMAC = 'the-platform-signing-secret';

    private const TRANSACTION = '4455667';

    private const ANOTHER_TRANSACTION = '4455668';

    /** What Paymob answers about its own transaction: a body, a status it refuses to answer with, or null for a connection that is refused. */
    private array|int|null $aboutTheTransaction = null;

    /** What it answers about a reference of ours, in the same three shapes. Out of the box it knows no transaction of it. */
    private array|int|null $aboutOurReference = 404;

    private MockInterface $analytics;

    /** @var array<string, array<string, mixed>> what was logged, by message */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->aSingleCurrencyStore();
        $this->theGatewaysThePlatformOffers([self::PAYMOB]);
        $this->thePlatformPaymobRow(hmac: self::PLATFORM_HMAC);
        $this->installTheConfirmationRegister();
        $this->rememberOrderDebugLog();
        config(['gcc.storefronts.payment_accounts.inquiry.paymob_host' => 'https://ksa.paymob.com']);

        $this->analytics = $this->spy(Analytics::class);
        Event::listen(MessageLogged::class, function (MessageLogged $line): void {
            $this->logged[$line->message] = $line->context;
        });
        $this->paymobIsAtTheOtherEnd();
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    // ---------------------------------------------------------------- confirmed

    public function test_a_return_paymob_confirms_settles_the_payment_once(): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaidFor($payment);

        $first = $this->openTheReturn();

        $order = $this->assertSettledIntoOneOrder($payment);
        $this->assertToldItIsPaid($first, orders: [$order]);
        $this->assertSame(['GET /api/acceptance/transactions/' . self::TRANSACTION], $this->whatPaymobWasAsked(), 'an answer that names the payment is enough');

        $settled = $this->whatTheShopHolds();
        $again = $this->openTheReturn();

        $this->assertToldItIsPaid($again, orders: [$order]);
        $this->assertSame($settled, $this->whatTheShopHolds(), 'opening the return again moved something');
        $this->assertFailedAttemptsRecorded(0);
    }

    // ---------------------------------------------------------------- not confirmed

    /** @return array<string, array{array<string, mixed>|int|null, int}> what Paymob answers, and how many failed attempts are then recorded */
    public static function answersThatConfirmNothing(): array
    {
        $transaction = ['id' => self::TRANSACTION, 'pending' => false, 'amount_cents' => 10000, 'currency' => 'SAR'];

        return [
            'the connection is refused' => [null, 0],
            'an answer of 500' => [500, 0],
            'an answer of 404' => [404, 0],
            'an answer that says nothing of the outcome' => [['detail' => 'Not found.'], 0],
            'a transaction that was not paid' => [['success' => false] + $transaction, 1],
        ];
    }

    /** @param array<string, mixed>|int|null $answer */
    #[DataProvider('answersThatConfirmNothing')]
    public function test_a_return_paymob_does_not_confirm_settles_nothing_and_uses_nothing_up(array|int|null $answer, int $failedAttempts): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = is_array($answer) ? $answer + ['order' => ['merchant_order_id' => $payment]] : $answer;
        $before = $this->whatTheShopHolds();

        $answered = $this->openTheReturn();

        $this->assertToldItIsNotPaid($answered);
        $this->assertSame($before, $this->whatTheShopHolds(), 'a return Paymob did not confirm moved something');
        $this->assertNull(DB::table('payment_requests')->where('id', $payment)->value('transaction_id'));
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertFailedAttemptsRecorded($failedAttempts);

        $this->aboutTheTransaction = $this->paymobSaysPaidFor($payment);
        $confirmed = $this->openTheReturn();

        $this->assertToldItIsPaid($confirmed, orders: [$this->assertSettledIntoOneOrder($payment)]);
    }

    /** @return array<string, array{array<string, mixed>}> what Paymob says of a transaction whose money is on its way and not taken */
    public static function anOutcomeThatIsStillOpen(): array
    {
        return [
            'still pending' => [['pending' => true]],
            'still pending, and not a success yet' => [['pending' => true, 'success' => false]],
            'authorised, and not captured' => [['is_auth' => true, 'is_capture' => false]],
        ];
    }

    /**
     * The money may still be taken, so a customer who is told "failed" would pay a second time for one order. Said for an answer that names the payment
     * and for one that names none; what the sweep hears settles nothing either, until Paymob has concluded.
     *
     * @param array<string, mixed> $open
     */
    #[DataProvider('anOutcomeThatIsStillOpen')]
    public function test_a_payment_paymob_has_not_concluded_is_told_to_be_checked_and_not_to_have_failed(array $open): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $before = $this->whatTheShopHolds();

        foreach ([$this->paymobSaysPaidFor($payment), $this->paymobSaysPaid()] as $answer) {
            $this->aboutTheTransaction = $this->aboutOurReference = $open + $answer;
            $askedBefore = count($this->whatPaymobWasAsked());
            $page = $this->openTheReturn();

            $this->assertToldItIsBeingChecked($page, payment: $payment);
            $this->assertCount($askedBefore + 1, $this->whatPaymobWasAsked(), 'whose it is matters only once Paymob has concluded it');
            $this->theSweepRuns();
            $this->assertSame($before, $this->whatTheShopHolds(), 'a transaction Paymob has not concluded moved something');
            $this->assertFailedAttemptsRecorded(0);
        }

        $this->aboutTheTransaction = $this->paymobSaysPaidFor($payment);
        $concluded = $this->get($page->viewData('retryUrl'));

        $this->assertToldItIsPaid($concluded, orders: [$this->assertSettledIntoOneOrder($payment)]);
    }

    /** While Paymob is not asked, its signed return is all there is, and it says the same about money that is only held or went back. */
    public function test_a_return_that_is_believed_as_it_comes_settles_only_money_that_was_taken(): void
    {
        $this->returnsAreConfirmed(false);
        $payment = $this->aSaudiOrderAtPaymob();
        $before = $this->whatTheShopHolds();
        $saying = fn (array $more): string => $this->aSignedReturn(transaction: self::TRANSACTION, amount: 100, secret: self::PLATFORM_HMAC, more: $more);

        $this->get($saying(['is_auth' => 'true', 'is_capture' => 'false']))->assertOk()->assertViewIs('payment.myfatoorah-pending')->assertViewHas('reference', $payment);
        $this->assertToldItIsNotPaid($this->get($saying(['is_voided' => 'true'])));
        $this->assertToldItIsNotPaid($this->get($saying(['is_refunded' => 'true'])));
        $this->assertSame($before, $this->whatTheShopHolds(), 'an order was made of money nobody had taken');
        $this->assertFailedAttemptsRecorded(0);

        $taken = $this->get($saying(['is_auth' => 'false', 'is_capture' => 'false']));
        $order = $this->assertSettledIntoOneOrder($payment);
        $this->assertToldItIsPaid($taken, orders: [$order]);
        $this->assertToldItIsPaid($this->get($saying(['is_auth' => 'true'])), orders: [$order]);
        $this->assertSame([], $this->whatPaymobWasAsked());
    }

    /** An open transaction of another payment keeps nobody waiting for this one. */
    public function test_an_open_transaction_of_another_payment_says_nothing_of_this_one(): void
    {
        $this->returnsAreConfirmed();
        $another = $this->aSaudiOrderAtPaymob();
        $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = ['pending' => true] + $this->paymobSaysPaidFor($another);

        $this->assertToldItIsNotPaid($this->openTheReturn());
        $this->assertFailedAttemptsRecorded(0);
    }

    /** @return array<string, array{string}> how Paymob says that the money of a successful transaction went back to the customer */
    public static function moneyThatWentBack(): array
    {
        return ['refunded' => ['is_refunded'], 'voided' => ['is_voided'], 'itself a refund' => ['is_refund'], 'itself a void' => ['is_void']];
    }

    /** A transaction may have succeeded and been given back since. The shop does not hold that money, so no order is made of it, by either way of asking. */
    #[DataProvider('moneyThatWentBack')]
    public function test_a_transaction_whose_money_was_given_back_settles_nothing(string $flag): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaid();
        $before = $this->whatTheShopHolds();
        $page = $this->openTheReturn();
        $this->assertToldItIsBeingChecked($page, payment: $payment);

        foreach ([$this->paymobSaysPaid(), $this->paymobSaysPaidFor($payment)] as $answer) {
            $this->aboutTheTransaction = $this->aboutOurReference = [$flag => true] + $answer;
            $this->logged = [];

            $this->assertToldItIsNotPaid($this->get($page->viewData('retryUrl')));
            $this->assertSame(self::TRANSACTION, $this->logged['paymob.transaction_was_given_back']['transaction'] ?? null);
            $this->theSweepRuns();
            $this->assertSame($before, $this->whatTheShopHolds(), 'a payment was settled on money that had gone back');
            $this->assertFailedAttemptsRecorded(0);
        }
    }

    /** One payment may be tried with two cards. The refusal of the first says nothing about the money the second one paid. */
    public function test_the_return_of_a_declined_attempt_does_not_put_a_paid_payment_in_doubt(): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutOurReference = $this->paymobSaysPaidFor($payment);
        $this->theSweepRuns();
        $order = $this->assertSettledIntoOneOrder($payment);
        $settled = $this->whatTheShopHolds();

        $this->aboutTheTransaction = ['id' => self::ANOTHER_TRANSACTION, 'success' => false] + $this->paymobSaysPaidFor($payment);
        $declined = $this->get($this->aSignedReturn(transaction: self::ANOTHER_TRANSACTION, amount: 100, secret: self::PLATFORM_HMAC, success: 'false'));

        $this->assertToldItIsPaid($declined, orders: [$order]);
        $this->assertSame($settled, $this->whatTheShopHolds());
        $this->assertFailedAttemptsRecorded(0);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function answersAboutOtherMoney(): array
    {
        return [
            'more than the order' => [['amount_cents' => 500000]],
            'a halala less than the order' => [['amount_cents' => 9999]],
            'the same figure in another currency' => [['currency' => 'AED']],
            'no amount at all' => [['amount_cents' => null]],
        ];
    }

    /** @param array<string, mixed> $money */
    #[DataProvider('answersAboutOtherMoney')]
    public function test_a_confirmation_of_another_amount_or_currency_settles_nothing(array $money): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $money + $this->paymobSaysPaidFor($payment);
        $before = $this->whatTheShopHolds();

        $this->assertToldItIsNotPaid($this->openTheReturn());

        $this->assertSame($before, $this->whatTheShopHolds(), 'a payment was settled by a confirmation of other money');
        $this->assertFailedAttemptsRecorded(0);
    }

    /** Two customers owe the same amount at the same moment, which is ordinary, and the reference is what tells their payments apart. */
    public function test_a_confirmation_of_another_payment_settles_neither_payment(): void
    {
        $this->returnsAreConfirmed();
        $paidFor = $this->aSaudiOrderAtPaymob();
        $another = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaidFor($paidFor);
        $before = $this->whatTheShopHolds();

        $this->assertToldItIsNotPaid($this->withSession(['payment_id' => $another])->openTheReturn());

        $this->assertSame($before, $this->whatTheShopHolds(), 'one payment was settled on the money of another');
        $this->assertFailedAttemptsRecorded(0);

        $itsOwn = $this->withSession(['payment_id' => $paidFor])->openTheReturn();

        $this->assertToldItIsPaid($itsOwn, orders: [$this->assertSettledIntoOneOrder($paidFor)]);
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $another)->value('is_paid'));
    }

    /** One Paymob merchant may take money for more than this shop, and a reference this shop never gave is as little a match as another payment's. */
    public function test_a_confirmation_of_a_reference_this_shop_never_gave_settles_nothing(): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaidFor('INVOICE-2041');
        $before = $this->whatTheShopHolds();

        $this->assertToldItIsNotPaid($this->openTheReturn());

        $this->assertSame($before, $this->whatTheShopHolds(), "payment {$payment} was settled on money taken for something else");
        $this->assertFailedAttemptsRecorded(0);
        $this->assertSame(['GET /api/acceptance/transactions/' . self::TRANSACTION], $this->whatPaymobWasAsked(), 'the answer names a reference, so nothing more is asked');
    }

    // ---------------------------------------------------------------- an answer that names no payment

    /** Paymob may leave our reference out. Its silence is not a match, so it is asked once more, by our own reference. */
    public function test_an_answer_that_names_no_payment_settles_when_our_own_reference_brings_the_same_transaction(): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaid();
        $this->aboutOurReference = $this->paymobSaysPaid();

        $answered = $this->openTheReturn();

        $this->assertToldItIsPaid($answered, orders: [$this->assertSettledIntoOneOrder($payment)]);
        $this->assertSame([
            'GET /api/acceptance/transactions/' . self::TRANSACTION,
            'POST /api/ecommerce/orders/transaction_inquiry ' . $payment,
        ], $this->whatPaymobWasAsked(), 'asked by its own reference and then once by ours');
    }

    /** @return array<string, array{array<string, mixed>|int|null}> */
    public static function whatOurReferenceBringsInstead(): array
    {
        $transaction = ['id' => self::TRANSACTION, 'success' => true, 'pending' => false, 'amount_cents' => 10000, 'currency' => 'SAR'];

        return [
            'no transaction' => [404],
            'no answer' => [null],
            'another transaction' => [['id' => self::ANOTHER_TRANSACTION] + $transaction],
            'the same transaction, not paid' => [['success' => false] + $transaction],
            'the same transaction, still pending' => [['pending' => true] + $transaction],
        ];
    }

    /**
     * The money may have moved, and nothing says for whom. Neither settled nor failed: the customer is told it is being checked and not to pay again,
     * the page opens the same return again, and an operator finds both ends of it in the log.
     *
     * @param array<string, mixed>|int|null $broughtInstead
     */
    #[DataProvider('whatOurReferenceBringsInstead')]
    public function test_a_transaction_nothing_ties_to_the_payment_is_left_to_be_checked(array|int|null $broughtInstead): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaid();
        $this->aboutOurReference = $broughtInstead;
        $before = $this->whatTheShopHolds();

        $page = $this->openTheReturn();

        $this->assertToldItIsBeingChecked($page, payment: $payment);
        $this->assertSame($before, $this->whatTheShopHolds(), 'silence was taken for a match');
        $this->assertFailedAttemptsRecorded(0);
        $this->assertSame(
            ['payment' => $payment, 'transaction' => self::TRANSACTION],
            array_intersect_key($this->logged['gateway.confirmation_names_no_payment'] ?? [], ['payment' => 0, 'transaction' => 0]),
        );

        $this->aboutOurReference = $this->paymobSaysPaid();
        $again = $this->get($page->viewData('retryUrl'));

        $this->assertToldItIsPaid($again, orders: [$this->assertSettledIntoOneOrder($payment)]);
    }

    /** A refusal that names no payment is held to the same rule: it fails this payment only when our own reference brings the same refusal. */
    public function test_a_refusal_that_names_no_payment_fails_it_only_when_our_own_reference_brings_the_same_refusal(): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $refused = ['success' => false] + $this->paymobSaysPaid();
        $this->aboutTheTransaction = $refused;
        $before = $this->whatTheShopHolds();

        $this->assertToldItIsBeingChecked($this->openTheReturn(), payment: $payment);
        $this->assertFailedAttemptsRecorded(0);

        $this->aboutOurReference = $refused;

        $this->assertToldItIsNotPaid($this->openTheReturn());
        $this->assertFailedAttemptsRecorded(1);
        $this->assertSame($before, $this->whatTheShopHolds(), 'a refusal moved something');
    }

    /** The second answer is the one about our reference, so its amount is the one that has to be the payment's. */
    public function test_the_answer_about_our_own_reference_is_held_to_the_amount_of_the_payment(): void
    {
        $this->returnsAreConfirmed();
        $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaid();
        $this->aboutOurReference = ['amount_cents' => 100] + $this->paymobSaysPaid();
        $before = $this->whatTheShopHolds();

        $this->assertToldItIsNotPaid($this->openTheReturn());

        $this->assertSame($before, $this->whatTheShopHolds());
    }

    /** What a return leaves unanswered is the sweep's to finish, and the customer who then opens the page's address finds the order made. */
    public function test_a_payment_left_to_be_checked_is_settled_by_the_sweep_and_the_customer_is_then_told_so(): void
    {
        $this->returnsAreConfirmed();
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaid();
        $page = $this->openTheReturn();
        $this->assertToldItIsBeingChecked($page, payment: $payment);

        $this->aboutOurReference = $this->paymobSaysPaid();
        $this->theSweepRuns();

        $order = $this->assertSettledIntoOneOrder($payment);
        $settled = $this->whatTheShopHolds();

        foreach ([$this->paymobSaysPaid(), 404] as $laterAnswer) {
            $this->aboutOurReference = $laterAnswer;
            $this->assertToldItIsPaid($this->get($page->viewData('retryUrl')), orders: [$order]);
            $this->assertSame($settled, $this->whatTheShopHolds(), 'the return of a payment the sweep settled moved something');
        }
    }

    /**
     * The page opens its return again by itself, and by then the browser may be paying for something else. It goes on speaking of its own payment, and
     * what Paymob would say of its transaction is not laid at the door of the payment the browser holds now.
     */
    public function test_a_page_left_open_speaks_of_its_own_payment_when_the_browser_has_started_another(): void
    {
        $this->returnsAreConfirmed();
        $first = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaid();
        $retry = $this->openTheReturn()->viewData('retryUrl');
        $second = $this->aSaudiOrderAtPaymob();
        $before = $this->whatTheShopHolds();
        $asked = $this->whatPaymobWasAsked();
        $this->logged = [];

        $this->assertToldItIsBeingChecked($this->get($retry), payment: $first);
        $this->get(str_replace('hmac=', 'hmac=0', $retry))->assertRedirect(route('payment-fail'));

        $this->assertSame($before, $this->whatTheShopHolds());
        $this->assertSame($asked, $this->whatPaymobWasAsked(), 'the transaction of one payment was asked about for another');
        $this->assertArrayNotHasKey('gateway.confirmation_names_no_payment', $this->logged);

        DB::table('payment_requests')->where('id', $second)->update(['created_at' => now()->addHour()]);
        $this->aboutOurReference = $this->paymobSaysPaid();
        $this->theSweepRuns();

        $this->assertToldItIsPaid($this->get($retry), orders: [$this->assertSettledIntoOneOrder($first)]);
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $second)->value('is_paid'));
    }

    // ---------------------------------------------------------------- whose return it is, and the switch

    /** @return array<string, array{bool}> */
    public static function eitherWayTheSwitchStands(): array
    {
        return ['confirmation on' => [true], 'confirmation off, as shipped' => [false]];
    }

    /** The payment a return is about is the one the browser's session started. A browser without that session is shown a page, and nothing is decided. */
    #[DataProvider('eitherWayTheSwitchStands')]
    public function test_a_return_in_a_browser_that_holds_no_payment_decides_nothing(bool $confirmed): void
    {
        $this->returnsAreConfirmed($confirmed);
        $payment = $this->aSaudiOrderAtPaymob();
        $this->aboutTheTransaction = $this->paymobSaysPaidFor($payment);
        $before = $this->whatTheShopHolds();
        $this->flushSession();

        $this->openTheReturn()->assertRedirect(route('payment-fail'));

        $this->assertSame($before, $this->whatTheShopHolds());
        $this->assertSame([], $this->whatPaymobWasAsked());
    }

    /** As it ships: Paymob is asked nothing, and the word of the signed return is read as it always has been, in both directions. */
    public function test_with_the_switch_as_shipped_nothing_is_asked_and_the_signed_return_decides(): void
    {
        $this->assertFalse(config('gcc.storefronts.payment_accounts.confirm_returns'), 'the switch no longer ships off');
        $payment = $this->aSaudiOrderAtPaymob();
        $before = $this->whatTheShopHolds();

        $this->assertToldItIsNotPaid($this->openTheReturn(success: 'false'));
        $this->assertSame($before, $this->whatTheShopHolds());
        $this->assertFailedAttemptsRecorded(1);

        $this->assertToldItIsNotPaid($this->openTheReturn(amount: 50));
        $this->assertSame($before, $this->whatTheShopHolds(), 'the amount of the return was not held to the payment');

        $paid = $this->openTheReturn();
        $order = $this->assertSettledIntoOneOrder($payment);
        $this->assertToldItIsPaid($paid, orders: [$order]);

        $settled = $this->whatTheShopHolds();
        $this->assertToldItIsPaid($this->openTheReturn(), orders: [$order]);
        $this->assertSame($settled, $this->whatTheShopHolds(), 'the return opened a second time settled a second time');
        $this->assertSame([], $this->whatPaymobWasAsked(), 'the switch is off and Paymob was asked');
    }

    // ---------------------------------------------------------------- the world

    private function returnsAreConfirmed(bool $confirmed = true): void
    {
        config(['gcc.storefronts.payment_accounts.confirm_returns' => $confirmed]);
    }

    /** A basket of one hundred riyals, ordered on the website and taken to Paymob's page. Answers the id of the payment. */
    private function aSaudiOrderAtPaymob(): string
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);
        $earlier = DB::table('payment_requests')->pluck('id')->all();

        $payPage = $this->actingAs($customer, 'customer')
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->post(route('customer.web-payment-request'), ['payment_method' => self::PAYMOB, 'payment_platform' => 'web', 'address_id' => $address->id])
            ->assertRedirectContains('payment/paymob/pay')
            ->headers->get('location');
        $payment = DB::table('payment_requests')->whereNotIn('id', $earlier)->sole();

        $this->get($payPage)->assertRedirectContains('unifiedcheckout')->assertSessionHas('payment_id', $payment->id);
        $this->assertNull($this->theRecordOf($payment), 'this payment is meant to carry no company account');
        $this->assertSame([100.0, 'SAR'], [(float) $payment->payment_amount, $payment->currency_code]);

        return $payment->id;
    }

    private function openTheReturn(float $amount = 100, string $success = 'true'): TestResponse
    {
        return $this->get($this->aSignedReturn(transaction: self::TRANSACTION, amount: $amount, secret: self::PLATFORM_HMAC, success: $success));
    }

    /** The sweep of unsettled payments, run once the payments are old enough for it to ask about them. */
    private function theSweepRuns(): void
    {
        config(['gcc.payments.recovery_sweep.enabled' => true]);
        $this->travel(20)->minutes();
        $this->artisan('payments:sweep-unsettled')->assertSuccessful();
    }

    private function paymobIsAtTheOtherEnd(): void
    {
        Http::fake(fn (Request $request): ?PromiseInterface => match (true) {
            str_ends_with($request->url(), '/v1/intention/') => Http::response(['client_secret' => 'a-client-secret']),
            str_contains($request->url(), '/api/acceptance/transactions/') => $this->paymobAnswers($this->aboutTheTransaction),
            str_ends_with($request->url(), '/transaction_inquiry') => $this->paymobAnswers($this->aboutOurReference),
            default => null,
        });
    }

    /** @param array<string, mixed>|int|null $answer */
    private function paymobAnswers(array|int|null $answer): PromiseInterface
    {
        if ($answer === null) {
            throw new ConnectionException('Paymob did not answer');
        }

        return is_int($answer) ? Http::response(status: $answer) : Http::response($answer);
    }

    /** @return array<string, mixed> Paymob's own word that it took the hundred riyals, naming no payment of ours */
    private function paymobSaysPaid(): array
    {
        return ['id' => self::TRANSACTION, 'success' => true, 'pending' => false, 'amount_cents' => 10000, 'currency' => 'SAR'];
    }

    /** @return array<string, mixed> the same, with the reference the payment start gave it */
    private function paymobSaysPaidFor(string $payment): array
    {
        return $this->paymobSaysPaid() + ['order' => ['id' => 998877, 'merchant_order_id' => $payment]];
    }

    /** @return list<string> the questions about transactions, in the order they were asked */
    private function whatPaymobWasAsked(): array
    {
        return Http::recorded(static fn (Request $request): bool => !str_ends_with($request->url(), '/v1/intention/'))
            ->map(static function (array $pair): string {
                [$request] = $pair;

                return trim($request->method() . ' ' . parse_url($request->url(), PHP_URL_PATH) . ' ' . ($request->data()['merchant_order_id'] ?? ''));
            })
            ->values()->all();
    }

    /** @return array<string, mixed> the payments, the orders and everything an order is made from */
    private function whatTheShopHolds(): array
    {
        return [
            'payments' => DB::table('payment_requests')->orderBy('id')->get(['id', 'is_paid', 'transaction_id'])->map(static fn (object $row): array => (array) $row)->all(),
            'orders' => DB::table('orders')->orderBy('id')->get(['id', 'payment_status', 'order_status', 'transaction_ref'])->map(static fn (object $row): array => (array) $row)->all(),
            'lines' => DB::table('order_details')->count(),
            'cart rows' => DB::table('carts')->orderBy('id')->pluck('id')->all(),
            'on the shelf' => (int) DB::table('products')->where('id', 1)->value('current_stock'),
            'addresses' => DB::table('shipping_addresses')->count(),
            'confirmations' => DB::table(GatewayConfirmations::TABLE)->count(),
        ];
    }

    // ---------------------------------------------------------------- what is asserted

    /** @return int the order */
    private function assertSettledIntoOneOrder(string $payment): int
    {
        $row = DB::table('payment_requests')->where('id', $payment)->sole();
        $this->assertSame([1, self::TRANSACTION], [(int) $row->is_paid, $row->transaction_id], 'the payment row does not say it is paid by this transaction');

        $order = DB::table('orders')->sole();
        $this->assertSame(['paid', self::PAYMOB, self::TRANSACTION], [$order->payment_status, $order->payment_method, $order->transaction_ref]);
        $this->assertSame(100.0, (float) $order->order_amount);
        $this->assertSame(1, DB::table('order_details')->where('order_id', $order->id)->count());
        $this->assertSame(9, (int) DB::table('products')->where('id', 1)->value('current_stock'), 'one unit was sold, once');
        $this->assertSame(
            [[self::PAYMOB, self::TRANSACTION, $payment]],
            DB::table(GatewayConfirmations::TABLE)->get()->map(static fn (object $held): array => [$held->gateway, $held->reference, $held->payment_request_id])->all(),
        );

        return (int) $order->id;
    }

    /** @param list<int> $orders */
    private function assertToldItIsPaid(TestResponse $answer, array $orders): void
    {
        $answer->assertRedirectContains(route('payment-success'));
        $this->assertSame($orders, $this->ordersNamedBy($answer));
    }

    private function assertToldItIsNotPaid(TestResponse $answer): void
    {
        $answer->assertRedirectContains(route('payment-fail'));
        $this->assertSame([], $this->ordersNamedBy($answer));
    }

    /** The page the other gateways show while an answer is outstanding, holding this payment's amount and the way back to the same question. */
    private function assertToldItIsBeingChecked(TestResponse $answer, string $payment): void
    {
        $answer->assertOk()->assertViewIs('payment.myfatoorah-pending')
            ->assertViewHasAll(['reference' => $payment, 'amount' => '100.00', 'currency' => 'SAR'])
            ->assertSee(translate('please_do_not_pay_again'));
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'), 'a kept page would say so for ever');

        parse_str((string) parse_url($answer->viewData('retryUrl'), PHP_URL_QUERY), $reopened);
        parse_str((string) parse_url($this->aSignedReturn(transaction: self::TRANSACTION, amount: 100, secret: self::PLATFORM_HMAC), PHP_URL_QUERY), $return);
        ksort($return);
        $this->assertSame(['payment_id' => $payment] + $return, $reopened, 'the page opens another return than the one it answers, or for another payment');
    }

    /** @return list<int> the orders the address an answer sends the customer to names */
    private function ordersNamedBy(TestResponse $answer): array
    {
        parse_str((string) parse_url((string) $answer->headers->get('location'), PHP_URL_QUERY), $query);

        return json_decode((string) base64_decode($query['order_ids']), true);
    }

    /** What the failure hook of an order's payment does is record the failed attempt, so that record is what says whether the hook ran. */
    private function assertFailedAttemptsRecorded(int $times): void
    {
        $failed = static fn (string $gateway, string $outcome): bool => $outcome === 'failed';

        $times === 0
            ? $this->analytics->shouldNotHaveReceived('paymentAttempted', $failed)
            : $this->analytics->shouldHaveReceived('paymentAttempted', $failed)->times($times);
    }
}
