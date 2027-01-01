<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayMove;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\SimulatedPaymob;

/** The three connectors through the real engine: routed, stored, started, read and settled by the code customers run, against simulators alone. */
final class TheLocalGatewaysRunThroughTheEngineTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;

    public function test_egypt_and_saudi_arabia_pay_at_the_same_moment_each_at_its_own_host(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $egypt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $saudi = $this->started($this->aPaymobAttempt('SA', 'SAR', 80));

        $this->assertSame(['https://accept.paymob.com', 'https://ksa.paymob.com'], array_column($paymob->asked, 'host'));
        $this->assertSame([12550, 8000], array_column(array_column($paymob->asked, 'body'), 'amount'));
        $paid = [$paymob->pay($egypt->id), $paymob->pay($saudi->id)];

        // The customer of Egypt comes back while the shop serves Saudi Arabia, and the other way round.
        $this->inStorefront('SA', fn () => $this->comesBack($egypt)->assertRedirectContains('payment-success'));
        $this->inStorefront('EG', fn () => $this->comesBack($saudi)->assertRedirectContains('payment-success'));

        $this->assertSettledOnce($egypt, (string) $paid[0]);
        $this->assertSettledOnce($saudi, (string) $paid[1]);
        $asked = array_slice($paymob->asked, 2);
        $this->assertSame(['https://accept.paymob.com', 'https://ksa.paymob.com'], array_values(array_unique(array_column($asked, 'host'))));
    }

    public function test_a_notification_settles_once_though_nobody_came_back_and_it_was_told_ten_times(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $paid = $paymob->pay($attempt->id);

        for ($time = 1; $time <= 10; $time++) {
            $this->assertTrue($this->isHeard($paymob->notification($paid), $attempt->route->accountId));
        }

        $this->assertSettledOnce($attempt, (string) $paid);
    }

    public function test_a_declined_try_is_not_the_end_of_an_intention_that_is_paid_after_it(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $declined = $paymob->pay($attempt->id, ['success' => false]);
        $this->isHeard($paymob->notification($declined), $attempt->route->accountId);
        $this->assertSame([PaymentState::FAILED, null], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->provider_reference]);

        $paid = $paymob->pay($attempt->id);
        $this->isHeard($paymob->notification($paid), $attempt->route->accountId);
        $this->isHeard($paymob->notification($declined), $attempt->route->accountId);

        $this->assertSettledOnce($attempt, (string) $paid);
    }

    public function test_money_that_is_held_is_no_collection_until_it_was_captured(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $held = $paymob->pay($attempt->id, ['is_auth' => true]);
        $this->comesBack($attempt)->assertOk();

        $this->assertSame(PaymentState::AUTHORISED, $this->rowOf($attempt)->state);
        $this->assertSame(0, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);

        $paymob->change($held, ['captured_amount' => 12550]);
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, (string) $held);
    }

    public function test_a_notification_signed_for_another_account_or_changed_on_the_way_is_not_heard(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $paid = $paymob->pay($attempt->id);
        $saudi = (int) PaymentGatewayAccount::query()->where('external_merchant', '601')->value('id');

        $this->assertFalse($this->isHeard($paymob->notification($paid), $saudi));
        $this->assertFalse($this->isHeard($paymob->notification($paid, ['amount_cents' => 1]), $attempt->route->accountId));
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
    }

    public function test_money_at_another_figure_or_of_the_other_environment_waits_for_a_person(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();

        foreach ([['amount_cents' => 12549], ['is_live' => true], ['currency' => 'USD']] as $as) {
            $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
            $paymob->pay($attempt->id, $as);
            $this->comesBack($attempt)->assertOk();
            $row = $this->rowOf($attempt);
            $this->assertSame(PaymentState::IN_REVIEW, $row->state, (string) json_encode($as));
            $this->assertNotNull($row->raised);
            $this->assertFalse((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        }
    }

    public function test_paymera_is_asked_by_its_own_number_and_a_late_acceptance_is_held_for_a_person_as_it_names_no_currency(): void
    {
        $paymera = $this->aPaymeraTerminal();
        $attempt = $this->started($this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: PaymeraConnector::KEY));
        $this->assertSame('PM-1', $attempt->providerReference);

        $this->comesBack($attempt)->assertOk();
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);

        $paymera->becomes('PM-1', ['status' => 'A', 'rrn' => 'R-1']);
        $this->comesBack($attempt)->assertOk();
        $this->assertLeftToAPerson($attempt);
        $this->assertCount(1, array_filter($paymera->asked, static fn (array $one): bool => str_ends_with($one['url'], 'create-payment')));
    }

    public function test_an_amount_paymera_has_no_figure_for_is_not_offered_and_says_why(): void
    {
        $paymera = $this->aPaymeraTerminal();
        $company = (int) PaymentGatewayAccount::query()->where('external_merchant', 'T-1')->value('legal_entity_id');
        $decision = $this->decide($this->aContext(market: 'SY', company: $company, currency: 'SYP', amount: '12.75'));

        $this->assertSame([], $this->offered($decision));
        $this->assertSame([ExclusionReason::AMOUNT_NOT_EXACT->value], array_values($this->reasons($decision)));
        $this->expectException(PaymentWayNotOfferedException::class);
        try {
            $this->anAttempt(market: 'SY', currency: 'SYP', amount: 12.75, gateway: PaymeraConnector::KEY);
        } finally {
            $this->assertSame([], $paymera->asked);
        }
    }

    public function test_a_paymera_terminal_of_another_currency_is_never_asked(): void
    {
        $paymera = $this->aPaymeraTerminal(['terminal_currency' => 'USD']);
        $attempt = $this->started($this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: PaymeraConnector::KEY));

        $this->assertSame(PaymentState::FAILED, $attempt->state);
        $this->assertSame([], $paymera->asked);
    }

    public function test_opening_paymera_does_not_open_mtn_cash(): void
    {
        $this->aPaymeraTerminal();
        $this->connectors(app(PaymeraConnector::class), app(MtnCashConnector::class));
        $company = (int) PaymentGatewayAccount::query()->where('external_merchant', 'T-1')->value('legal_entity_id');

        $this->assertSame([PaymeraConnector::KEY], $this->offered($this->decide($this->aContext(market: 'SY', company: $company, currency: 'SYP', amount: '1500'))));
    }

    /** @return array<string, array{string}> */
    public static function theThree(): array
    {
        return ['paymob' => [PaymobConnector::class], 'paymera' => [PaymeraConnector::class], 'mtn cash' => [MtnCashConnector::class]];
    }

    #[DataProvider('theThree')]
    public function test_a_shop_that_moved_nothing_has_no_row_no_call_and_no_offer(string $connector): void
    {
        $this->connectors(app($connector));
        $asked = SimulatedPaymob::open();

        $this->assertSame([], $this->offered($this->decide($this->aContext(market: 'SA', company: $this->aCompanyIn('SA'), currency: 'SAR'))));
        $this->assertSame([0, 0], [PaymentGatewayMove::query()->count(), PaymentGatewayOffer::query()->count()]);
        $this->assertSame(0, DB::table('payment_attempts')->count());
        $this->assertSame([], $asked->asked);
    }

    private function aPaymobAttempt(string $market, string $currency, float $amount): Attempt
    {
        $payment = $this->aPaymentFor(currency: $currency, amount: $amount, gateway: PaymobConnector::KEY);
        $payment->payer_information = json_encode(['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => '+201001234567']);
        $this->inStorefront($market, static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        return PaymentAttempt::query()->where('payment_request_id', $payment->id)->firstOrFail()->toAttempt();
    }

    private function started(Attempt $attempt): Attempt
    {
        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]));

        return $this->rowOf($attempt)->toAttempt();
    }

    private function comesBack(Attempt $attempt): TestResponse
    {
        return $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]));
    }

    /** What the door for notifications does with one: the account it names has to vouch for it before it is heard. */
    private function isHeard(Request $notification, int $accountId): bool
    {
        $account = PaymentGatewayAccount::query()->findOrFail($accountId);
        $connector = app(PaymobConnector::class);

        return $connector->vouchesFor(account: app(MerchantAccounts::class)->open(account: $account), notification: $notification)
            && app(AsksTheProvider::class)->hearANotice(account: $account, notice: $connector->noticeOf(notification: $notification)) !== null;
    }

    private function assertLeftToAPerson(Attempt $attempt): void
    {
        $row = $this->rowOf($attempt);

        $this->assertSame([PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD], [$row->state, $row->raised]);
        $this->assertFalse((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        $this->assertSame(0, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);
        $this->assertSame(1, DB::table('payment_follow_ups')->count(), 'It is on the list of payments to look at.');
    }

    private function assertSettledOnce(Attempt $attempt, string $reference): void
    {
        $row = $this->rowOf($attempt);
        $payment = PaymentRequest::query()->findOrFail($attempt->paymentRequestId);

        $this->assertSame([PaymentState::COLLECTED, null, $reference], [$row->state, $row->raised, $row->provider_reference]);
        $this->assertSame([true, $reference, 1], [(bool) $payment->is_paid, $payment->transaction_id, CountsWhatWasPaidFor::$times[$payment->id] ?? 0]);
    }
}
