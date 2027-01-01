<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\Routing\WhatNobodyCanEnd;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Kashier\KashierConnector;

/** What is paid outside the shop beside InstaPay: a request to a mobile wallet and a code of Basata. Against a simulator alone. */
final class AWalletAndABasataCodeThroughKashierTest extends KashierTestCase
{
    public function test_a_request_goes_to_the_wallet_that_was_named_and_is_money_when_the_order_says_so(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::MOBILE_WALLET, from: ['address' => '+201010101010', 'agreed' => true]));
        $asked = $this->provider->asked[0]['body'];

        $this->assertSame(['INITIATE_R2P', 'wallet', ['mobilePhone' => '01010101010']], [$asked['apiOperation'], $asked['paymentMethod']['type'], $asked['customer']]);
        $this->assertStringContainsString($this->account->webhook_path_token, $asked['reconciliation']['webhookUrl']);
        $this->assertSame(ShownToPay::REQUEST_SENT, $attempt->shown->as);
        $this->assertStringNotContainsString('01010101010', json_encode($attempt->kept));
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::WAITING, $attempt);

        $paid = $this->provider->pay($attempt->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->assertSettledOnce($attempt, $paid);
    }

    public function test_a_wallet_that_declined_ends_it_and_a_number_that_is_none_is_not_asked(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::MOBILE_WALLET, from: ['address' => '01001001001', 'agreed' => true]));
        $this->provider->refusesWith = '01';
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::FAILED, $attempt);
        $calls = count($this->provider->asked);

        $this->assertStands(PaymentState::FAILED, $this->started($this->aKashierAttempt(PaymentMethodKind::MOBILE_WALLET, from: ['address' => '12345', 'agreed' => true])));
        $this->assertCount($calls, $this->provider->asked);
    }

    public function test_a_code_of_basata_is_shown_with_its_end_and_is_paid_at_the_kiosk_alone(): void
    {
        $attempt = $this->started($this->aKashierAttempt(new ChosenWay(kind: PaymentMethodKind::PAY_CODE, programme: 'basata')));
        $shown = new ShownToPay(as: ShownToPay::CODE, text: '77001234', endsAt: '2027-01-02T13:05:45.007Z', programme: 'basata');

        $this->assertSame(['GENERATE_CODE', ['type' => 'BASATA', 'basata' => ['mobileNumber' => '01001234567']]], [$this->provider->asked[0]['body']['apiOperation'], $this->provider->asked[0]['body']['paymentMethod']]);
        $this->assertEquals($shown, $attempt->shown);
        $this->opensThePage($attempt);
        $this->comesBack($attempt);
        $this->assertSame(1, count(array_keys($this->provider->operations(), 'GENERATE_CODE')));
        $this->assertEquals($shown, $this->rowOf($attempt)->toAttempt()->shown);
        $this->assertStands(PaymentState::WAITING, $attempt);

        $paid = $this->provider->pay($attempt->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->assertSettledOnce($attempt, $paid);
        $this->assertNotContains('cash', array_map(static fn (array $one): string => strtolower($one['body']['paymentMethod']['type'] ?? ''), $this->provider->asked));
    }

    public function test_the_same_code_answers_who_asks_again_and_no_other_way_opens_beside_it(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $basata = new ChosenWay(kind: PaymentMethodKind::PAY_CODE, programme: 'basata');
        $first = $this->started($this->aKashierAttempt($basata, order: $order));

        $this->assertSame(route(StartsAPayment::START, ['attempt' => $first->id]), $this->begins($this->aKashierPayment($basata, order: $order)));
        // Kashier has no way to end a code of Basata, and the customer can pay it at a kiosk at any moment.
        $this->assertIsStillDecided($this->aKashierPayment(PaymentMethodKind::CARD, order: $order));
        $this->assertStands(PaymentState::WAITING, $first);
        $this->assertCount(1, $this->provider->orders);
        $this->assertSame([], $this->provider->sessions);
    }

    public function test_a_code_is_said_to_stay_open_because_nothing_ends_it_and_instapay_is_not(): void
    {
        $basata = new ChosenWay(kind: PaymentMethodKind::PAY_CODE, programme: 'basata');
        $attempt = $this->started($this->aKashierAttempt($basata));
        $account = app(OpensAccounts::class)->ofAttempt(attempt: $attempt);

        $this->assertSame(PaymentState::WAITING, app(KashierConnector::class)->end(account: $account, attempt: $attempt)->state);
        $this->assertNotContains('CANCEL', $this->provider->operations());

        $said = app(WhatNobodyCanEnd::class);
        $this->assertTrue($said->is(gateway: KashierConnector::KEY, way: $basata));
        $this->assertFalse($said->is(gateway: KashierConnector::KEY, way: new ChosenWay(kind: PaymentMethodKind::INSTAPAY)));
    }

    public function test_a_request_whose_answer_was_lost_holds_every_other_way_back(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $this->provider->loseTheAnswerTo('INITIATE_R2P');
        $first = $this->started($this->aKashierAttempt(PaymentMethodKind::MOBILE_WALLET, from: ['address' => '01010101010', 'agreed' => true], order: $order));
        $this->assertStands(PaymentState::UNKNOWN, $first);

        $this->assertIsStillDecided($this->aKashierPayment(PaymentMethodKind::CARD, order: $order));
        $this->assertSame([PaymentState::WAITING, ShownToPay::REQUEST_SENT], [$this->rowOf($first)->state, $this->rowOf($first)->toAttempt()->shown?->as]);
        $this->assertSame([], $this->provider->sessions);
    }
}
