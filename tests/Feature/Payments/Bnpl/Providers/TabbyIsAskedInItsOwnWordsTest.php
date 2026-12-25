<?php

namespace Tests\Feature\Payments\Bnpl\Providers;

use App\Enums\Bnpl\AttemptStatus;
use App\Enums\Bnpl\Operation;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\Bnpl\Providers\ProviderUnavailable;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use Closure;
use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DrivesAPayLaterAdapter;
use Tests\TestCase;

/**
 * What Tabby is sent and how its answers are read (D2-09), against the shapes of its own documentation: `api-reference/checkout`, `payments` and
 * `webhooks`, and the guide of the custom integration.
 *
 * The provider is written by the test, so what this proves is that the platform and the documentation agree. That Tabby does what it documents is seen
 * in its sandbox, with the company's own test keys, before any market offers it.
 */
class TabbyIsAskedInItsOwnWordsTest extends TestCase
{
    use DrivesAPayLaterAdapter;

    private const SECRETS = ['secret_key' => 'sk_test_of-kuwait', 'merchant_id' => 'lavkoo_kw', 'webhook_secret' => 'said-at-registration'];

    private const PAYMENTS = 'https://api.tabby.ai/api/v2/payments';

    private const A_PAYMENT = self::PAYMENTS . '/pay-1';

    private const CHECKOUT = 'https://api.tabby.ai/api/v2/checkout';

