<?php

namespace Tests\Feature\PaymentEngine\Gateways;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentNotice;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\Gateways\FindsAttempts;
use App\Services\Payments\Gateways\Notifications\NotificationsDoor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\Payments\AttemptsOnPaper;
use Tests\Support\Payments\ProviderThatWrites;
use Tests\TestCase;

/**
 * The one door for the notifications of every connector: whose account, whether the delivery is authentic, which payment, and what the provider answers when
 * it is asked. A delivery that is forged, late, early, repeated or for another account is each tried here.
 */
class ANotificationComesInByOneDoorTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;

    private const GATEWAY = 'stripe';

    private const SECRET = 'the-secret-of-kuwait';

    private const OTHER_SECRET = 'the-secret-of-bahrain';

    private AttemptsOnPaper $attempts;

    private ProviderThatWrites $provider;

    private PaymentGatewayAccount $account;

    private PaymentGatewayAccount $another;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheCompanyAndAccountTables();
        $this->turnCompanyAccountsOn();
        Schema::dropIfExists('payment_notices');
        $this->migration()->up();

        $this->account = $this->accountWithASecret(country: 'KW', token: 'token-of-kuwait', secret: self::SECRET);
        $this->another = $this->accountWithASecret(country: 'BH', token: 'token-of-bahrain', secret: self::OTHER_SECRET);
        $this->attempts = new AttemptsOnPaper();
        $this->provider = new ProviderThatWrites(gateway: self::GATEWAY);
        $this->app->instance(PaymentAttempts::class, $this->attempts);
        $this->app->instance(FindsAttempts::class, $this->attempts);
        $this->app->instance(PaymentConnectors::class, $this->connectors());
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_notices');
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    public function test_what_the_provider_answers_is_told_to_the_engine_and_not_what_the_body_says(): void
    {
        $attempt = $this->anAttempt(reference: 'pay_1', units: 12345);

        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1', 'state' => 'collected', 'units' => 1])->assertOk()->assertExactJson(['success' => true]);

        $this->assertSame([['account' => $this->account->id, 'reference' => 'pay_1']], $this->provider->asked);
        $this->assertSame(12345, $this->attempts->heard[0]->units);
        $this->assertSame([$attempt->id => 1], $this->attempts->settled);
        $this->assertSame(PaymentNotice::HEARD, $this->theNotice()->state);
    }

    public function test_the_same_notification_ten_times_is_one_notice_and_settles_once(): void
    {
        $attempt = $this->anAttempt(reference: 'pay_1');

        foreach (range(1, 10) as $ignored) {
            $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1'])->assertOk();
        }

        $this->assertSame([$attempt->id => 1], $this->attempts->settled);
        $this->assertSame(10, $this->theNotice()->deliveries);
    }

    public function test_two_deliveries_at_once_settle_once_and_the_one_that_fails_does_not_undo_the_other(): void
    {
        $attempt = $this->anAttempt(reference: 'pay_1');
        $body = ['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1'];
        $inside = false;
        $this->provider->answers = function (Attempt $asked) use (&$inside, $body): ProviderAnswer {
            if (!$inside) {
                $inside = true;
                $this->delivers($body)->assertOk();
                throw new RuntimeException('the line was cut');
            }

            return new ProviderAnswer(state: PaymentState::COLLECTED, reference: $asked->providerReference);
        };

        $this->delivers($body)->assertOk();

        $this->assertSame([$attempt->id => 1], $this->attempts->settled);
        $this->assertSame(PaymentNotice::HEARD, $this->theNotice()->state);
    }

    public function test_a_late_word_of_an_older_state_changes_nothing_that_is_settled(): void
    {
        $attempt = $this->anAttempt(reference: 'pay_1');
        $this->delivers(['event' => 'paid', 'id' => 'evt_2', 'payment' => 'pay_1'])->assertOk();
        $this->delivers(['event' => 'opened', 'id' => 'evt_1', 'payment' => 'pay_1', 'state' => 'waiting'])->assertOk();

        $this->assertSame(PaymentState::COLLECTED, $this->attempts->attempts[$attempt->id]->state);
        $this->assertSame([$attempt->id => 1], $this->attempts->settled);
    }

    public function test_one_that_comes_before_its_payment_is_known_waits_and_is_heard_again(): void
    {
        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1'])->assertOk();
        $this->assertSame([PaymentNotice::WAITING, 'no_attempt_yet'], [$this->theNotice()->state, $this->theNotice()->waits_for]);
        $this->assertSame([], $this->provider->asked);

        $attempt = $this->anAttempt(reference: 'pay_1');
        $this->artisan('payments:hear-notices-again')->expectsOutputToContain('0 heard, 0 still waiting')->assertSuccessful();
        $this->travel(16)->minutes();
        $this->artisan('payments:hear-notices-again')->expectsOutputToContain('1 heard, 0 still waiting')->assertSuccessful();

        $this->assertSame([$attempt->id => 1], $this->attempts->settled);
        $this->assertSame(PaymentNotice::HEARD, $this->theNotice()->state);
    }

    /** The answer to the start was lost, so the attempt has no reference of the provider: it is found by our own and asked about by theirs. */
    public function test_an_attempt_whose_start_was_cut_off_is_found_by_our_own_reference(): void
    {
        $attempt = $this->anAttempt(reference: null);
        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1', 'ours' => $attempt->id])->assertOk();

        $this->assertSame('pay_1', $this->provider->asked[0]['reference']);
        $this->assertSame('pay_1', $this->attempts->attempts[$attempt->id]->providerReference);

        $known = $this->anAttempt(reference: 'pay_2');
        $this->delivers(['event' => 'paid', 'id' => 'evt_2', 'payment' => 'pay_of_somebody', 'ours' => $known->id])->assertOk();
        $this->assertSame('pay_2', $this->provider->asked[1]['reference'], 'a reference that is known is never replaced by a delivery');
    }

    public function test_a_question_that_was_cut_off_is_asked_again_and_is_no_failure(): void
    {
        $attempt = $this->anAttempt(reference: 'pay_1');
        $this->provider->answers = static fn (): ProviderAnswer => new ProviderAnswer(state: PaymentState::UNKNOWN);
        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1'])->assertOk();
        $this->assertSame('not_known_yet', $this->theNotice()->waits_for);

        $this->provider->answers = static fn () => throw new RuntimeException('the line was cut, and here is the-secret-of-kuwait');
        app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0);
        $this->assertSame([PaymentNotice::WAITING, 'failed', 2], [$this->theNotice()->state, $this->theNotice()->waits_for, $this->theNotice()->tries]);

        $this->provider->answers = null;
        $this->assertSame(['heard' => 1, 'kept' => 0], app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0));
        $this->assertSame([$attempt->id => 1], $this->attempts->settled);
    }

    public function test_a_notice_nobody_can_match_is_given_up_and_left_for_a_person(): void
    {
        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_of_another_shop'])->assertOk();
        PaymentNotice::query()->update(['tries' => 199]);

        app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0);

        $this->assertSame([PaymentNotice::GIVEN_UP, 'no_attempt_yet'], [$this->theNotice()->state, $this->theNotice()->waits_for]);
        $this->assertSame(['heard' => 0, 'kept' => 0], app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0));
    }

    public function test_a_forged_delivery_leaves_nothing_behind(): void
    {
        $this->anAttempt(reference: 'pay_1');
        $body = (string) json_encode(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1']);
        $right = ProviderThatWrites::signature(body: $body, secret: self::SECRET);

        foreach ([null, '', 'made-up', ProviderThatWrites::signature(body: $body, secret: self::OTHER_SECRET), ProviderThatWrites::signature(body: $body, secret: '')] as $signature) {
            $this->posts(body: $body, signature: $signature)->assertStatus(401)->assertExactJson(['success' => false]);
        }
        $this->posts(body: $body . ' ', signature: $right)->assertStatus(401);
        $this->posts(body: $body, signature: $right, token: 'token-of-nobody')->assertStatus(401);
        $this->posts(body: $body, signature: $right, gateway: 'paypal')->assertStatus(401);
        $this->posts(body: str_repeat('x', 65537), signature: $right)->assertStatus(413);

        $this->nothingHappened();
    }

    public function test_an_authentic_delivery_of_one_company_moves_no_payment_of_another(): void
    {
        $attempt = $this->anAttempt(reference: 'pay_1');
        $body = (string) json_encode(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_9', 'ours' => $attempt->id]);

        $this->posts(body: $body, signature: ProviderThatWrites::signature(body: $body, secret: self::OTHER_SECRET), token: 'token-of-bahrain')->assertStatus(401);

        $this->nothingHappened();
    }

    /** Two merchants of one provider may be given the same number. */
    public function test_the_same_reference_at_two_accounts_is_two_payments(): void
    {
        $here = $this->anAttempt(reference: 'pay_1');
        $there = $this->anAttempt(reference: 'pay_1', account: $this->another);
        $body = (string) json_encode(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1']);

        $this->posts(body: $body, signature: ProviderThatWrites::signature(body: $body, secret: self::OTHER_SECRET), token: 'token-of-bahrain')->assertOk();
        $this->assertSame([$there->id => 1], $this->attempts->settled);

        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1'])->assertOk();
        $this->assertSame([$there->id => 1, $here->id => 1], $this->attempts->settled);
        $this->assertSame(2, PaymentNotice::query()->count());
    }

    /** A provider that cannot be asked is believed by its signed word, and the word is the same when it is heard again. */
    public function test_a_provider_that_cannot_be_asked_is_heard_by_its_own_word_also_later(): void
    {
        $this->provider->capabilities = [PaymentCapability::NOTIFICATION];
        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1', 'state' => 'collected', 'units' => 12345, 'currency' => 'KWD', 'fee' => '0.120', 'words' => 'Paid by Noura'])->assertOk();
        $this->assertStringNotContainsString('Noura', (string) json_encode(DB::table('payment_notices')->get()));

        $this->anAttempt(reference: 'pay_1');
        app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0);

        $this->assertSame([], $this->provider->asked);
        $heard = $this->attempts->heard[0];
        $this->assertSame([PaymentState::COLLECTED, 'pay_1', 12345, 'KWD', ['fee' => '0.120']], [$heard->state, $heard->reference, $heard->units, $heard->currency, $heard->keep]);

        $this->delivers(['event' => 'looked_at', 'id' => 'evt_2', 'payment' => 'pay_1'])->assertOk();
        $this->assertCount(1, $this->attempts->heard);
        $this->assertSame('nothing_was_said', PaymentNotice::query()->where('event_id', 'evt_2')->value('waits_for'));
    }

    public function test_a_notice_of_a_refund_is_kept_and_not_read_as_a_payment(): void
    {
        $this->anAttempt(reference: 'pay_1');
        $this->delivers(['event' => 'refunded', 'id' => 'evt_1', 'payment' => 'pay_1', 'refund' => 'ref_1'])->assertOk();
        app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0);

        $this->assertSame([], $this->provider->asked);
        $this->assertSame([], $this->attempts->heard);
        $this->assertSame(PaymentNotice::WAITING_FOR_REFUNDS, $this->theNotice()->state);
    }

    public function test_a_delivery_about_no_payment_is_taken_and_forgotten(): void
    {
        $this->delivers(['hello' => 'are you there'])->assertOk();

        $this->nothingHappened();
    }

    public function test_a_notice_that_cannot_be_kept_is_asked_for_again(): void
    {
        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => str_repeat('9', 192)])->assertStatus(500);

        $this->nothingHappened();
    }

    public function test_nothing_of_the_delivery_is_kept_but_where_to_look(): void
    {
        $this->anAttempt(reference: 'pay_1');
        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1', 'customer' => 'Noura', 'card' => '4111111111111111', 'email' => 'noura@example.com'])->assertOk();

        $kept = (string) json_encode(DB::table('payment_notices')->get());
        foreach (['Noura', '4111', 'example.com', self::SECRET, 'token-of-kuwait'] as $word) {
            $this->assertStringNotContainsString($word, $kept);
        }
    }

    public function test_the_door_is_closed_while_nothing_is_switched_on(): void
    {
        $body = (string) json_encode(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1']);
        $signature = ProviderThatWrites::signature(body: $body, secret: self::SECRET);

        config(['gcc.storefronts.payment_accounts.enabled' => false]);
        $this->forgetWhatWasRemembered();
        $this->posts(body: $body, signature: $signature)->assertStatus(401);

        config(['gcc.storefronts.payment_accounts.enabled' => true]);
        $this->forgetWhatWasRemembered();
        $this->provider->capabilities = [PaymentCapability::READ_STATE];
        $this->posts(body: $body, signature: $signature)->assertStatus(401);
        $this->nothingHappened();

        $this->app->offsetUnset(PaymentConnectors::class);
        DB::enableQueryLog();
        $this->posts(body: $body, signature: $signature)->assertStatus(401);
        $this->artisan('payments:hear-notices-again')->expectsOutputToContain('Nothing was heard')->assertSuccessful();
        $this->assertSame([], array_filter(DB::getQueryLog(), static fn (array $asked): bool => str_contains($asked['query'], 'payment_')));
    }

    public function test_the_migration_can_be_run_twice_and_taken_back(): void
    {
        $this->migration()->up();
        $this->assertTrue(Schema::hasTable('payment_notices'));
        $this->migration()->down();
        $this->migration()->down();
        $this->assertFalse(Schema::hasTable('payment_notices'));

        $this->assertFalse(app(NotificationsDoor::class)->isOpen());
        $this->delivers(['event' => 'paid', 'id' => 'evt_1', 'payment' => 'pay_1'])->assertStatus(401);
        $this->migration()->up();
    }

    private function nothingHappened(): void
    {
        $this->assertSame(0, PaymentNotice::query()->count());
        $this->assertSame([], $this->provider->asked);
        $this->assertSame([], $this->attempts->heard);
    }

    private function theNotice(): PaymentNotice
    {
        return PaymentNotice::query()->sole();
    }

    private function delivers(array $said): TestResponse
    {
        $body = (string) json_encode($said);

        return $this->posts(body: $body, signature: ProviderThatWrites::signature(body: $body, secret: self::SECRET));
    }

    private function posts(string $body, ?string $signature, string $token = 'token-of-kuwait', string $gateway = self::GATEWAY): TestResponse
    {
        return $this->call(
            method: 'POST',
            uri: "/api/payments/notifications/{$gateway}/{$token}",
            server: ['CONTENT_TYPE' => 'application/json', ...($signature === null ? [] : ['HTTP_X_SIGNATURE' => $signature])],
            content: $body,
        );
    }

    private function accountWithASecret(string $country, string $token, string $secret): PaymentGatewayAccount
    {
        return $this->anAccountFor(
            country: $country,
            secrets: ['api_key' => "key-of-{$country}", 'published_key' => "page-key-of-{$country}", GatewayAccountSecrets::WEBHOOK_SECRET => $secret],
            gateway: self::GATEWAY,
            webhookToken: $token,
        );
    }

    private function anAttempt(?string $reference, ?int $units = 1000, ?PaymentGatewayAccount $account = null): Attempt
    {
        $account ??= $this->account;
        $attempt = new Attempt(
            id: (string) Str::uuid(),
            paymentRequestId: (string) Str::uuid(),
            orderGroupId: 1001,
            route: new FrozenRoute(
                market: $account->storefront_country,
                company: null,
                gateway: self::GATEWAY,
                accountId: $account->id,
                assignmentId: null,
                externalMerchant: null,
                region: null,
                environment: 'test',
                credentialsVersion: null,
                settlementProfileId: null,
                settingsVersion: 1,
                amount: '12.345',
                currency: 'KWD',
                units: $units,
                channel: 'web',
            ),
            state: PaymentState::SENT,
            providerReference: $reference,
        );

        return $this->attempts->attempts[$attempt->id] = $attempt;
    }

    private function connectors(): PaymentConnectors
    {
        return new class($this->provider, self::GATEWAY) implements PaymentConnectors {
            public function __construct(private readonly ProviderThatWrites $provider, private readonly string $gateway)
            {
            }

            public function all(): array
            {
                return [$this->gateway => $this->provider->describe()];
            }

            public function describe(string $key): ?GatewayDescription
            {
                return $this->all()[$key] ?? null;
            }

            public function connector(string $key): ?PaymentConnector
            {
                return $key === $this->gateway ? $this->provider : null;
            }
        };
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_08_03_100000_create_payment_notices_table.php');
    }
}
