<?php

namespace Tests\Feature\PaymentEngine\Gateways;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentNotice;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Gateways\Notifications\NotificationsDoor;
use App\Services\Payments\Gateways\Notifications\PaymentNotices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnector;
use Tests\TestCase;

/**
 * The one door for the notifications of every connector, on the engine itself: whose account, whether the delivery is authentic, and what the provider
 * answers when it is asked. A delivery that is forged, late, early, repeated, cut off or for another account is each tried here.
 */
class ANotificationComesInByOneDoorTest extends TestCase
{
    use BuildsPaymentEngineWorld;

    private PaymentGatewayAccount $account;

    private PaymentGatewayAccount $another;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildThePaymentEngineWorld();
        Schema::dropIfExists('payment_notices');
        $this->migration()->up();
        $this->account = $this->aShopThatCollects();
        $this->another = $this->aMerchant(company: $this->aCompanyIn('KW'), country: 'KW', secrets: [FakeConnector::SECRET => 'the-key-of-kuwait']);
        CountsWhatWasPaidFor::$times = [];
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_notices');
        $this->dropThePaymentEngineWorld();

        parent::tearDown();
    }

    public function test_the_engine_gives_a_provider_the_address_of_this_door(): void
    {
        $address = app(NotificationAddress::class)->of(account: $this->account);

        $this->assertStringEndsWith("/api/payments/notifications/fake_pay/{$this->account->webhook_path_token}", $address);
    }

    public function test_a_payment_is_settled_by_what_the_provider_answers_and_not_by_the_delivery(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->delivers(attempt: $attempt)->assertOk()->assertExactJson(['success' => true]);
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state, 'nobody has paid yet, whatever was delivered');

        $this->fake->provider->collect($attempt->id);
        $this->delivers(attempt: $attempt, event: 'evt_2')->assertOk();

        $this->assertSettledOnce($attempt);
    }

    public function test_the_same_notification_ten_times_is_one_notice_and_settles_once(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->fake->provider->collect($attempt->id);

        foreach (range(1, 10) as $ignored) {
            $this->delivers(attempt: $attempt)->assertOk();
        }

        $this->assertSettledOnce($attempt);
        $this->assertSame([10, PaymentNotice::HEARD], [$this->theNotice()->deliveries, $this->theNotice()->state]);
    }

    public function test_one_that_failed_beside_one_that_was_heard_does_not_undo_it(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->fake->provider->collect($attempt->id);
        $this->fake->provider->isDown = true;
        $this->delivers(attempt: $attempt)->assertOk();
        $failing = $this->theNotice();

        $this->fake->provider->isDown = false;
        $this->delivers(attempt: $attempt)->assertOk();
        app(PaymentNotices::class)->waits(kept: $failing, reason: 'failed', mostTries: 200);

        $this->assertSame(PaymentNotice::HEARD, $this->theNotice()->state);
        $this->assertSettledOnce($attempt);
    }

    public function test_a_question_that_was_cut_off_is_no_failure_and_is_asked_again(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->fake->provider->collect($attempt->id);
        $this->fake->provider->isDown = true;
        $this->delivers(attempt: $attempt)->assertOk();
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state, 'nothing is known, which is no failure');

        $this->fake->provider->isDown = false;
        $this->travel(16)->minutes();
        $this->artisan('payments:follow-up')->assertSuccessful();

        $this->assertSettledOnce($attempt);
    }

    /** The answer to the start was lost, so the attempt has no reference of the provider until the notification brings it. */
    public function test_an_attempt_whose_start_was_cut_off_is_found_by_our_own_reference(): void
    {
        $this->fake->provider->losesTheNextAnswer = true;
        $attempt = $this->aPaymentAtTheProvider();
        $this->assertNull($attempt->providerReference);
        $this->fake->provider->collect($attempt->id);

        $this->posts(body: ['event' => 'evt_1', 'payment' => (string) array_key_first($this->fake->provider->payments), 'order' => $attempt->id])->assertOk();

        $this->assertSettledOnce($attempt);
    }

    public function test_one_that_comes_before_its_payment_is_known_waits_and_follow_up_hears_it(): void
    {
        $this->posts(body: ['event' => 'evt_1', 'payment' => '700001'])->assertOk();
        $this->assertSame([PaymentNotice::WAITING, 'no_attempt_yet'], [$this->theNotice()->state, $this->theNotice()->waits_for]);

        $attempt = $this->aPaymentAtTheProvider();
        $this->assertSame('700001', $attempt->providerReference);
        $this->fake->provider->collect($attempt->id);
        $this->travel(16)->minutes();
        $this->artisan('payments:follow-up')->assertSuccessful();

        $this->assertSame(PaymentNotice::HEARD, $this->theNotice()->state);
        $this->assertSettledOnce($attempt);
    }

    public function test_a_notice_nobody_can_match_is_given_up_and_left_for_a_person(): void
    {
        $this->posts(body: ['event' => 'evt_1', 'payment' => 'a-payment-of-another-shop'])->assertOk();
        PaymentNotice::query()->update(['tries' => 199]);

        app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0);

        $this->assertSame([PaymentNotice::GIVEN_UP, 'no_attempt_yet'], [$this->theNotice()->state, $this->theNotice()->waits_for]);
        $this->assertSame(['heard' => 0, 'kept' => 0], app(NotificationsDoor::class)->hearAgain(limit: 10, minutesSinceTheLastTry: 0));
    }

    public function test_a_forged_delivery_leaves_nothing_behind(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->fake->provider->collect($attempt->id);
        $asked = count($this->fake->provider->calls);
        $body = (string) json_encode(['event' => 'evt_1', 'payment' => $attempt->providerReference]);
        $right = FakeConnector::signature(body: $body, secret: 'a-made-up-key');

        foreach ([null, '', 'made-up', FakeConnector::signature(body: $body, secret: 'the-key-of-kuwait'), FakeConnector::signature(body: $body, secret: '')] as $signature) {
            $this->postsRaw(body: $body, signature: $signature)->assertStatus(401)->assertExactJson(['success' => false]);
        }
        $this->postsRaw(body: $body . ' ', signature: $right)->assertStatus(401);
        $this->postsRaw(body: $body, signature: $right, token: 'a-token-of-nobody')->assertStatus(401);
        $this->postsRaw(body: $body, signature: $right, token: strtoupper($this->account->webhook_path_token))->assertStatus(401);
        $this->postsRaw(body: $body, signature: $right, gateway: 'stripe')->assertStatus(401);
        $this->postsRaw(body: str_repeat('x', 65537), signature: $right)->assertStatus(413);

        $this->assertSame(0, PaymentNotice::query()->count());
        $this->assertCount($asked, $this->fake->provider->calls);
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
    }

    public function test_an_authentic_delivery_of_one_merchant_moves_no_payment_of_another(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->fake->provider->collect($attempt->id);
        $asked = count($this->fake->provider->calls);

        foreach ([['payment' => $attempt->providerReference], ['payment' => 'another', 'order' => $attempt->id]] as $said) {
            $body = (string) json_encode(['event' => 'evt_1', ...$said]);
            $this->postsRaw(body: $body, signature: FakeConnector::signature(body: $body, secret: 'the-key-of-kuwait'), token: $this->another->webhook_path_token)->assertOk();
        }

        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
        $this->assertCount($asked, $this->fake->provider->calls);
        $this->assertSame([], CountsWhatWasPaidFor::$times);
    }

    public function test_a_late_delivery_for_an_account_that_is_off_still_settles_what_it_took(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->fake->provider->collect($attempt->id);
        $this->account->forceFill(['status' => false])->save();
        $this->forgetWhatWasRemembered();

        $this->delivers(attempt: $attempt)->assertOk();

        $this->assertSettledOnce($attempt);
    }

    /** A provider that cannot be asked is believed by its signed word, and the word is the same when it is heard later. */
    public function test_what_a_notice_says_is_the_same_after_it_was_kept(): void
    {
        $says = new ProviderAnswer(state: PaymentState::COLLECTED, reference: 'p_1', units: 12345, currency: 'KWD', externalMerchant: 'M-1', ourReference: 'ours', said: 'Paid by Noura', keep: ['fee' => '0.120']);
        $notices = app(PaymentNotices::class);
        $kept = $notices->keep(account: $this->account, notice: new Notice(event: 'paid', eventId: 'evt_1', providerReference: 'p_1', ourReference: 'ours', says: $says));

        $again = $notices->asNotice(kept: $kept->fresh())->says;
        $this->assertSame(
            [$says->state, 'p_1', 12345, 'KWD', 'M-1', 'ours', ['fee' => '0.120']],
            [$again->state, $again->reference, $again->units, $again->currency, $again->externalMerchant, $again->ourReference, $again->keep],
        );
        $this->assertStringNotContainsString('Noura', (string) json_encode(DB::table('payment_notices')->get()));
    }

    public function test_a_notice_of_a_refund_reads_that_refund_and_no_payment(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->fake->provider->collect($attempt->id);
        $this->delivers(attempt: $attempt)->assertOk();
        $this->fake->provider->refundsAre = RefundState::WAITING;
        $refund = app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($attempt), amount: '10', askedAs: 'desk-1', by: 1));
        $this->assertSame(RefundState::WAITING, $refund->state);
        $this->thisConnectorSpeaksOfARefund(reference: $refund->provider_reference);

        $this->posts(body: ['refund' => 'waits still'])->assertOk();
        $this->assertSame('not_known_yet', PaymentNotice::query()->whereNotNull('refund_reference')->sole()->waits_for);

        $this->fake->provider->refunds[$refund->provider_reference]['state'] = RefundState::GIVEN_BACK;
        $this->posts(body: ['refund' => 'arrived'])->assertOk();

        $this->assertSame(RefundState::GIVEN_BACK, $refund->refresh()->state);
        $this->assertSame(PaymentNotice::HEARD, PaymentNotice::query()->whereNotNull('refund_reference')->sole()->state);
        $this->assertSettledOnce($attempt);
    }

    public function test_a_refund_of_another_merchant_is_neither_read_nor_changed(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->fake->provider->collect($attempt->id);
        $this->delivers(attempt: $attempt)->assertOk();
        $this->fake->provider->refundsAre = RefundState::WAITING;
        $refund = app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($attempt), amount: '10', askedAs: 'desk-1', by: 1));
        $this->thisConnectorSpeaksOfARefund(reference: $refund->provider_reference);
        $asked = count($this->fake->provider->calls);
        $body = '{"refund":"of another"}';

        $this->postsRaw(body: $body, signature: FakeConnector::signature(body: $body, secret: 'the-key-of-kuwait'), token: $this->another->webhook_path_token)->assertOk();

        $this->assertSame('no_refund_yet', PaymentNotice::query()->whereNotNull('refund_reference')->sole()->waits_for);
        $this->assertSame(RefundState::WAITING, $refund->refresh()->state);
        $this->assertCount($asked, $this->fake->provider->calls);
    }

    public function test_a_delivery_about_no_payment_is_taken_and_forgotten(): void
    {
        $this->posts(body: ['hello' => 'are you there'])->assertOk();

        $this->assertSame(0, PaymentNotice::query()->count());
    }

    public function test_a_notice_that_cannot_be_kept_is_asked_for_again(): void
    {
        $this->posts(body: ['event' => 'evt_1', 'payment' => str_repeat('9', 192)])->assertStatus(500);

        $this->assertSame(0, PaymentNotice::query()->count());
    }

    public function test_nothing_of_the_delivery_is_kept_but_where_to_look(): void
    {
        $this->posts(body: ['event' => 'evt_1', 'payment' => 'p_1', 'customer' => 'Noura', 'card' => '4111111111111111', 'email' => 'noura@example.com'])->assertOk();

        $kept = (string) json_encode(DB::table('payment_notices')->get());
        foreach (['Noura', '4111', 'example.com', 'a-made-up-key', $this->account->webhook_path_token] as $word) {
            $this->assertStringNotContainsString($word, $kept);
        }
    }

    public function test_the_door_is_closed_for_a_connector_that_declares_no_notifications(): void
    {
        $attempt = $this->aPaymentAtTheProvider();
        $this->connectors(new FakeConnector(
            described: ['capabilities' => [PaymentCapability::START, PaymentCapability::READ_STATE, PaymentCapability::SEVERAL_ACCOUNTS]],
            provider: $this->fake->provider,
        ));

        $this->delivers(attempt: $attempt)->assertStatus(401);
        $this->assertSame(0, PaymentNotice::query()->count());
    }

    public function test_a_shop_without_the_table_is_as_it_was_and_the_migration_can_be_taken_back(): void
    {
        $this->migration()->up();
        $this->migration()->down();
        $this->migration()->down();
        $this->assertFalse(Schema::hasTable('payment_notices'));

        $this->posts(body: ['event' => 'evt_1', 'payment' => 'p_1'])->assertStatus(401);
        $this->artisan('payments:hear-notices-again')->expectsOutputToContain('Nothing was heard')->assertSuccessful();
        $this->artisan('payments:follow-up')->assertSuccessful();
    }

    private function aPaymentAtTheProvider(): Attempt
    {
        $attempt = $this->anAttempt();
        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]));

        return $this->rowOf($attempt)->toAttempt();
    }

    private function assertSettledOnce(Attempt $attempt): void
    {
        $this->assertSame(PaymentState::COLLECTED, $this->rowOf($attempt)->state);
        $this->assertSame([$attempt->paymentRequestId => 1], CountsWhatWasPaidFor::$times);
    }

    private function theNotice(): PaymentNotice
    {
        return PaymentNotice::query()->sole();
    }

    private function delivers(Attempt $attempt, string $event = 'evt_1'): TestResponse
    {
        return $this->posts(body: ['event' => $event, 'payment' => $attempt->providerReference]);
    }

    private function posts(array $body): TestResponse
    {
        $raw = (string) json_encode($body);

        return $this->postsRaw(body: $raw, signature: FakeConnector::signature(body: $raw, secret: 'a-made-up-key'));
    }

    private function postsRaw(string $body, ?string $signature, ?string $token = null, string $gateway = FakeConnector::KEY): TestResponse
    {
        return $this->call(
            method: 'POST',
            uri: "/api/payments/notifications/{$gateway}/" . ($token ?? $this->account->webhook_path_token),
            server: ['CONTENT_TYPE' => 'application/json', ...($signature === null ? [] : ['HTTP_X_FAKE_SIGNATURE' => $signature])],
            content: $body,
        );
    }

    private function thisConnectorSpeaksOfARefund(string $reference): void
    {
        $connector = Mockery::mock(PaymentConnector::class);
        $connector->allows('describe')->andReturn($this->fake->describe());
        $connector->allows('vouchesFor')->andReturnUsing($this->fake->vouchesFor(...));
        $connector->allows('readRefund')->andReturnUsing($this->fake->readRefund(...));
        $connector->allows('noticeOf')->andReturn(new Notice(event: 'refunded', eventId: 'evt_9', providerReference: '700001', refundReference: $reference));
        $this->connectors($connector);
        Route::getRoutes()->getByName(NotificationAddress::ROUTE)->flushController();
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_08_03_100000_create_payment_notices_table.php');
    }
}