    private const THE_PAGE = 'https://checkout.tabby.ai/?sessionId=ses-1&token=of-this-visit';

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
        return $this->anAccountHolding($secrets, TabbyProvider::GATEWAY, $country, $environment);
    }

    private function tabby(string $country = 'KW'): BnplProvider
    {
        return $this->theAdapterOf($this->account($country));
    }

    /**
     * One payment as Tabby writes it.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payment(string $status, array $overrides = []): array
    {
        return $overrides + [
            'id' => 'pay-1',
            'created_at' => '2026-12-24T10:00:00Z',
            'expires_at' => '2027-12-24T10:00:00Z',
            'test' => true,
            'amount' => '55.000',
            'currency' => 'KWD',
            'status' => $status,
            'order' => ['reference_id' => 'ext-1'],
            'captures' => [],
            'refunds' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function movement(string $amount, string $key, string $id = 'mov-1'): array
    {
        return ['id' => $id, 'amount' => $amount, 'reference_id' => $key, 'created_at' => '2026-12-24T11:00:00Z'];
    }

    /** @return array<string, mixed> */
    private function anOpenVisit(): array
    {
        return [
            'id' => 'ses-1',
            'status' => 'created',
            'payment' => $this->payment('CREATED'),
            'configuration' => ['available_products' => ['installments' => [['web_url' => self::THE_PAGE]]]],
        ];
    }

    // ---- a payment is started ----------------------------------------------------------------------------------------------------

    public function test_a_purchase_is_put_before_it_whole_and_the_customer_is_sent_to_its_page(): void
    {
        Http::fake([self::CHECKOUT => Http::response($this->anOpenVisit())]);

        $outcome = $this->tabby()->start($this->anIntent(), 'ext-1');

        $page = 'https://shop.example/payment/bnpl/return/ext-1';
        $this->assertSame([['POST', self::CHECKOUT, [
            'payment' => [
                'amount' => '55.000',
                'currency' => 'KWD',
                'buyer' => ['phone' => '+96550001234', 'email' => 'buyer@example.test', 'name' => 'Noura Al Salem'],
                'shipping_address' => ['city' => 'Salmiya', 'address' => 'Salmiya, Block 4, Street 12', 'zip' => '22005'],
                'order' => [
                    'reference_id' => 'ext-1',
                    'items' => [
                        ['title' => 'Vitamin C', 'reference_id' => 'VC-1', 'category' => 'Supplements', 'quantity' => 2, 'unit_price' => '12.500', 'tax_amount' => '1.190'],
                        ['title' => 'Gift code', 'reference_id' => '77', 'category' => '', 'quantity' => 1, 'unit_price' => '10.500', 'tax_amount' => '0.500'],
                    ],
                    'tax_amount' => '1.690',
                    'shipping_amount' => '19.500',
                    'discount_amount' => '0.000',
                ],
                'buyer_history' => ['registered_since' => '2025-03-02T10:00:00Z'],
            ],
            'lang' => 'en',
            'merchant_code' => 'lavkoo_kw',
            'merchant_urls' => ['success' => $page, 'cancel' => $page, 'failure' => $page],
        ]]], $this->whatWasSent());
        $this->assertSame(['Bearer sk_test_of-kuwait'], $this->theLastRequest()->header('Authorization'));

        $this->assertEquals(
            new BnplProviderOutcome(AttemptStatus::Redirected, providerReference: 'pay-1', amount: '55.000', currency: 'KWD', redirectUrl: self::THE_PAGE),
            $outcome,
        );
    }

    /** What the basket is short of its goods was taken off it as a whole, and what it comes to beside them is its delivery. */
    public function test_what_was_taken_off_the_basket_is_shown_as_a_discount_and_the_customer_is_spoken_to_in_their_language(): void
    {
        Http::fake([self::CHECKOUT => Http::response($this->anOpenVisit())]);
        $this->theShopReadsArabicAs('sa');

        $this->tabby()->start($this->anIntent(amount: '30.000'), 'ext-1');

        $this->assertSame(['0.000', '5.500'], [$this->theLastRequest()['payment']['order']['shipping_amount'], $this->theLastRequest()['payment']['order']['discount_amount']]);
        $this->assertSame('ar', $this->theLastRequest()['lang']);
    }

    public function test_the_page_of_an_open_payment_is_remembered_where_nobody_can_read_it(): void
    {
        Http::fake([self::CHECKOUT => Http::response($this->anOpenVisit()), self::A_PAYMENT => Http::response($this->payment('CREATED'))]);
        $tabby = $this->tabby();
        $this->assertSame(AttemptStatus::Pending, $tabby->read('pay-1')->status, 'a payment nobody can be sent back to is waited for');

        $tabby->start($this->anIntent(), 'ext-1');

        $kept = Cache::get('bnpl.open_page.tabby.' . sha1('pay-1'));
        $this->assertIsString($kept);
        $this->assertStringNotContainsString('token', $kept);
        $this->assertEquals([AttemptStatus::Redirected, self::THE_PAGE], [$tabby->read('pay-1')->status, $tabby->read('pay-1')->redirectUrl]);

        $this->travel(36)->minutes();
        $this->assertSame([AttemptStatus::Pending, null], [$tabby->read('pay-1')->status, $tabby->read('pay-1')->redirectUrl], 'and forgotten when it is closed');
    }

    public function test_a_purchase_it_does_not_lend_for_is_refused_with_its_own_reason(): void
    {
        Http::fake([self::CHECKOUT => Http::response([
            'id' => 'ses-1',
            'status' => 'rejected',
            'payment' => $this->payment('CREATED'),
            'configuration' => ['available_products' => [], 'products' => ['installments' => ['rejection_reason' => 'order_amount_too_high']]],
        ])]);

        $outcome = $this->tabby()->start($this->anIntent(), 'ext-1');

        $this->assertSame([AttemptStatus::Failed, 'order_amount_too_high', null], [$outcome->status, $outcome->errorCode, $outcome->redirectUrl]);
    }

    public function test_a_customer_without_an_email_address_is_not_put_before_it(): void
    {
        $outcome = $this->tabby()->start($this->anIntent(email: null), 'ext-1');

        $this->assertSame([AttemptStatus::Failed, 'the_customer_gave_no_email_address'], [$outcome->status, $outcome->errorCode]);
        Http::assertNothingSent();
    }

    /** What it writes about a refusal may repeat what it was sent, and that is a person. */
    public function test_a_request_it_turns_down_is_written_down_without_the_person(): void
    {
        Http::fake([self::CHECKOUT => Http::response(['status' => 'error', 'errorType' => 'bad_data', 'error' => 'buyer buyer@example.test with +96550001234 is not valid'], 400)]);

        $outcome = $this->tabby()->start($this->anIntent(), 'ext-1');

        $this->assertSame([AttemptStatus::Failed, 'bad_data'], [$outcome->status, $outcome->errorCode]);
        $this->assertStringContainsString('is not valid', $outcome->errorMessage);
        $this->assertStringNotContainsString('buyer@example.test', $outcome->errorMessage);
        $this->assertStringNotContainsString('50001234', $outcome->errorMessage);
        $this->assertSame([], $this->logged);
    }

    /** @return array<string, array{Closure}> */
    public static function answersThatSayNothing(): array
    {
        return [
            'the connection broke' => [static fn () => Http::failedConnection('cURL error 28 for https://api.tabby.ai buyer@example.test')],
            'its server failed' => [static fn () => Http::response('<html>buyer@example.test</html>', 502)],
            'it is still at work on the same thing' => [static fn () => Http::response(['error' => 'buyer@example.test'], 409)],
            'it was asked too often' => [static fn () => Http::response([], 429)],
            'it points somewhere else' => [static fn () => Http::response('', 302, ['Location' => 'https://elsewhere.example/'])],
        ];
    }

    #[DataProvider('answersThatSayNothing')]
    public function test_nobody_knows_what_became_of_a_request_without_an_answer(Closure $answer): void
    {
        Http::fake(['*' => $answer()]);
        $tabby = $this->tabby();

        foreach ([
            'a start' => fn () => $tabby->start($this->anIntent(), 'ext-1'),
            'a capture' => fn () => $tabby->capture('pay-1', '10.000', 'KWD', 'key-1'),
            'a refund' => fn () => $tabby->refund('pay-1', '10.000', 'KWD', 'key-1'),
            'a question' => fn () => $tabby->read('pay-1'),
            'a search' => fn () => $tabby->find('ext-1'),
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
            $this->assertMatchesRegularExpression('/^warning bnpl\.a_provider_gave_no_answer \{"provider":"tabby","status":(\d{3}|null)\}$/', $line);
        }
    }

    // ---- a payment is read -------------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: list<string>, 2: AttemptStatus, 3: ?string}> its word, what it says was taken, ours, and how much of it */
    public static function whatAPaymentCanBe(): array
    {
        return [
            'the customer is still at its page' => ['CREATED', [], AttemptStatus::Pending, null],
            'promised' => ['AUTHORIZED', [], AttemptStatus::Authorised, null],
            'promised, and taken in part' => ['AUTHORIZED', ['20.000', '5.250'], AttemptStatus::PartlyCaptured, '25.250'],
            'taken whole' => ['CLOSED', ['20.000', '35.000'], AttemptStatus::Captured, '55.000'],
            'taken in part, and the rest given up' => ['CLOSED', ['20.000'], AttemptStatus::Cancelled, '20.000'],
            'given up' => ['CLOSED', [], AttemptStatus::Cancelled, null],
            'never finished' => ['EXPIRED', [], AttemptStatus::Expired, null],
            'not approved' => ['REJECTED', [], AttemptStatus::Failed, null],
        ];
    }

    #[DataProvider('whatAPaymentCanBe')]
    public function test_what_it_says_of_a_payment_is_read_from_the_money_and_not_from_the_word_alone(string $word, array $taken, AttemptStatus $status, ?string $inAll): void
    {
        $captures = array_map(fn (string $amount): array => $this->movement($amount, "key-{$amount}"), $taken);
        Http::fake([self::A_PAYMENT => Http::response($this->payment($word, ['captures' => $captures]))]);

        $outcome = $this->tabby()->read('pay-1');

        $this->assertSame([$status, 'pay-1', '55.000', 'KWD', $inAll], [$outcome->status, $outcome->providerReference, $outcome->amount, $outcome->currency, $outcome->capturedAmount]);
        $this->assertSame([['GET', self::A_PAYMENT, []]], $this->whatWasSent());
    }

    /** @return array<string, array{array<string, mixed>|string, int}> */
    public static function answersNobodyCanRead(): array
    {
        return [
            'a word it has never said' => [['id' => 'pay-1', 'status' => 'SOMETHING_NEW', 'amount' => '55.000', 'currency' => 'KWD'], 200],
            'no such payment' => [['error' => 'not found'], 404],
            'a page instead of an answer' => ['<html>maintenance</html>', 200],
            'a capture without an amount' => [['id' => 'pay-1', 'status' => 'CLOSED', 'amount' => '55.000', 'currency' => 'KWD', 'captures' => [['id' => 'c-1']]], 200],
        ];
    }

    /** @param array<string, mixed>|string $body */
    #[DataProvider('answersNobodyCanRead')]
    public function test_an_answer_nobody_can_read_is_no_answer(array|string $body, int $status): void
    {
        Http::fake([self::A_PAYMENT => Http::response($body, $status)]);

        $this->expectException(ProviderUnavailable::class);
        $this->tabby()->read('pay-1');
    }

    // ---- a payment is found by our own name for it -------------------------------------------------------------------------------

    public function test_a_payment_whose_start_was_never_answered_is_found_among_those_of_its_minutes(): void
    {
        $this->travelTo(Carbon::parse('2026-12-24 10:00:00', 'UTC'));
        $this->anAttempt(overrides: ['external_identifier' => 'ext-9', 'provider_reference' => null]);
        $others = array_map(fn (int $number): array => $this->payment('AUTHORIZED', ['id' => "pay-{$number}", 'order' => ['reference_id' => "ext-of-another-{$number}"]]), range(1, 20));
        Http::fake([self::PAYMENTS . '*' => Http::sequence()
            ->push(['payments' => $others])
            ->push(['payments' => [$this->payment('AUTHORIZED', ['id' => 'pay-99', 'order' => ['reference_id' => 'ext-9']])]])]);

        $outcome = $this->tabby()->find('ext-9');

        $this->assertSame([AttemptStatus::Authorised, 'pay-99'], [$outcome->status, $outcome->providerReference]);
        $around = ['created_at__gte' => '2026-12-24T09:45:00Z', 'created_at__lte' => '2026-12-24T10:15:00Z', 'limit' => '20'];
        $asked = array_map(static function (array $request): array {
            parse_str((string) parse_url($request[1], PHP_URL_QUERY), $query);

            return $query;
        }, $this->whatWasSent());
        $this->assertSame([$around + ['offset' => '0'], $around + ['offset' => '20']], $asked);
    }

    public function test_one_that_is_not_among_them_was_never_promised(): void
    {
        $this->anAttempt(overrides: ['external_identifier' => 'ext-9', 'provider_reference' => null]);
        Http::fake([self::PAYMENTS . '*' => Http::response(['payments' => [$this->payment('AUTHORIZED')]])]);

        $outcome = $this->tabby()->find('ext-9');

        $this->assertSame([AttemptStatus::Failed, 'not_found'], [$outcome->status, $outcome->errorCode]);
    }

    public function test_a_shop_with_more_payments_in_those_minutes_than_anybody_reads_is_asked_again_later(): void
    {
        $this->anAttempt(overrides: ['external_identifier' => 'ext-9', 'provider_reference' => null]);
        Http::fake([self::PAYMENTS . '*' => Http::response(['payments' => array_fill(0, 20, $this->payment('AUTHORIZED'))])]);

        $this->assertSame(AttemptStatus::Pending, $this->tabby()->find('ext-9')->status);
        Http::assertSentCount(25);
    }

    // ---- money moves -------------------------------------------------------------------------------------------------------------

    public function test_a_capture_and_a_refund_carry_our_key_and_are_known_by_it(): void
    {
        Http::fake([
            self::A_PAYMENT . '/captures' => Http::response($this->payment('AUTHORIZED', ['captures' => [$this->movement('5.000', 'before', 'cap-0'), $this->movement('20.000', 'key-1', 'cap-1')]])),
            self::A_PAYMENT . '/refunds' => Http::response($this->payment('CLOSED', ['refunds' => [$this->movement('12.345', 'key-2', 'ref-1')]])),
        ]);
        $tabby = $this->tabby();

        $this->assertEquals(new BnplProviderOutcome(AttemptStatus::PartlyCaptured, providerReference: 'cap-1', amount: '20.000'), $tabby->capture('pay-1', '20.000', 'KWD', 'key-1'));
        $this->assertEquals(new BnplProviderOutcome(AttemptStatus::Captured, providerReference: 'ref-1', amount: '12.345'), $tabby->refund('pay-1', '12.345', 'KWD', 'key-2', 'A line was missing'));

        $this->assertSame([
            ['POST', self::A_PAYMENT . '/captures', ['amount' => '20.000', 'reference_id' => 'key-1']],
            ['POST', self::A_PAYMENT . '/refunds', ['amount' => '12.345', 'reference_id' => 'key-2', 'reason' => 'A line was missing']],
        ], $this->whatWasSent());
    }

    public function test_a_movement_it_neither_refuses_nor_lists_is_asked_about_later(): void
    {
        Http::fake([self::A_PAYMENT . '/*' => Http::response($this->payment('AUTHORIZED'))]);
        $tabby = $this->tabby();

        $this->assertSame(AttemptStatus::Pending, $tabby->capture('pay-1', '20.000', 'KWD', 'key-1')->status);
        $this->assertSame(AttemptStatus::Pending, $tabby->refund('pay-1', '20.000', 'KWD', 'key-1')->status);
    }

    public function test_what_it_refuses_to_do_is_a_no_with_its_reason(): void
    {
        Http::fake([self::A_PAYMENT . '/*' => Http::response(['status' => 'error', 'errorType' => 'not_allowed', 'error' => 'payment is not closed'], 403)]);
        $tabby = $this->tabby();

        foreach ([$tabby->capture('pay-1', '20.000', 'KWD', 'key-1'), $tabby->refund('pay-1', '20.000', 'KWD', 'key-1')] as $outcome) {
            $this->assertSame([AttemptStatus::Failed, 'not_allowed', 'payment is not closed'], [$outcome->status, $outcome->errorCode, $outcome->errorMessage]);
        }
    }

    public function test_what_became_of_a_request_that_was_never_answered_is_found_by_its_key(): void
    {
        Http::fake([self::A_PAYMENT => Http::response($this->payment('CLOSED', [
            'captures' => [$this->movement('55.000', 'key-1', 'cap-1')],
            'refunds' => [$this->movement('10.000', 'key-2', 'ref-1')],
        ]))]);
        $tabby = $this->tabby();

        $this->assertSame('cap-1', $tabby->readOperation('pay-1', Operation::Capture, 'key-1')->providerReference);
        $this->assertSame('ref-1', $tabby->readOperation('pay-1', Operation::Refund, 'key-2')->providerReference);
        $this->assertSame('not_found', $tabby->readOperation('pay-1', Operation::Capture, 'key-2')->errorCode, 'a refund is no capture');
        $this->assertSame('nothing_was_given_up', $tabby->readOperation('pay-1', Operation::Cancel, 'key-3')->errorCode, 'and one that was taken whole was not given up');
    }

    // ---- a promise is given up ---------------------------------------------------------------------------------------------------

    /** @return array<string, array{list<string>}> */
    public static function whatWasTakenBeforeIt(): array
    {
        return ['nothing was taken' => [[]], 'a part was taken' => [['20.000']]];
    }

    /** @param list<string> $taken */
    #[DataProvider('whatWasTakenBeforeIt')]
    public function test_a_promise_is_given_up_by_closing_it(array $taken): void
    {
        $captures = array_map(fn (string $amount): array => $this->movement($amount, 'key-0'), $taken);
        Http::fake([
            self::A_PAYMENT => Http::response($this->payment('AUTHORIZED', ['captures' => $captures])),
            self::A_PAYMENT . '/close' => Http::response($this->payment('CLOSED', ['captures' => $captures])),
        ]);

        $this->assertSame(AttemptStatus::Cancelled, $this->tabby()->cancel('pay-1', 'key-1')->status);
        $this->assertSame(['POST', self::A_PAYMENT . '/close', []], $this->whatWasSent()[1]);
    }

    public function test_a_customer_who_is_still_at_its_page_is_stopped_by_closing_the_page(): void
    {
        Http::fake([
            self::CHECKOUT => Http::response($this->anOpenVisit()),
            self::A_PAYMENT => Http::response($this->payment('CREATED')),
            self::CHECKOUT . '/ses-1/cancel' => Http::response(['status' => 'expired']),
        ]);
        $tabby = $this->tabby();
        $this->assertSame('the_customer_is_still_at_the_page', $tabby->cancel('pay-1', 'key-1')->errorCode, 'a page nobody remembers closes by itself');

        $tabby->start($this->anIntent(), 'ext-1');

        $this->assertSame(AttemptStatus::Cancelled, $tabby->cancel('pay-1', 'key-1')->status);
        $this->assertSame('POST', $this->theLastRequest()->method());
        $this->assertSame(self::CHECKOUT . '/ses-1/cancel', $this->theLastRequest()->url());
    }

    public function test_one_that_was_taken_whole_is_not_given_up_and_nothing_is_asked_for(): void
    {
        Http::fake([self::A_PAYMENT => Http::response($this->payment('CLOSED', ['captures' => [$this->movement('55.000', 'key-0')]]))]);

        $this->assertSame('nothing_was_given_up', $this->tabby()->cancel('pay-1', 'key-1')->errorCode);
        Http::assertSentCount(1);
    }

    // ---- whose account it is ------------------------------------------------------------------------------------------------------

    public function test_each_country_is_asked_at_its_own_servers_with_its_own_key(): void
    {
        Http::fake(['*' => Http::response($this->payment('AUTHORIZED'))]);
        $this->tabby('AE')->read('pay-1');
        $this->theAdapterOf($this->account('SA', secrets: ['secret_key' => 'sk_test_of-saudi'] + self::SECRETS))->read('pay-1');

        $this->assertSame(
            [['https://api.tabby.ai/api/v2/payments/pay-1', 'Bearer sk_test_of-kuwait'], ['https://api.tabby.sa/api/v2/payments/pay-1', 'Bearer sk_test_of-saudi']],
            Http::recorded()->map(static fn (array $exchange): array => [$exchange[0]->url(), $exchange[0]->header('Authorization')[0]])->all(),
        );
    }

    /** Its trial and its real money have one address and are told apart by the key alone. */
    public function test_an_account_that_holds_the_key_of_the_other_environment_is_not_spoken_through(): void
    {
        $this->assertNull($this->theAdapterOf($this->account(environment: 'live')), 'a live account with a test key would take nobody\'s money');
        $this->assertNull($this->theAdapterOf($this->account('AE', secrets: ['secret_key' => 'sk_of-real-money'] + self::SECRETS)), 'and a trial with a live one would take a customer\'s');
        $this->assertNotNull($this->theAdapterOf($this->account('BH', 'live', ['secret_key' => 'sk_of-real-money'] + self::SECRETS)));

        $this->assertNull($this->theAdapterOf($this->account('QA', secrets: array_diff_key(self::SECRETS, ['merchant_id' => 1]))), 'nor is one without its merchant code');
        foreach ($this->logged as $line) {
            $this->assertStringNotContainsString('sk_', $line);
        }
    }

    // ---- what it says by itself ---------------------------------------------------------------------------------------------------

    public function test_a_delivery_is_taken_for_its_own_only_with_the_secret_of_the_account(): void
    {
        $body = $this->payment('authorized');
        $tabby = $this->tabby();

        $this->assertTrue($tabby->vouchesFor($this->aDelivery($body, ['X-Webhook-Secret' => 'said-at-registration'])));
        $this->assertFalse($tabby->vouchesFor($this->aDelivery($body, ['X-Webhook-Secret' => 'said-at-Registration'])));
        $this->assertFalse($tabby->vouchesFor($this->aDelivery($body)));

        $withNoSecret = $this->theAdapterOf($this->account('AE', secrets: array_diff_key(self::SECRETS, ['webhook_secret' => 1])));
        $this->assertFalse($withNoSecret->vouchesFor($this->aDelivery($body)), 'an account that holds none vouches for no delivery');
        $this->assertFalse($withNoSecret->vouchesFor($this->aDelivery($body, ['X-Webhook-Secret' => ''])));
    }

    public function test_a_delivery_names_the_payment_it_is_about_and_nothing_else_of_it_is_read(): void
    {
        $tabby = $this->tabby();

        $notice = $tabby->paymentNamedIn($this->aDelivery($this->payment('authorized')));
        $this->assertSame(['ext-1', 'pay-1'], [$notice->externalIdentifier, $notice->providerReference]);
        $this->assertNull($tabby->paymentNamedIn($this->aDelivery(['hello' => 'there'])));
        Http::assertNothingSent();
    }
}
