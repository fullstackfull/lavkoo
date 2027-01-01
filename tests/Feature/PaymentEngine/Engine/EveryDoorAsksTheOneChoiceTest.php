<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Routing\GatewayStops;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\SettlesAConfirmedPayment;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\FakeConnector;

/** docs/payments/PROGRAM.md, rules 11, 12 and 14, through App\Traits\Payment::generate_link(), where every payment starts. */
final class EveryDoorAsksTheOneChoiceTest extends PaymentEngineTestCase
{
    public function test_with_nothing_switched_on_a_payment_starts_as_it_always_did_and_writes_no_row(): void
    {
        $this->connectors($this->paymobAsItStands());
        $this->thePlatformPaymobRow();

        $payment = $this->aPaymentStartedIn(country: 'SA', currency: 'SAR', amount: 100.0);

        self::assertSame(self::PAYMOB, $payment->payment_method);
        self::assertSame(0, PaymentAttempt::query()->count());
        self::assertNull($this->theRecordOf($payment)?->accountId);
        self::assertFalse(app(RoutesPayments::class)->governs(self::PAYMOB, 'SA'));
    }

    public function test_a_new_gateway_is_started_through_the_account_that_was_chosen(): void
    {
        $account = $this->aShopThatCollects();

        $payment = $this->aPaymentStartedIn(country: 'AE', currency: 'AED', amount: 100.0, gateway: FakeConnector::KEY);
        $attempt = app(PaymentAttempts::class)->ofPayment($payment->id);

        self::assertSame($account->id, $attempt->route->accountId);
        self::assertSame($account->id, $this->theRecordOf($payment)->accountId);
        self::assertSame([], $this->fake->provider->calls);
    }

    public function test_an_old_gateway_is_governed_in_the_one_market_it_was_moved_in(): void
    {
        $this->connectors($this->paymobAsItStands());
        $this->thePlatformPaymobRow();
        $company = $this->aCompanyIn('AE');
        $account = $this->aMerchant(company: $company, gateway: self::PAYMOB, secrets: ['hmac' => 'made-up', 'secret_key' => 'made-up', 'public_key' => 'made-up', 'integration_id' => '22']);
        $this->anAssignment($account, 'AE', $company, 'AED');
        $this->isOffered('AE', self::PAYMOB);
        $this->isGoverned(self::PAYMOB, 'AE');

        $here = $this->aPaymentStartedIn(country: 'AE', currency: 'AED', amount: 100.0);
        $there = $this->aPaymentStartedIn(country: 'SA', currency: 'SAR', amount: 100.0);

        self::assertSame($account->id, app(PaymentAccountBinding::class)->accountOf(payment: (array) $here)?->id, 'Its own controller is handed the chosen account.');
        self::assertSame(PaymentState::WAITING, app(PaymentAttempts::class)->ofPayment($here->id)->state);
        self::assertNull(app(PaymentAttempts::class)->ofPayment($there->id));

        $settled = app(SettlesAConfirmedPayment::class)->settle(gateway: self::PAYMOB, paymentId: $here->id, reference: '555', minorUnits: 10000, currency: 'AED');
        self::assertNotNull($settled);
        $row = PaymentAttempt::query()->firstOrFail();
        self::assertSame([PaymentState::COLLECTED, '555'], [$row->state, $row->provider_reference]);
    }

    public function test_a_gateway_that_was_stopped_starts_nowhere_whichever_way_it_is_chosen(): void
    {
        $this->connectors($this->paymobAsItStands());
        $this->thePlatformPaymobRow();
        app(GatewayStops::class)->stop(gateway: self::PAYMOB, reason: 'It declines everything', by: 1);

        try {
            $this->aPaymentStartedIn(country: 'SA', currency: 'SAR', amount: 100.0);
            self::fail('A stopped gateway started a payment.');
        } catch (PaymentWayNotOfferedException $refusal) {
            self::assertSame(ExclusionReason::STOPPED_BY_SAFETY, $refusal->reason);
        }
        self::assertSame(0, DB::table('payment_requests')->count());
    }

    public function test_an_account_that_assignments_govern_is_never_picked_by_its_country(): void
    {
        $this->connectors($this->paymobAsItStands());
        $this->thePlatformPaymobRow();
        $this->aMerchant(company: $this->aCompanyIn('AE'), gateway: self::PAYMOB, secrets: ['hmac' => 'x', 'secret_key' => 'x', 'public_key' => 'x', 'integration_id' => '22']);
        $old = $this->anAccountFor(country: 'AE', secrets: ['hmac' => 'y', 'secret_key' => 'y', 'public_key' => 'y', 'integration_id' => '33']);

        $payment = $this->aPaymentStartedIn(country: 'AE', currency: 'AED', amount: 100.0);

        self::assertSame($old->id, $this->theRecordOf($payment)->accountId);
        self::assertSame(2, PaymentGatewayAccount::query()->count());
    }

    private function paymobAsItStands(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::PAYMOB,
            words: 'paymob',
            standing: GatewayStanding::ADDON,
            capabilities: [PaymentCapability::START, PaymentCapability::SEVERAL_ACCOUNTS],
            methods: [PaymentMethodKind::CARD],
            fields: array_map(static fn (string $name): CredentialField => new CredentialField(name: $name, words: $name), ['hmac', 'secret_key', 'public_key', 'integration_id']),
        );
    }
}
