<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Kashier\KashierShown;

/** What is paid outside the shop beside InstaPay: a request to a mobile wallet and a code of Basata. Against a simulator alone. */
final class AWalletAndABasataCodeThroughKashierTest extends KashierTestCase
{
    public function test_a_request_goes_to_the_wallet_that_was_named_and_is_money_when_the_order_says_so(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::MOBILE_WALLET, from: ['wallet_number' => '+20 101 010 1010']));
        $asked = $this->provider->asked[0]['body'];

        $this->assertSame(['INITIATE_R2P', 'wallet', ['mobilePhone' => '01010101010']], [$asked['apiOperation'], $asked['paymentMethod']['type'], $asked['customer']]);
        $this->assertStringContainsString($this->account->webhook_path_token, $asked['reconciliation']['webhookUrl']);
        $this->assertSame(ShownToPay::REQUEST_SENT, KashierShown::of($attempt)->as);
        $this->assertStringNotContainsString('01010101010', json_encode($attempt->kept));
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::WAITING, $attempt);

        $paid = $this->provider->pay($attempt->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->assertSettledOnce($attempt, $paid);
    }

    public function test_a_wallet_that_declined_ends_it_and_a_number_that_is_none_is_not_asked(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::MOBILE_WALLET, from: ['wallet_number' => '01001001001']));
        $this->provider->refusesWith = '01';
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::FAILED, $attempt);
        $calls = count($this->provider->asked);

        $this->assertStands(PaymentState::FAILED, $this->started($this->aKashierAttempt(PaymentMethodKind::MOBILE_WALLET, from: ['wallet_number' => '12345'])));
        $this->assertCount($calls, $this->provider->asked);
    }

    public function test_a_code_of_basata_is_shown_with_its_end_and_is_paid_at_the_kiosk_alone(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::PAY_CODE));
        $shown = new ShownToPay(as: ShownToPay::CODE, text: '77001234', endsAt: '2027-01-02T13:05:45.007Z', programme: 'basata');

        $this->assertSame(['GENERATE_CODE', ['type' => 'BASATA', 'basata' => ['mobileNumber' => '01001234567']]], [$this->provider->asked[0]['body']['apiOperation'], $this->provider->asked[0]['body']['paymentMethod']]);
        $this->assertEquals($shown, KashierShown::of($attempt));
        $this->opensThePage($attempt);
        $this->comesBack($attempt);
        $this->assertSame(1, count(array_keys($this->provider->operations(), 'GENERATE_CODE')));
        $this->assertEquals($shown, KashierShown::of($this->rowOf($attempt)->toAttempt()));
        $this->assertStands(PaymentState::WAITING, $attempt);

        $paid = $this->provider->pay($attempt->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->assertSettledOnce($attempt, $paid);
        $this->assertNotContains('cash', array_map(static fn (array $one): string => strtolower($one['body']['paymentMethod']['type'] ?? ''), $this->provider->asked));
    }

    public function test_an_open_code_is_not_followed_by_a_second_one(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $first = $this->started($this->aKashierAttempt(PaymentMethodKind::PAY_CODE, order: $order));
        $second = $this->started($this->aKashierAttempt(PaymentMethodKind::PAY_CODE, order: $order));

        $this->assertStands(PaymentState::WAITING, $first);
        $this->assertStands(PaymentState::FAILED, $second);
        $this->assertSame('not_sent_an_earlier_one_is_open', $this->saidLast($second));
        $this->assertCount(1, $this->provider->orders);
    }
}
