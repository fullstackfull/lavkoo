<?php

namespace Tests\Feature\Payments\Bnpl\Providers;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\Providers\ProviderUnavailable;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;
use Closure;
use DateTimeImmutable;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DrivesAPayLaterAdapter;
use Tests\TestCase;

/**
 * What Tamara is sent and how its answers are read (D2-09), against the shapes of its own documentation and of its own PHP library: `checkout`,
 * `merchants/orders`, `orders/…/authorise`, `payments/capture`, `payments/simplified-refund` and the notification.
 *
 * The provider is written by the test, so what this proves is that the platform and the documentation agree. That Tamara does what it documents is
 * seen in its sandbox, with the company's own token, before any market offers it.
 */
class TamaraIsAskedInItsOwnWordsTest extends TestCase
{
    use DrivesAPayLaterAdapter;

    private const NOTIFICATION_SECRET = 'a-token-tamara-chose';

    private const SECRETS = ['api_key' => 'the-token-of-kuwait', 'webhook_secret' => self::NOTIFICATION_SECRET];

    private const HOST = 'https://api-sandbox.tamara.co/';

    private const AN_ORDER = self::HOST . 'merchants/orders/order-1';

    private const THE_PAGE = 'https://checkout-sandbox.tamara.co/checkout/order-1?token=of-this-visit';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareTheAdapters();
    }

    protected function tearDown(): void
    {
        $this->dropTheAccountsWithTheProvider();

        parent::tearDown();
    }

    /** @param array<string, string> $secrets */
    private function account(string $country = 'KW', string $environment = 'test', array $secrets = self::SECRETS): PaymentGatewayAccount
    {
        return $this->anAccountHolding($secrets, TamaraProvider::GATEWAY, $country, $environment);
    }

    private function tamara(string $country = 'KW'): BnplProvider
    {
        return $this->theAdapterOf($this->account($country));
    }

    /** @return array{amount: float, currency: string} */
    private function money(float $amount): array
    {
        return ['amount' => $amount, 'currency' => 'KWD'];
    }

    /**
     * One order as Tamara writes it.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function order(string $status, array $overrides = []): array
    {
        return $overrides + [
            'order_id' => 'order-1',
            'order_reference_id' => 'ext-1',
            'status' => $status,
            'total_amount' => $this->money(55),
            'captured_amount' => $this->money(0),
            'refunded_amount' => $this->money(0),
            'canceled_amount' => $this->money(0),
            'transactions' => ['cancels' => [], 'captures' => [], 'refunds' => []],
        ];
    }

    /** @return array<string, mixed> */
    private function anOpenPage(): array
    {
        return ['order_id' => 'order-1', 'checkout_id' => 'visit-1', 'checkout_url' => self::THE_PAGE, 'status' => 'new'];
    }

    // ---- a payment is started ----------------------------------------------------------------------------------------------------

    public function test_a_purchase_is_put_before_it_whole_and_the_customer_is_sent_to_its_page(): void
    {
        Http::fake([self::HOST . 'checkout' => Http::response($this->anOpenPage())]);

        $outcome = $this->tamara()->start($this->anIntent(), 'ext-1');

        $page = 'https://shop.example/payment/bnpl/return/ext-1';
        $this->assertSame([['POST', self::HOST . 'checkout', [
            'order_reference_id' => 'ext-1',
            'order_number' => 'ext-1',
            'description' => 'Order ext-1',
            'country_code' => 'KW',
            'locale' => 'en_US',
            'total_amount' => $this->money(55),
            'tax_amount' => $this->money(0.5),
            'shipping_amount' => $this->money(19.5),
            'discount' => ['name' => 'Discount', 'amount' => $this->money(0)],
            'items' => [
                [
                    'reference_id' => 'VC-1', 'sku' => 'VC-1', 'type' => 'Physical', 'name' => 'Vitamin C', 'quantity' => 2,
                    'unit_price' => $this->money(12.5), 'total_amount' => $this->money(25), 'tax_amount' => $this->money(0),
                ],
                [
                    'reference_id' => '77', 'sku' => '77', 'type' => 'Digital', 'name' => 'Gift code', 'quantity' => 1,
                    'unit_price' => $this->money(10), 'total_amount' => $this->money(10), 'tax_amount' => $this->money(0.5),
                ],
            ],
            'consumer' => ['first_name' => 'Noura', 'last_name' => 'Al Salem', 'phone_number' => '+96550001234', 'email' => 'buyer@example.test'],
            'shipping_address' => [
                'first_name' => 'Noura', 'last_name' => 'Al Salem', 'line1' => 'Salmiya, Block 4, Street 12', 'region' => 'Hawalli', 'city' => 'Salmiya',
                'postal_code' => '22005', 'country_code' => 'KW', 'phone_number' => '+96550001234',
            ],
            'merchant_url' => [
                'success' => $page, 'failure' => $page, 'cancel' => $page,
                'notification' => route('payments.bnpl.notification', ['provider' => 'tamara']),
            ],
            'platform' => config('app.name'),
            'is_mobile' => false,
            'risk_assessment' => ['is_guest_user' => false, 'account_creation_date' => '02-03-2025'],
        ]]], $this->whatWasSent());
        $this->assertSame(['Bearer the-token-of-kuwait'], $this->theLastRequest()->header('Authorization'));

        $this->assertEquals(new BnplProviderOutcome(AttemptStatus::Redirected, providerReference: 'order-1', redirectUrl: self::THE_PAGE), $outcome);
    }

    /** A guest of the app who gave one name and no address of e-mail, in Arabic, with something taken off the basket. */
    public function test_what_nobody_knows_of_a_customer_is_left_out_and_not_made_up(): void
    {
        Http::fake([self::HOST . 'checkout' => Http::response($this->anOpenPage())]);
        $this->theShopReadsArabicAs('sa');

        $this->tamara()->start($this->anIntent(amount: '30.000', email: null, registeredSince: null, isMadeInTheApp: true, name: 'نورة'), 'ext-1');

        $sent = $this->theLastRequest();
        $this->assertSame(['first_name' => 'نورة', 'last_name' => 'نورة', 'phone_number' => '+96550001234'], $sent['consumer']);
        $this->assertSame(['ar_SA', true, ['is_guest_user' => true]], [$sent['locale'], $sent['is_mobile'], $sent['risk_assessment']]);
        $this->assertSame([$this->money(0), $this->money(5.5)], [$sent['shipping_amount'], $sent['discount']['amount']]);
    }

    /** What it writes about a refusal may repeat what it was sent, and that is a person. */
    public function test_a_request_it_turns_down_is_written_down_without_the_person(): void
    {
        Http::fake([self::HOST . 'checkout' => Http::response([
            'message' => 'consumer buyer@example.test with +96550001234 is not valid',
            'errors' => [['error_code' => 'consumer_invalid_phone_number', 'data' => []]],
        ], 400)]);

        $outcome = $this->tamara()->start($this->anIntent(), 'ext-1');

        $this->assertSame([AttemptStatus::Failed, 'consumer_invalid_phone_number'], [$outcome->status, $outcome->errorCode]);
        $this->assertStringContainsString('is not valid', $outcome->errorMessage);
        $this->assertStringNotContainsString('buyer@example.test', $outcome->errorMessage);
        $this->assertStringNotContainsString('50001234', $outcome->errorMessage);
        $this->assertSame([], $this->logged);
    }

    /** @return array<string, array{Closure}> */
    public static function answersThatSayNothing(): array
    {
        return [
            'the connection broke' => [static fn () => Http::failedConnection('cURL error 28 for https://api.tamara.co buyer@example.test')],
            'its server failed' => [static fn () => Http::response('<html>buyer@example.test</html>', 503)],
            'it is still at work on the same thing' => [static fn () => Http::response(['message' => 'buyer@example.test'], 409)],
            'it was asked too often' => [static fn () => Http::response([], 429)],
            'it points somewhere else' => [static fn () => Http::response('', 302, ['Location' => 'https://elsewhere.example/'])],
        ];
    }

    #[DataProvider('answersThatSayNothing')]
    public function test_nobody_knows_what_became_of_a_request_without_an_answer(Closure $answer): void
    {
        Http::fake(['*' => $answer()]);
        $tamara = $this->tamara();

        foreach ([
            'a start' => fn () => $tamara->start($this->anIntent(), 'ext-1'),
            'a capture' => fn () => $tamara->capture('order-1', '10.000', 'KWD', 'key-1'),
            'a refund' => fn () => $tamara->refund('order-1', '10.000', 'KWD', 'key-1'),
            'a question' => fn () => $tamara->read('order-1'),
            'a search' => fn () => $tamara->find('ext-1'),
        ] as $what => $asked) {
            try {
                $asked();
                $this->fail("{$what} was answered");
            } catch (ProviderUnavailable $unanswered) {
                $this->assertStringNotContainsString('buyer@example.test', $unanswered->getMessage());
            }
        }

        Http::assertNotSent(static fn (OutgoingRequest $request): bool => str_contains($request->url(), 'elsewhere.example'));
        $this->assertCount(5, $this->logged);
        foreach ($this->logged as $line) {
            $this->assertMatchesRegularExpression('/^warning bnpl\.a_provider_gave_no_answer \{"provider":"tamara","status":(\d{3}|null)\}$/', $line);
        }
    }

    // ---- a payment is read -------------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: float, 2: float, 3: AttemptStatus, 4: string, 5: ?string}> its word, what was taken and cancelled, and ours */
    public static function whatAnOrderCanBe(): array
    {
        return [
            'the customer is still at its page' => ['new', 0, 0, AttemptStatus::Pending, '55', null],
            'promised' => ['authorised', 0, 0, AttemptStatus::Authorised, '55', null],
            'promised, less what was cancelled of it' => ['updated', 0, 5.5, AttemptStatus::Authorised, '49.5', null],
            'taken in part' => ['partially_captured', 25.25, 0, AttemptStatus::PartlyCaptured, '55', '25.25'],
            'taken whole' => ['fully_captured', 55, 0, AttemptStatus::Captured, '55', '55'],
            'taken whole, and a part given back' => ['partially_refunded', 55, 0, AttemptStatus::Captured, '55', '55'],
            'taken in part, and that given back' => ['fully_refunded', 25.25, 0, AttemptStatus::PartlyCaptured, '55', '25.25'],
            'given up' => ['canceled', 0, 0, AttemptStatus::Cancelled, '55', null],
            'lapsed' => ['expired', 0, 0, AttemptStatus::Expired, '55', null],
            'not approved' => ['declined', 0, 0, AttemptStatus::Failed, '55', null],
        ];
    }

    #[DataProvider('whatAnOrderCanBe')]
    public function test_what_it_says_of_an_order_is_read_with_its_figures(string $word, float $taken, float $cancelled, AttemptStatus $status, string $amount, ?string $inAll): void
    {
        Http::fake([self::AN_ORDER => Http::response($this->order($word, ['captured_amount' => $this->money($taken), 'canceled_amount' => $this->money($cancelled)]))]);

        $outcome = $this->tamara()->read('order-1');

        $this->assertSame([$status, 'order-1', 'KWD'], [$outcome->status, $outcome->providerReference, $outcome->currency]);
        $this->assertEquals([$amount, $inAll], [$outcome->amount, $outcome->capturedAmount]);
        $this->assertSame([['GET', self::AN_ORDER, []]], $this->whatWasSent());
    }

    /** A customer's yes that nobody accepts lapses after three days, so whoever reads it accepts it, and it is a promise only when Tamara says so. */
    public function test_a_customers_yes_is_accepted_and_read_again_before_it_is_a_promise(): void
    {
        Http::fake([
            self::AN_ORDER => Http::sequence()->push($this->order('approved'))->push($this->order('authorised')),
            self::HOST . 'orders/order-1/authorise' => Http::response(['order_id' => 'order-1', 'status' => 'authorised', 'order_expiry_time' => '2027-06-21T10:00:00.000Z']),
        ]);

        $outcome = $this->tamara()->read('order-1');

        $this->assertSame([AttemptStatus::Authorised, '55'], [$outcome->status, $outcome->amount]);
        $this->assertEquals(new DateTimeImmutable('2027-06-21T10:00:00Z'), $outcome->expiresAt);
        $this->assertSame(
            [['GET', self::AN_ORDER], ['POST', self::HOST . 'orders/order-1/authorise'], ['GET', self::AN_ORDER]],
            array_map(static fn (array $request): array => [$request[0], $request[1]], $this->whatWasSent()),
        );
    }

    /** The customer's return and Tamara's own notification may accept it at one moment. Whoever was told no asks what the order is. */
    public function test_a_yes_somebody_else_accepted_first_is_a_promise_all_the_same(): void
    {
        foreach ([Http::response(['message' => 'already authorised'], 409), Http::response(['message' => 'not in the right state'], 400)] as $turnedDown) {
            Http::swap(new HttpFactory());
            Http::preventStrayRequests();
            Http::fake([
                self::AN_ORDER => Http::sequence()->push($this->order('approved'))->push($this->order('authorised')),
                self::HOST . 'orders/order-1/authorise' => $turnedDown,
            ]);
            $this->dropTheAccountsWithTheProvider();

            $this->assertSame(AttemptStatus::Authorised, $this->tamara()->read('order-1')->status);
        }
    }

    /** One that is still only a yes after it was asked to be accepted is waited for, and no order is released on it. */
    public function test_a_yes_that_could_not_be_accepted_is_no_promise(): void
    {
        Http::fake([
            self::AN_ORDER => Http::response($this->order('approved')),
            self::HOST . 'orders/order-1/authorise' => Http::response(['message' => 'not now'], 400),
        ]);

        $this->assertSame(AttemptStatus::Pending, $this->tamara()->read('order-1')->status);
    }

    public function test_the_page_of_an_open_payment_is_where_a_customer_who_comes_back_is_sent_again(): void
    {
        Http::fake([self::HOST . 'checkout' => Http::response($this->anOpenPage()), self::AN_ORDER => Http::response($this->order('new'))]);
        $tamara = $this->tamara();

        $tamara->start($this->anIntent(), 'ext-1');

        $this->assertEquals([AttemptStatus::Redirected, self::THE_PAGE], [$tamara->read('order-1')->status, $tamara->read('order-1')->redirectUrl]);
    }

    /** @return array<string, array{array<string, mixed>|string, int}> */
    public static function answersNobodyCanRead(): array
    {
        return [
            'a word it has never said' => [['order_id' => 'order-1', 'status' => 'something_new', 'total_amount' => ['amount' => 55, 'currency' => 'KWD']], 200],
            'an order without an amount' => [['order_id' => 'order-1', 'status' => 'authorised'], 200],
            'no such order' => [['message' => 'not found'], 404],
            'a page instead of an answer' => ['<html>maintenance</html>', 200],
        ];
    }

    /** @param array<string, mixed>|string $body */
    #[DataProvider('answersNobodyCanRead')]
    public function test_an_answer_nobody_can_read_is_no_answer(array|string $body, int $status): void
    {
        Http::fake([self::AN_ORDER => Http::response($body, $status)]);

        $this->expectException(ProviderUnavailable::class);
        $this->tamara()->read('order-1');
    }

    public function test_an_order_whose_start_was_never_answered_is_found_by_our_name_for_it(): void
    {
        Http::fake([
            self::HOST . 'merchants/orders/reference-id/ext-9' => Http::response($this->order('authorised', ['order_id' => 'order-9'])),
            self::HOST . 'merchants/orders/reference-id/ext-10' => Http::response(['message' => 'not found'], 404),
        ]);
        $tamara = $this->tamara();

        $found = $tamara->find('ext-9');
        $this->assertSame([AttemptStatus::Authorised, 'order-9'], [$found->status, $found->providerReference]);
        $missing = $tamara->find('ext-10');
        $this->assertSame([AttemptStatus::Failed, 'not_found'], [$missing->status, $missing->errorCode]);
    }

    // ---- money moves -------------------------------------------------------------------------------------------------------------

    public function test_a_capture_and_a_refund_say_what_is_moved_and_are_known_by_the_references_it_answers_with(): void
    {
        $this->travelTo(new DateTimeImmutable('2026-12-24T11:00:00Z'));
        Http::fake([
            self::HOST . 'payments/capture' => Http::response(['capture_id' => 'cap-1', 'order_id' => 'order-1', 'status' => 'partially_captured']),
            self::HOST . 'payments/simplified-refund/order-1' => Http::response(['refund_id' => 'ref-1', 'order_id' => 'order-1', 'status' => 'partially_refunded']),
        ]);
        $tamara = $this->tamara();

        $this->assertEquals(new BnplProviderOutcome(AttemptStatus::PartlyCaptured, providerReference: 'cap-1'), $tamara->capture('order-1', '20.000', 'KWD', 'key-1'));
        $this->assertEquals(new BnplProviderOutcome(AttemptStatus::PartlyCaptured, providerReference: 'ref-1'), $tamara->refund('order-1', '12.345', 'KWD', 'key-2', 'A line was missing'));

        $this->assertSame([
            ['POST', self::HOST . 'payments/capture', [
                'order_id' => 'order-1',
                'total_amount' => $this->money(20),
                'shipping_info' => ['shipped_at' => '2026-12-24T11:00:00Z', 'shipping_company' => 'N/A'],
            ]],
            ['POST', self::HOST . 'payments/simplified-refund/order-1', [
                'total_amount' => $this->money(12.345),
                'comment' => 'A line was missing',
                'merchant_refund_id' => 'key-2',
            ]],
        ], $this->whatWasSent());
    }

    public function test_what_it_refuses_to_do_is_a_no_with_its_reason(): void
    {
        Http::fake(['*' => Http::response(['message' => 'The order is not in the right state', 'errors' => [['error_code' => 'order_status_invalid']]], 422)]);
        $tamara = $this->tamara();

        foreach ([$tamara->capture('order-1', '20.000', 'KWD', 'key-1'), $tamara->refund('order-1', '20.000', 'KWD', 'key-1')] as $outcome) {
            $this->assertSame([AttemptStatus::Failed, 'order_status_invalid', 'The order is not in the right state'], [$outcome->status, $outcome->errorCode, $outcome->errorMessage]);
        }
    }

    /** It has no key of ours on a capture, so a call that was never answered is found by what is missing in our own book. */
    public function test_what_became_of_a_request_that_was_never_answered_is_found_by_what_is_missing_here(): void
    {
        $attempt = $this->anAttempt(AttemptStatus::PartlyCaptured, ['provider' => 'tamara', 'provider_reference' => 'order-1']);
        $this->anOperation($attempt->id, 'capture', '20.000', 'key-1', reference: 'cap-1');
        $this->anOperation($attempt->id, 'capture', '20.000', 'key-2');
        $this->anOperation($attempt->id, 'capture', '7.000', 'key-3');
        $this->anOperation($attempt->id, 'refund', '5.000', 'key-4');
        // Another payment of the shop, whose operations say nothing about this one.
        $other = $this->anAttempt(AttemptStatus::PartlyCaptured, ['provider' => 'tamara', 'provider_reference' => 'order-2']);
        $this->anOperation($other->id, 'capture', '20.000', 'key-5', reference: 'cap-2');
        Http::fake([self::AN_ORDER => Http::response($this->order('partially_refunded', ['transactions' => [
            'captures' => [['capture_id' => 'cap-1', 'total_amount' => $this->money(20)], ['capture_id' => 'cap-2', 'total_amount' => $this->money(20)]],
            'refunds' => [['refund_id' => 'ref-1', 'capture_id' => 'cap-1', 'total_amount' => $this->money(5)]],
        ]]))]);
        $tamara = $this->tamara();

        $this->assertSame('cap-2', $tamara->readOperation('order-1', Operation::Capture, 'key-2')->providerReference, 'the first is written down already, so it was not this one');
        $this->assertSame('not_found', $tamara->readOperation('order-1', Operation::Capture, 'key-3')->errorCode, 'and nothing of this amount was taken');
        $this->assertSame('ref-1', $tamara->readOperation('order-1', Operation::Refund, 'key-4')->providerReference);
        $this->assertSame('not_found', $tamara->readOperation('order-1', Operation::Capture, 'a key nobody asked with')->errorCode);
        $this->assertSame('nothing_was_given_up', $tamara->readOperation('order-1', Operation::Cancel, 'key-6')->errorCode);
    }

    private function anOperation(int $attempt, string $operation, string $amount, string $key, ?string $reference = null): void
    {
        BnplAttemptOperation::query()->create([
            'attempt_id' => $attempt,
            'operation' => $operation,
            'idempotency_key' => $key,
            'provider_reference' => $reference,
            'currency' => 'KWD',
            'amount' => $amount,
            'state' => $reference === null ? BnplAttemptOperation::REQUESTED : BnplAttemptOperation::SUCCEEDED,
        ]);
    }

    // ---- a promise is given up ---------------------------------------------------------------------------------------------------

    public function test_a_promise_nothing_was_taken_of_is_cancelled_whole(): void
    {
        Http::fake([
            self::AN_ORDER => Http::response($this->order('updated', ['canceled_amount' => $this->money(5)])),
            self::HOST . 'orders/order-1/cancel' => Http::response(['cancel_id' => 'can-1', 'order_id' => 'order-1', 'status' => 'canceled']),
        ]);

        $this->assertEquals(new BnplProviderOutcome(AttemptStatus::Cancelled, providerReference: 'can-1'), $this->tamara()->cancel('order-1', 'key-1'));
        $this->assertSame(['POST', self::HOST . 'orders/order-1/cancel', ['total_amount' => $this->money(50)]], $this->whatWasSent()[1]);
    }

    /** @return array<string, array{string, bool}> */
    public static function whatIsPastGivingUp(): array
    {
        return [
            'taken in part' => ['partially_captured', false],
            'taken whole' => ['fully_captured', false],
            'given up already' => ['canceled', true],
            'lapsed' => ['expired', true],
            'never approved' => ['declined', true],
        ];
    }

    #[DataProvider('whatIsPastGivingUp')]
    public function test_an_order_that_is_past_giving_up_is_answered_from_what_it_is_and_nothing_is_asked_for(string $word, bool $isGivenUp): void
    {
        Http::fake([self::AN_ORDER => Http::response($this->order($word))]);

        $outcome = $this->tamara()->cancel('order-1', 'key-1');

        $this->assertSame($isGivenUp ? [AttemptStatus::Cancelled, null] : [AttemptStatus::Failed, 'nothing_was_given_up'], [$outcome->status, $outcome->errorCode]);
        Http::assertSentCount(1);
    }

    public function test_a_customer_who_is_still_at_its_page_is_stopped_by_closing_the_page(): void
    {
        Http::fake([
            self::HOST . 'checkout' => Http::response($this->anOpenPage()),
            self::AN_ORDER => Http::response($this->order('new')),
            self::HOST . 'checkout/visit-1/void' => Http::sequence()
                ->push(['order_id' => 'order-1', 'order_was_voided' => false])
                ->push(['order_id' => 'order-1', 'order_was_voided' => true]),
        ]);
        $tamara = $this->tamara();
        $this->assertSame('the_customer_is_still_at_the_page', $tamara->cancel('order-1', 'key-1')->errorCode, 'a page nobody remembers closes by itself');

        $tamara->start($this->anIntent(), 'ext-1');

        $this->assertSame(AttemptStatus::Pending, $tamara->cancel('order-1', 'key-1')->status, 'it did not say that it closed it');
        $this->assertSame(AttemptStatus::Cancelled, $tamara->cancel('order-1', 'key-1')->status);
        $this->assertSame([self::HOST . 'checkout/visit-1/void', ['order_id' => 'order-1']], [$this->theLastRequest()->url(), $this->theLastRequest()->data()]);
    }

    // ---- whose account it is ------------------------------------------------------------------------------------------------------

    public function test_a_trial_and_real_money_are_two_places_and_each_company_brings_its_own_token(): void
    {
        Http::fake(['*' => Http::response($this->order('authorised'))]);
        $this->tamara('KW')->read('order-1');
        $this->theAdapterOf($this->account('SA', 'live', ['api_key' => 'the-token-of-saudi']))->read('order-1');

        $this->assertSame(
            [[self::AN_ORDER, 'Bearer the-token-of-kuwait'], ['https://api.tamara.co/merchants/orders/order-1', 'Bearer the-token-of-saudi']],
            Http::recorded()->map(static fn (array $exchange): array => [$exchange[0]->url(), $exchange[0]->header('Authorization')[0]])->all(),
        );
        $this->assertNull($this->theAdapterOf($this->account('BH', secrets: ['webhook_secret' => self::NOTIFICATION_SECRET])), 'one without a token is spoken through by nobody');
    }

    // ---- what it says by itself ---------------------------------------------------------------------------------------------------

    /** @param array<string, mixed> $claims */
    private function aToken(array $claims, string $secret = self::NOTIFICATION_SECRET, string $algorithm = 'HS256'): string
    {
        $part = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $signed = $part(json_encode(['alg' => $algorithm, 'typ' => 'JWT'])) . '.' . $part(json_encode($claims));

        return $signed . '.' . $part(hash_hmac('sha256', $signed, $secret, true));
    }

    private function aSignedDelivery(string $token): Request
    {
        return $this->aDelivery(['order_id' => 'order-1'], ['Authorization' => "Bearer {$token}"]);
    }

    public function test_a_delivery_is_taken_for_its_own_only_with_a_token_signed_with_the_secret_of_the_account(): void
    {
        $tamara = $this->tamara();
        $now = now()->getTimestamp();
        $inForce = ['iss' => 'Tamara', 'iat' => $now, 'exp' => $now + 300];
        $signed = $this->aToken($inForce);

        $this->assertTrue($tamara->vouchesFor($this->aSignedDelivery($signed)));
        $this->assertTrue($tamara->vouchesFor($this->aDelivery(['order_id' => 'order-1'], address: 'https://shop.example/api/payments/bnpl/tamara/notification?tamaraToken=' . $signed)));
        $this->assertTrue($tamara->vouchesFor($this->aSignedDelivery($this->aToken(['iss' => 'Tamara']))), 'one that says nothing of its time is in force');

        foreach ([
            'signed with another secret' => $this->aToken($inForce, secret: 'of-somebody-else'),
            'altered after it was signed' => $this->aTokenWhoseClaimsWereChanged($signed),
            'signed in a way nobody agreed on' => $this->aToken($inForce, algorithm: 'none'),
            'expired' => $this->aToken(['exp' => $now - 61]),
            'not in force yet' => $this->aToken(['nbf' => $now + 61, 'exp' => $now + 300]),
            'without its signature' => substr($signed, 0, (int) strrpos($signed, '.')) . '.',
            'not a token' => 'hello',
        ] as $what => $token) {
            $this->assertFalse($tamara->vouchesFor($this->aSignedDelivery($token)), $what);
        }
        $this->assertFalse($tamara->vouchesFor($this->aDelivery(['order_id' => 'order-1'])), 'without one');
    }

    /** The same signature over other words. */
    private function aTokenWhoseClaimsWereChanged(string $signed): string
    {
        $parts = explode('.', $signed);
        $parts[1] = explode('.', $this->aToken(['exp' => now()->getTimestamp() + 999999]))[1];

        return implode('.', $parts);
    }

    public function test_an_account_that_holds_no_secret_vouches_for_no_delivery(): void
    {
        $tamara = $this->theAdapterOf($this->account(secrets: ['api_key' => 'the-token-of-kuwait']));

        $this->assertFalse($tamara->vouchesFor($this->aSignedDelivery($this->aToken(['iss' => 'Tamara'], secret: ''))));
        $this->assertFalse($tamara->vouchesFor($this->aSignedDelivery($this->aToken(['iss' => 'Tamara']))));
    }

    public function test_a_delivery_names_the_order_it_is_about_and_nothing_else_of_it_is_read(): void
    {
        $tamara = $this->tamara();

        $notice = $tamara->paymentNamedIn($this->aDelivery(['order_id' => 'order-1', 'order_reference_id' => 'ext-1', 'event_type' => 'order_approved']));
        $this->assertSame(['ext-1', 'order-1'], [$notice->externalIdentifier, $notice->providerReference]);
        $this->assertNull($tamara->paymentNamedIn($this->aDelivery(['hello' => 'there'])));
        Http::assertNothingSent();
    }
}
