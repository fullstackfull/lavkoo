<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\BuildsBnplSchema;
use Tests\TestCase;

/**
 * The buy-now-pay-later notification address: closed as it ships, and believing nothing the body says when it is open
 * (D2-09).
 *
 * This is the file that makes the core above it more than a service nobody calls: there is a real route, a real
 * controller and a real HTTP request driving the state machine and the order release end to end.
 *
 * Two halves, and the first is the one that matters on a shipped installation:
 *
 *  1. **closed**: with the switch off -- how it ships -- the address answers 404 and looks nothing up, and with the
 *     switch on but no adapter registered it answers 404 as well. No installation of this repository has an adapter;
 *  2. **believes nothing**: with the switch on and an adapter registered, the only thing taken from the body is which
 *     attempt it is about. A body claiming an authorisation the provider does not confirm releases nothing, and a body
 *     claiming a different amount than the provider reports releases nothing either -- the figures come from the
 *     provider, read back, and the body is a hint that something happened.
 */
class TheNotificationAddressBelievesNothingItIsToldTest extends TestCase
{
    use BuildsBnplSchema;

    private const ADDRESS = '/api/payments/bnpl/tabby/notification';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBnplSchema();
    }

    private function anAttempt(string $identifier, string $amount = '10.234', string $currency = 'KWD'): BnplPaymentAttempt
    {
        $paymentRequestId = (string) Str::uuid();

        DB::table('payment_requests')->insert([
            'id' => $paymentRequestId,
            'payment_amount' => $amount,
            'currency_code' => $currency,
            'is_paid' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return BnplPaymentAttempt::query()->create([
            'provider' => 'tabby',
            'payment_request_id' => $paymentRequestId,
            'external_identifier' => $identifier,
            'provider_reference' => 'prov-' . $identifier,
            'storefront_country' => 'KW',
            'requested_amount' => $amount,
            'requested_currency' => $currency,
            'status' => AttemptStatus::Pending->value,
            'mode' => 'test',
        ]);
    }

    /** Register an adapter, as a service provider would once the owner has answered Q-09. */
    private function anAdapterThatAnswers(BnplProviderOutcome $outcome): ABnplProviderDouble
    {
        $double = (new ABnplProviderDouble())->willAnswer($outcome);
        app()->instance('bnpl.provider.tabby', $double);

        return $double;
    }

    public function test_the_route_exists_so_that_it_can_be_the_thing_that_refuses(): void
    {
        $this->assertNotNull(
            Route::getRoutes()->getByName('payments.bnpl.notification'),
            'the address is registered, which is what makes its refusal a tested refusal rather than a 404 from nothing',
        );
    }

    public function test_it_is_closed_as_it_ships_and_looks_nothing_up(): void
    {
        $attempt = $this->anAttempt('ext-closed');
        $this->assertSame(BnplMode::OFF, app(BnplMode::class)->mode());

        $this->postJson(self::ADDRESS, ['external_identifier' => 'ext-closed', 'status' => 'authorised'])
            ->assertStatus(404)
            ->assertJson(['received' => false]);

        $this->assertSame(AttemptStatus::Pending, $attempt->refresh()->statusEnum(), 'the attempt is untouched');
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    public function test_with_the_switch_on_but_no_adapter_registered_it_still_refuses(): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
        $attempt = $this->anAttempt('ext-no-adapter');

        $this->postJson(self::ADDRESS, ['external_identifier' => 'ext-no-adapter', 'status' => 'authorised'])
            ->assertStatus(404);

        $this->assertSame(AttemptStatus::Pending, $attempt->refresh()->statusEnum());
    }

    public function test_a_body_claiming_an_authorisation_the_provider_does_not_confirm_releases_nothing(): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
        $attempt = $this->anAttempt('ext-liar');
        // The provider's own answer: still deciding. The body below will claim otherwise.
        $this->anAdapterThatAnswers(new BnplProviderOutcome(
            status: AttemptStatus::Pending,
            providerReference: $attempt->provider_reference,
        ));

        $this->postJson(self::ADDRESS, [
            'external_identifier' => 'ext-liar',
            'status' => 'authorised',
            'amount' => '10.234',
            'currency' => 'KWD',
        ])->assertOk()->assertJson(['received' => true, 'status' => AttemptStatus::Pending->value]);

        $this->assertSame(AttemptStatus::Pending, $attempt->refresh()->statusEnum());
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    public function test_a_body_claiming_an_amount_the_provider_does_not_report_releases_nothing(): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
        $attempt = $this->anAttempt('ext-wrong-amount');
        // The provider authorised a different figure from the one the body claims; the body is ignored and the
        // provider's answer is compared with the STORED request, which it does not match.
        $this->anAdapterThatAnswers(new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: $attempt->provider_reference,
            amount: '1.000',
            currency: 'KWD',
        ));

        $this->postJson(self::ADDRESS, [
            'external_identifier' => 'ext-wrong-amount',
            'status' => 'authorised',
            'amount' => '10.234',
        ])->assertOk();

        $this->assertSame(AttemptStatus::Mismatch, $attempt->refresh()->statusEnum());
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    public function test_a_matching_authorisation_read_from_the_provider_releases_the_order_once(): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
        $attempt = $this->anAttempt('ext-good');
        $adapter = $this->anAdapterThatAnswers(new BnplProviderOutcome(
            status: AttemptStatus::Authorised,
            providerReference: $attempt->provider_reference,
            amount: '10.234',
            currency: 'KWD',
        ));

        // The body carries nothing but the identifier: everything that decides comes from the read-back.
        $first = $this->postJson(self::ADDRESS, ['external_identifier' => 'ext-good']);
        $first->assertOk()->assertJson(['received' => true, 'released' => true]);

        $this->assertSame(AttemptStatus::Authorised, $attempt->refresh()->statusEnum());
        $this->assertSame('10.234', $attempt->authorised_amount);
        $this->assertSame(1, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));

        // The provider retries, as providers do.
        foreach (range(1, 4) as $ignored) {
            $this->postJson(self::ADDRESS, ['external_identifier' => 'ext-good'])
                ->assertOk()
                ->assertJson(['released' => false]);
        }

        $this->assertSame(1, $adapter->timesAsked('read'), 'a confirmed promise is not read again');
        $this->assertSame(1, (int) DB::table('payment_requests')->where('id', $attempt->payment_request_id)->value('is_paid'));
    }

    public function test_a_delivery_with_no_identifier_or_for_an_attempt_this_installation_never_started(): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
        $this->anAdapterThatAnswers(new BnplProviderOutcome(status: AttemptStatus::Authorised));

        foreach ([[], ['external_identifier' => ''], ['external_identifier' => ['a-list']]] as $body) {
            $this->postJson(self::ADDRESS, $body)
                ->assertStatus(422)
                ->assertJson(['reason' => 'no_external_identifier']);
        }

        // Another installation on the same merchant account, or a probe: accepted so the provider stops retrying,
        // and nothing is created.
        $this->postJson(self::ADDRESS, ['external_identifier' => 'somebody-elses'])
            ->assertOk()
            ->assertJson(['received' => true]);

        $this->assertSame(0, BnplPaymentAttempt::query()->count());
    }

    public function test_an_unknown_provider_in_the_path_resolves_nothing(): void
    {
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
        $this->anAdapterThatAnswers(new BnplProviderOutcome(status: AttemptStatus::Authorised));

        $this->postJson('/api/payments/bnpl/notaprovider/notification', ['external_identifier' => 'x'])
            ->assertStatus(404);
    }

    protected function tearDown(): void
    {
        app()->forgetInstance('bnpl.provider.tabby');

        parent::tearDown();
    }
}
