<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use Illuminate\Support\Facades\Http;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\SimulatedMtnCash;
use Tests\Support\Payments\WalksALocalPayment;

/** From the door every payment starts at to the money given back, with what goes wrong on the way. */
final class TheJourneysOfEgyptAndSyriaTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;
    use WalksALocalPayment;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_egypt_from_the_offer_to_a_part_given_back(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $company = (int) PaymentGatewayAccount::query()->where('external_merchant', '501')->value('legal_entity_id');
        $this->assertSame([PaymobConnector::KEY], $this->offered($this->decide($this->aContext(market: 'EG', company: $company, currency: 'EGP', amount: '125.50'))));

        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $paid = $paymob->pay($attempt->id);
        $this->comesBack($attempt)->assertRedirectContains('payment-success');
        $this->assertSettledOnce($attempt, (string) $paid);

        $connector = app(PaymobConnector::class);
        $account = app(MerchantAccounts::class)->open(account: PaymentGatewayAccount::query()->findOrFail($attempt->route->accountId));
        $settled = $this->rowOf($attempt)->toAttempt();
        $given = $connector->refund(account: $account, attempt: $settled, amount: $connector->amount('25.50', 'EGP'), idempotencyKey: 'one');
        $this->assertSame([RefundState::GIVEN_BACK, 2550, 'EGP'], [$given->state, $given->units, $given->currency]);
        $this->assertSame(RefundState::GIVEN_BACK, $connector->readRefund(account: $account, attempt: $settled, refundReference: $given->reference)->state);
        $tooMuch = $connector->refund(account: $account, attempt: $settled, amount: $connector->amount('100.01', 'EGP'), idempotencyKey: 'two');
        $this->assertSame(RefundState::REFUSED, $tooMuch->state, 'No more than is left.');

        // What Paymob tells of the money given back leaves the payment as it is.
        $this->assertTrue($this->isHeard($paymob->notification($paid), $attempt->route->accountId));
        $this->assertSettledOnce($attempt, (string) $paid);
    }

    public function test_an_account_that_is_closed_and_given_new_keys_still_settles_what_it_started(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $paid = $paymob->pay($attempt->id);
        $accounts = app(MerchantAccounts::class);
        $account = PaymentGatewayAccount::query()->findOrFail($attempt->route->accountId);
        $paymob->merchant('501', 'https://accept.paymob.com', 'egy_sk_test_new', 'api-new', 'hmac-egy', [11 => ['currency' => 'EGP', 'live' => false]]);
        $accounts->renewKeys(account: $account, secrets: ['secret_key' => 'egy_sk_test_new', 'api_key' => 'api-new']);
        $accounts->switch(account: $account->refresh(), on: false);

        $this->comesBack($attempt)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($attempt, (string) $paid);
    }

    public function test_a_start_whose_answer_was_lost_is_not_sent_again_and_nobody_pays_twice_for_it(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $order = $this->anOrderOf('EG', (int) PaymentGatewayAccount::query()->where('external_merchant', '501')->value('legal_entity_id'), 125.50);
        $attempt = $this->aPaymobAttempt('EG', 'EGP', 125.50, $order);
        $paymob->loseTheNextAnswer();

        $attempt = $this->started($attempt);
        $this->assertSame(PaymentState::UNKNOWN, $attempt->state);
        $this->started($attempt);
        $this->assertCount(1, $paymob->intentions);

        try {
            $this->aPaymobAttempt('EG', 'EGP', 125.50, $order);
            $this->fail('A second payment was begun while the first may have taken the money.');
        } catch (PaymentIsStillDecidedException $refusal) {
            $this->assertSame($attempt->id, $refusal->attemptId);
        }

        // It had been made and was paid. The shop finds that out by itself, under its own reference.
        $paid = $paymob->pay($attempt->id);
        $this->travel(10)->minutes();
        app(FollowsAttempts::class)->follow();
        $this->assertSettledOnce($attempt, (string) $paid);
    }

    public function test_an_invoice_of_mtn_whose_answer_was_lost_is_found_and_not_made_twice(): void
    {
        $mtn = $this->anMtnTerminal();
        $attempt = $this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: MtnCashConnector::KEY);
        $mtn->loses = ['pos_web/invoice/create'];

        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]))->assertRedirect(route('mtn-cash.code', ['payment' => $attempt->paymentRequestId]));

        $this->assertCount(1, $mtn->invoices);
        $this->assertSame(1, $mtn->countOf('pos_web/invoice/create'));
        $this->assertSame([150000], array_column($mtn->invoices, 'Amount'), '1500 pounds of a terminal that counts a hundred coins in each.');
    }

    public function test_a_code_that_is_too_old_takes_nothing_and_a_new_one_does(): void
    {
        $mtn = $this->anMtnTerminal();
        $attempt = $this->started($this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: MtnCashConnector::KEY));
        $page = '/payment/mtn-cash-code/' . $attempt->paymentRequestId;

        $this->postJson($page . '/send', ['phone' => '0944123456'])->assertOk();
        $mtn->refuses['pos_web/payment_phone/confirm'] = 661;
        $this->postJson($page . '/confirm', ['otp' => SimulatedMtnCash::CODE])->assertStatus(422)->assertJson(['status' => false]);
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);

        $this->postJson($page . '/send', ['phone' => '0944123456'])->assertOk();
        $this->postJson($page . '/confirm', ['otp' => SimulatedMtnCash::CODE])->assertOk();

        $this->assertCount(1, $mtn->invoices);
        $this->assertLeftToAPerson($attempt);
    }

    public function test_an_accepted_payment_of_paymera_is_not_paid_for_again_while_a_person_looks_at_it(): void
    {
        $paymera = $this->aPaymeraTerminal();
        $order = $this->anOrderOf('SY', (int) PaymentGatewayAccount::query()->where('external_merchant', 'T-1')->value('legal_entity_id'), 1500);
        $attempt = $this->started($this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, order: $order, gateway: PaymeraConnector::KEY));
        $paymera->becomes('PM-1', ['status' => 'A', 'rrn' => 'R-1']);
        $this->comesBack($attempt)->assertOk();
        $this->assertLeftToAPerson($attempt);

        $this->expectException(PaymentIsStillDecidedException::class);
        $this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, order: $order, gateway: PaymeraConnector::KEY);
    }

    public function test_every_attempt_of_an_order_is_told_with_the_route_it_was_started_on(): void
    {
        $this->paymobInEgyptAndSaudiArabia();
        $order = $this->anOrderOf('EG', (int) PaymentGatewayAccount::query()->where('external_merchant', '501')->value('legal_entity_id'), 125.50);
        $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50, $order));

        $routes = array_map(static fn (Attempt $one): array => [$one->route->market, $one->route->region, $one->route->externalMerchant, $one->route->units], app(PaymentAttempts::class)->ofOrder($order));

        $this->assertSame([['EG', 'egypt', '501', 12550]], $routes);
    }
}
