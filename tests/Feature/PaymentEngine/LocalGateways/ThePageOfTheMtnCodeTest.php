<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\SimulatedMtnCash;

/** The page a customer writes the number of the wallet and the code on, from the start of the payment until the shop counts it. */
class ThePageOfTheMtnCodeTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;

    private SimulatedMtnCash $mtn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->mtn = $this->anMtnTerminal();
    }

    public function test_there_is_no_page_for_a_payment_the_engine_did_not_start(): void
    {
        $payment = (string) Str::uuid();
        DB::table('payment_requests')->insert(['id' => $payment, 'payment_amount' => 1500, 'currency_code' => 'SYP', 'payment_method' => 'mtn_cash', 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->get($this->address($payment))->assertNotFound();
        $this->postJson($this->address($payment, '/send'), ['phone' => '0944123456'])->assertNotFound();
        $this->assertSame([], $this->mtn->asked);
    }

    public function test_there_is_no_page_for_an_attempt_of_another_gateway(): void
    {
        $this->connectors($this->fake);
        $this->aShopThatCollects();

        $this->get($this->address($this->anAttempt()->paymentRequestId))->assertNotFound();
    }

    public function test_the_number_then_the_code_then_back_to_the_shop_which_leaves_it_to_a_person(): void
    {
        $attempt = $this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: MtnCashConnector::KEY);
        $page = $attempt->paymentRequestId;

        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]))->assertRedirect(route('mtn-cash.code', ['payment' => $page]));
        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]))->assertRedirect(route('mtn-cash.code', ['payment' => $page]));
        $this->assertSame(1, $this->mtn->countOf('pos_web/invoice/create'), 'Two presses, one invoice.');

        $this->get($this->address($page))->assertOk()->assertSee('mtn-cash-code\/' . $page . '\/send', false);
        $this->postJson($this->address($page, '/send'), ['phone' => '123'])->assertStatus(422)->assertJson(['status' => false]);
        $this->postJson($this->address($page, '/send'), ['phone' => '0944123456'])->assertOk()->assertJson(['status' => true])->assertJsonMissingPath('redirect_url');
        $this->postJson($this->address($page, '/confirm'), ['otp' => '000000'])->assertStatus(422)->assertJson(['status' => false, 'message' => 'The code is not right. Try again.']);
        $this->assertFalse((bool) PaymentRequest::query()->findOrFail($page)->is_paid);
        $back = route(StartsAPayment::RETURN, ['attempt' => $attempt->id]);
        $this->postJson($this->address($page, '/confirm'), ['otp' => SimulatedMtnCash::CODE])->assertOk()->assertJson(['status' => true, 'redirect_url' => $back]);
        $this->get($back)->assertOk();

        // MTN is not known to name a currency, and the engine settles nothing it was not told in full.
        $this->assertSame([PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        $this->assertSame(0, CountsWhatWasPaidFor::$times[$page] ?? 0);
        $this->assertNothingSecretIsKept($attempt);
    }

    private function assertNothingSecretIsKept(Attempt $attempt): void
    {
        $kept = json_encode([DB::table('payment_attempts')->get(), DB::table('payment_attempt_events')->get()]);

        foreach (['944123456', SimulatedMtnCash::CODE, base64_encode(hash('sha256', SimulatedMtnCash::CODE, true))] as $secret) {
            $this->assertStringNotContainsString($secret, $kept);
        }
    }

    private function address(string $payment, string $step = ''): string
    {
        return '/payment/mtn-cash-code/' . $payment . $step;
    }
}
