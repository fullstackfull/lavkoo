<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplAuthorisation;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsBnplSchema;
use Tests\TestCase;

/**
 * An order is created only after the provider reports an AUTHORISED payment whose AMOUNT AND CURRENCY match the stored
 * payment (D2-09, second criterion).
 *
 * Four obligations, each with its own case below, and each failing closed:
 *
 *  1. the answer comes from the PROVIDER, read server-to-server -- a notification body is a hint that something
 *     happened and no evidence of what, and a platform that believed one would release an order for whatever amount
 *     the caller typed;
 *  2. the status is authorised or beyond, never before it. `Pending` is the provider still deciding, and an order
 *     released then is stock committed against a promise nobody made;
 *  3. the amount matches the frozen request, by exact decimal and with NO tolerance. On a three-decimal dinar order
 *     the difference between 10.234 and 10.23 is most of a dinar, and rounding it away is how an undercharge becomes
 *     invisible;
 *  4. the currency matches. A provider authorising 100 of something else has not authorised this payment.
 *
 * A mismatch is its own state, not a refusal: the promise is real, so it can be neither ignored nor acted on, and it
 * needs a person. The last two cases are the once-only half -- several deliveries of one notification create one
 * order, which is a conditional UPDATE in the database and not a check in a service.
 */
class ABnplOrderIsReleasedOnlyOnAMatchingAuthorisationTest extends TestCase
{
    use BuildsBnplSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBnplSchema();
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
    }

    /** An attempt that has been started and is waiting to hear, for 10.234 in a three-decimal currency. */
    private function anAttemptAwaitingAnAnswer(string $amount = '10.234', string $currency = 'KWD'): BnplPaymentAttempt
    {
        $paymentRequestId = (string) Str::uuid();

        DB::table('payment_requests')->insert([
            'id' => $paymentRequestId,
            'payment_amount' => $amount,
            'currency_code' => $currency,
            'payment_method' => 'tabby',
            'is_paid' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return BnplPaymentAttempt::query()->create([
            'provider' => 'tabby',
            'payment_request_id' => $paymentRequestId,
            'external_identifier' => 'ext-' . bin2hex(random_bytes(6)),
            'provider_reference' => 'prov-' . bin2hex(random_bytes(6)),
            'storefront_country' => 'KW',
            'requested_amount' => $amount,
            'requested_currency' => $currency,
            'status' => AttemptStatus::Pending->value,
            'mode' => 'test',
        ]);
    }

    /** @return array<string, array{BnplProviderOutcome, string, string, string}> answer, the status it comes to, taken, left to take */
    public static function moneyTakenWithThePromise(): array
    {
        $says = static fn (AttemptStatus $status, ?string $taken): BnplProviderOutcome => new BnplProviderOutcome(
            status: $status, amount: '10.234', currency: 'KWD', capturedAmount: $taken,
        );

        return [
            'all of it' => [$says(AttemptStatus::Captured, null), 'captured', '10.234', '0.000'],
            'all of it, in figures' => [$says(AttemptStatus::Captured, '10.234'), 'captured', '10.234', '0.000'],
            'a part of it' => [$says(AttemptStatus::PartlyCaptured, '3.234'), 'partly_captured', '3.234', '7.000'],
            'a part of it, called all' => [$says(AttemptStatus::Captured, '3.234'), 'partly_captured', '3.234', '7.000'],
        ];
    }

    #[DataProvider('moneyTakenWithThePromise')]
    public function test_what_was_taken_with_the_promise_is_recorded_as_the_capture_it_is(
        BnplProviderOutcome $answer,
        string $status,
        string $taken,
        string $left,
    ): void {
        $attempt = $this->anAttemptAwaitingAnAnswer();

        foreach (range(1, 2) as $ignored) {
            $this->authorisation()->verify($attempt, (new ABnplProviderDouble())->willAnswer($answer));
        }

        $attempt->refresh();
        $this->assertSame([$status, $taken, $left], [$attempt->status, $attempt->captured_amount, $attempt->capturableRemainder()]);
        $this->assertSame($taken, $attempt->operations()->sole()->amount);
        $this->assertTrue($this->authorisation()->claimRelease($attempt)['claimed']);
    }

    /** @return array<string, array{AttemptStatus, ?string}> */
    public static function moneyNobodyCouldSendBack(): array
    {
        return [
            'a part, and not how much' => [AttemptStatus::PartlyCaptured, null], 'a part that is no figure' => [AttemptStatus::PartlyCaptured, 'some'],
            'a part of nothing' => [AttemptStatus::PartlyCaptured, '0'], 'more than was promised' => [AttemptStatus::Captured, '10.235'],
        ];
    }

    #[DataProvider('moneyNobodyCouldSendBack')]
    public function test_money_taken_with_the_promise_that_cannot_be_counted_releases_nothing(AttemptStatus $status, ?string $taken): void
    {
        $attempt = $this->anAttemptAwaitingAnAnswer();
        $answer = new BnplProviderOutcome(status: $status, amount: '10.234', currency: 'KWD', capturedAmount: $taken);

        $this->authorisation()->verify($attempt, (new ABnplProviderDouble())->willAnswer($answer));

        $this->assertSame(
            ['mismatch', 'the_provider_took_money_and_did_not_say_how_much'],
            array_values($attempt->refresh()->only(['status', 'last_error_code'])),
        );
        $this->assertFalse($this->authorisation()->claimRelease($attempt)['claimed']);
    }

    private function authorisation(): BnplAuthorisation
    {
        return app(BnplAuthorisation::class);
    }

    public function test_a_matching_authorisation_is_recorded_and_may_release_the_order(): void
    {
        $attempt = $this->anAttemptAwaitingAnAnswer();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: $attempt->provider_reference,
            amount: '10.234',
            currency: 'KWD',
        ));

        $verified = $this->authorisation()->verify($attempt, $provider);

        $this->assertSame(1, $provider->timesAsked('read'), 'the answer is read from the provider, server to server');
        $this->assertSame(AttemptStatus::Authorised, $verified->statusEnum());
        $this->assertSame('10.234', $verified->authorised_amount, 'all three fils are kept');
        $this->assertSame('KWD', $verified->authorised_currency);
        $this->assertTrue($verified->statusEnum()->mayReleaseAnOrder());

        $claim = $this->authorisation()->claimRelease($verified);

        $this->assertTrue($claim['claimed']);
        $this->assertNotNull($verified->refresh()->released_at);
        $this->assertSame(1, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    /**
     * @param array{amount: ?string, currency: ?string, reason: string} $answer
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('answersThatDoNotMatch')]
    public function test_an_answer_that_does_not_match_the_request_releases_nothing(array $answer): void
    {
        $attempt = $this->anAttemptAwaitingAnAnswer();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: $attempt->provider_reference,
            amount: $answer['amount'],
            currency: $answer['currency'],
        ));

        $verified = $this->authorisation()->verify($attempt, $provider);

        $this->assertSame(AttemptStatus::Mismatch, $verified->statusEnum(), 'the promise is real and is not acted on');
        $this->assertSame($answer['reason'], $verified->last_error_code);
        $this->assertNull($verified->authorised_amount, 'nothing is recorded as authorised');

        $claim = $this->authorisation()->claimRelease($verified);

        $this->assertFalse($claim['claimed'], 'and no order is released');
        $this->assertNull($verified->refresh()->released_at);
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    /** @return array<string, array{0: array{amount: ?string, currency: ?string, reason: string}}> */
    public static function answersThatDoNotMatch(): array
    {
        return [
            'a fils less, which is most of a dinar on this order' => [['amount' => '10.230', 'currency' => 'KWD', 'reason' => 'the_authorised_amount_is_not_the_one_requested']],
            'a fils more' => [['amount' => '10.235', 'currency' => 'KWD', 'reason' => 'the_authorised_amount_is_not_the_one_requested']],
            'the amount rounded to two places, as a float would give it' => [['amount' => '10.23', 'currency' => 'KWD', 'reason' => 'the_authorised_amount_is_not_the_one_requested']],
            'the right figure in the wrong currency' => [['amount' => '10.234', 'currency' => 'SAR', 'reason' => 'the_authorised_currency_is_not_the_one_requested']],
            'no amount at all' => [['amount' => null, 'currency' => 'KWD', 'reason' => 'the_provider_named_no_readable_amount']],
            'no currency at all' => [['amount' => '10.234', 'currency' => null, 'reason' => 'the_provider_named_no_currency']],
            'an amount that is not a number' => [['amount' => 'ten dinars', 'currency' => 'KWD', 'reason' => 'the_provider_named_no_readable_amount']],
        ];
    }

    public function test_an_answer_about_another_promise_releases_nothing(): void
    {
        $attempt = $this->anAttemptAwaitingAnAnswer();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: 'somebody-elses-promise',
            amount: '10.234',
            currency: 'KWD',
        ));

        $verified = $this->authorisation()->verify($attempt, $provider);

        $this->assertSame(AttemptStatus::Mismatch, $verified->statusEnum());
        $this->assertSame('the_answer_is_about_another_promise', $verified->last_error_code);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statusesThatAreNotYetAPromise')]
    public function test_nothing_before_an_authorisation_releases_an_order(AttemptStatus $status): void
    {
        $attempt = $this->anAttemptAwaitingAnAnswer();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: $status,
            providerReference: $attempt->provider_reference,
            amount: '10.234',
            currency: 'KWD',
        ));

        $verified = $this->authorisation()->verify($attempt, $provider);

        $this->assertSame($status, $verified->statusEnum());
        $this->assertFalse($verified->statusEnum()->mayReleaseAnOrder());
        $this->assertFalse($this->authorisation()->claimRelease($verified)['claimed']);
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    /** @return array<string, array{0: AttemptStatus}> */
    public static function statusesThatAreNotYetAPromise(): array
    {
        return [
            'the provider is still deciding' => [AttemptStatus::Pending],
            'the customer is still at the provider' => [AttemptStatus::Redirected],
            'the provider refused' => [AttemptStatus::Failed],
            'the customer walked away' => [AttemptStatus::Cancelled],
            'the request lapsed' => [AttemptStatus::Expired],
        ];
    }

    public function test_several_deliveries_of_one_authorisation_release_one_order(): void
    {
        $attempt = $this->anAttemptAwaitingAnAnswer();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: $attempt->provider_reference,
            amount: '10.234',
            currency: 'KWD',
        ));
        $verified = $this->authorisation()->verify($attempt, $provider);

        $claims = array_map(
            fn (): array => $this->authorisation()->claimRelease($verified->refresh()),
            range(1, 5),
        );

        $won = array_filter($claims, static fn (array $claim): bool => $claim['claimed']);

        $this->assertCount(1, $won, 'one delivery of five claims the release; the other four do not');
        $this->assertSame(4, count(array_filter($claims, static fn (array $c): bool => $c['already'])));
        $this->assertSame(1, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    public function test_an_order_already_paid_by_something_else_is_flagged_rather_than_released_again(): void
    {
        $attempt = $this->anAttemptAwaitingAnAnswer();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: $attempt->provider_reference,
            amount: '10.234',
            currency: 'KWD',
        ));
        $verified = $this->authorisation()->verify($attempt, $provider);

        // Another attempt, or another gateway, got there first.
        DB::table('payment_requests')->where('id', $attempt->payment_request_id)->update(['is_paid' => 1]);

        $claim = $this->authorisation()->claimRelease($verified);

        $this->assertFalse($claim['claimed']);
        $this->assertSame(
            AttemptStatus::Mismatch,
            $verified->refresh()->statusEnum(),
            'real money may still have been promised through this attempt, so a possible double charge is flagged rather than dropped',
        );
        $this->assertSame('already_paid_elsewhere', $verified->last_error_code);
    }

    public function test_a_confirmed_promise_is_not_downgraded_by_a_later_refusal(): void
    {
        $attempt = $this->anAttemptAwaitingAnAnswer();
        $provider = (new ABnplProviderDouble())->willAnswer(new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: $attempt->provider_reference,
            amount: '10.234',
            currency: 'KWD',
        ));
        $verified = $this->authorisation()->verify($attempt, $provider);

        $provider->willAnswer(BnplProviderOutcome::failed('stale', 'A late refusal for a promise already confirmed.'));
        $again = $this->authorisation()->verify($verified, $provider);

        $this->assertSame(AttemptStatus::Authorised, $again->statusEnum(), 'a stale notice is not a reversal');
        $this->assertSame(1, $provider->timesAsked('read'), 'and the provider is not even asked again');
    }
}
