<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Kashier\KashierConnector;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnector;

/** A QR or a request of InstaPay through the real engine: made, shown again, paid, heard of and settled, against a simulator alone. */
final class InstapayFromTheQrToTheMoneyTest extends KashierTestCase
{
    private const AGREED = ['address' => 'mona@instapay', 'agreed' => true];

    public function test_a_qr_is_asked_for_in_the_documented_words_and_nothing_is_added_to_the_price(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));

        $this->assertSame(['GENERATE_QR'], $this->provider->operations());
        Http::assertSentCount(count($this->provider->asked));
        $this->assertSame('test-fep.kashier.io/v3/orders', $this->provider->asked[0]['host'] . $this->provider->asked[0]['path']);
        $this->assertSame([
            'apiOperation' => 'GENERATE_QR',
            'paymentMethod' => ['type' => 'instapay', 'instapay' => ['validity' => '30']],
            'interactionSource' => 'ECOMMERCE',
            'order' => ['reference' => $attempt->id, 'amount' => 125.5, 'currency' => 'EGP'],
            'merchantId' => 'MID-1-1',
        ], $this->provider->asked[0]['body']);
        $this->assertEquals(new ShownToPay(as: ShownToPay::QR, text: 'made-up-qr-of-' . $attempt->id), $attempt->shown);
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_the_page_opened_ten_times_shows_the_same_qr_and_asks_for_no_other(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $shown = $attempt->shown;

        for ($time = 1; $time <= 10; $time++) {
            $this->opensThePage($attempt)->assertOk();
            $this->comesBack($attempt)->assertOk();
        }

        $this->assertEquals($shown, $this->rowOf($attempt)->toAttempt()->shown);
        $this->assertSame(1, count(array_keys($this->provider->operations(), 'GENERATE_QR')));
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_it_is_paid_when_kashier_says_so_and_settles_once_though_it_is_told_ten_times(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $paid = $this->provider->pay($attempt->id);

        for ($time = 1; $time <= 10; $time++) {
            $this->isTold($this->provider->notification($paid))->assertOk();
        }
        $this->comesBack($attempt)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($attempt, $paid);
    }

    public function test_a_request_is_sent_only_to_an_address_whose_owner_agreed(): void
    {
        $asked = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: self::AGREED));
        $this->assertSame(['payerAddress' => 'mona@instapay', 'validity' => '30'], $this->provider->asked[0]['body']['paymentMethod']['instapay']);
        $this->assertSame('INITIATE_R2P', $this->provider->asked[0]['body']['apiOperation']);
        $this->assertEquals(new ShownToPay(as: ShownToPay::REQUEST_SENT), $asked->shown);
        $this->assertStringNotContainsString('mona@', json_encode($asked->kept));

        try {
            $this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: ['address' => 'mona@instapay', 'agreed' => false]);
            $this->fail('A request was begun though its owner did not agree.');
        } catch (PaymentWayNotOfferedException) {
            $this->assertStands(PaymentState::FAILED, $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: ['address' => '01001234567', 'agreed' => true])));
        }
        $this->assertCount(1, $this->provider->asked);

        $paid = $this->provider->pay($asked->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->assertSettledOnce($asked, $paid);
    }

    public function test_ending_it_several_times_asks_kashier_once_and_never_ends_what_was_paid(): void
    {
        $open = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $account = app(OpensAccounts::class)->ofAttempt(attempt: $open);
        for ($time = 1; $time <= 3; $time++) {
            $this->assertSame(PaymentState::CANCELLED, app(KashierConnector::class)->end(account: $account, attempt: $open)->state);
        }
        $this->assertCount(1, array_keys($this->provider->operations(), 'CANCEL'));

        $paid = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $this->provider->pay($paid->id);
        $this->assertSame(PaymentState::COLLECTED, app(KashierConnector::class)->end(account: $account, attempt: $paid)->state);
        $this->assertCount(1, array_keys($this->provider->operations(), 'CANCEL'));
    }

    /** @param array<string, string> $instead */
    #[DataProvider('whatTheContractHasNotSaid')]
    public function test_nothing_is_asked_for_while_the_contract_has_not_said_how(array $instead, string $why): void
    {
        $this->aShopWithKashier(instead: $instead, merchant: 'MID-2-2', market: 'KW');
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, market: 'KW'));

        $this->assertStands(PaymentState::FAILED, $attempt);
        $this->assertSame($why, $this->saidLast($attempt));
        $this->assertSame([], $this->provider->asked);
    }

    public static function whatTheContractHasNotSaid(): array
    {
        return [
            'how long it lasts' => [['instapay_validity' => ''], 'not_sent_instapay_validity_missing'],
            'where the QR stands' => [['instapay_qr_at' => ''], 'not_sent_instapay_qr_field_is_not_known'],
        ];
    }

    public function test_an_answer_without_the_qr_is_ended_and_is_not_shown_as_something_to_pay(): void
    {
        $this->provider->tellsTheQr = false;
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));

        $this->assertStands(PaymentState::CANCELLED, $attempt);
        $this->assertNull($attempt->shown);
        $this->assertSame(['CANCELLED'], array_column($this->provider->orders, 'status'));
    }

    public function test_a_refusal_and_an_end_are_final_until_money_comes_after_all(): void
    {
        $refused = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $this->provider->decline($refused->id, '20201');
        $this->comesBack($refused);
        $this->assertStands(PaymentState::FAILED, $refused);

        $ended = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $order = array_key_last($this->provider->orders);
        $this->provider->change($order, ['status' => 'EXPIRED']);
        $this->comesBack($ended);
        $this->assertStands(PaymentState::EXPIRED, $ended);

        $this->provider->change($order, ['status' => 'INITIATED']);
        $this->provider->pay($ended->id);
        $this->isTold($this->provider->notification($order))->assertOk();
        $this->assertSettledOnce($ended, $order);
    }

    public function test_an_address_nobody_has_is_refused_by_kashier_and_said_with_its_code(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: ['address' => 'nobody@instapay'] + self::AGREED));

        $this->assertStands(PaymentState::FAILED, $attempt);
        $this->assertSame('code_20101', $this->saidLast($attempt));
    }

    public function test_an_answer_that_never_came_is_asked_for_and_nothing_is_sent_again(): void
    {
        $this->provider->loseTheAnswerTo('INITIATE_R2P');
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: self::AGREED));
        $this->assertStands(PaymentState::UNKNOWN, $attempt);

        $this->comesBack($attempt);
        $this->assertStands(PaymentState::WAITING, $attempt);
        $paid = $this->provider->pay($attempt->id);
        $this->comesBack($attempt);

        $this->assertSettledOnce($attempt, $paid);
        $this->assertSame(1, count(array_keys($this->provider->operations(), 'INITIATE_R2P')));
    }

    public function test_one_that_never_arrived_stays_unknown_and_is_not_called_a_failure(): void
    {
        $this->provider->refusesWith = '20999';
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: self::AGREED));
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::UNKNOWN, $attempt);
    }

    public function test_a_reference_kashier_has_already_is_asked_for_and_not_called_a_failure(): void
    {
        $this->provider->refusesWith = '20909';
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: self::AGREED));

        $this->assertStands(PaymentState::UNKNOWN, $attempt);
    }

    public function test_a_paid_order_whose_reference_only_contains_ours_is_not_ours(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $another = $this->provider->pay($attempt->id);
        $this->provider->change($another, ['merchantOrderId' => $attempt->id . '-2']);
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_from_the_qr_to_the_request_and_back_one_collection_is_open(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $ways = [[], self::AGREED, []];
        $attempts = array_map(fn (array $from): Attempt => $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: $from, order: $order)), $ways);

        $this->assertSame(['CANCELLED', 'CANCELLED', 'INITIATED'], array_column($this->provider->orders, 'status'));
        $this->assertSame(['cancelled', 'cancelled', 'waiting'], array_map(fn (Attempt $one): string => $this->rowOf($one)->state->value, $attempts));
        $cancel = array_values(array_filter($this->provider->asked, static fn (array $one): bool => ($one['body']['apiOperation'] ?? '') === 'CANCEL'));
        $this->assertSame(['/v3/orders/' . array_key_first($this->provider->orders), ['apiOperation' => 'CANCEL'], 'ksk_test_MID-1-1'], [$cancel[0]['path'], $cancel[0]['body'], $cancel[0]['headers']['authorization']]);

        $paid = $this->provider->pay($attempts[2]->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->assertSettledOnce($attempts[2], $paid);
    }

    public function test_what_cannot_be_ended_stays_the_only_one(): void
    {
        $this->provider->ends = false;
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $first = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, order: $order));

        $this->assertIsStillDecided($this->aKashierPayment(PaymentMethodKind::INSTAPAY, from: self::AGREED, order: $order));
        $this->assertIsStillDecided($this->aKashierPayment(PaymentMethodKind::CARD, order: $order));

        $this->assertStands(PaymentState::WAITING, $first);
        $this->assertCount(1, $this->provider->orders);
        $this->assertSame([], $this->provider->sessions);
    }

    public function test_a_payment_at_another_gateway_ends_the_qr_first(): void
    {
        $this->connectors(app(KashierConnector::class), new FakeConnector());
        $company = (int) $this->account->legal_entity_id;
        $this->anAssignment(account: $this->aMerchant(company: $company, country: 'EG'), market: 'EG', company: $company, currency: 'EGP');
        $this->isOffered(market: 'EG');
        $order = $this->anOrderOf('EG', $company, 125.50);
        $first = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, order: $order));

        $this->begins($this->aPaymentFor(currency: 'EGP', amount: 125.50, order: $order));

        $this->assertStands(PaymentState::CANCELLED, $first);
        $this->assertSame(['CANCELLED'], array_column($this->provider->orders, 'status'));
    }

    public function test_a_qr_that_was_paid_in_that_moment_is_settled_and_no_request_goes_out(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $first = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY, order: $order));
        $paid = $this->provider->pay($first->id);

        $this->assertIsStillDecided($this->aKashierPayment(PaymentMethodKind::INSTAPAY, from: self::AGREED, order: $order));

        $this->assertSettledOnce($first, $paid);
        $this->assertNotContains('INITIATE_R2P', $this->provider->operations());
        $this->assertNotContains('CANCEL', $this->provider->operations());
    }

    public function test_two_presses_at_once_make_one_collection(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        [$first, $second] = [$this->aKashierAttempt(PaymentMethodKind::INSTAPAY, order: $order), $this->aKashierAttempt(PaymentMethodKind::INSTAPAY, from: self::AGREED, order: $order)];
        // The other page, and the same one once more, are pressed while the first is still with Kashier.
        $this->provider->meanwhile = function () use ($first, $second): void {
            $this->opensThePage($second)->assertOk();
            $this->opensThePage($first)->assertOk();
        };
        $this->started($first);

        $this->assertSame(['GENERATE_QR'], $this->provider->operations());
        $this->assertStands(PaymentState::WAITING, $first);
        $this->assertStands(PaymentState::CREATED, $second);
    }

    public function test_another_amount_currency_or_merchant_at_kashier_waits_for_a_person(): void
    {
        $cases = [
            [['order' => ['amount' => 1, 'currency' => 'EGP'], 'totalCapturedAmount' => 1], AttemptRaised::ANOTHER_AMOUNT],
            [['order' => ['amount' => 125.5, 'currency' => 'USD']], AttemptRaised::ANOTHER_CURRENCY],
            [['merchantId' => 'MID-9-9'], null],
            [['totalRefundedAmount' => 5], AttemptRaised::IN_REVIEW_AT_THE_GATEWAY],
        ];
        foreach ($cases as [$as, $raised]) {
            $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
            $this->provider->pay($attempt->id, $as);
            $this->comesBack($attempt);

            // An order of another merchant is not shown to this one, so nothing is known of it.
            $this->assertStands($raised === null ? PaymentState::WAITING : PaymentState::IN_REVIEW, $attempt);
            $this->assertSame($raised, $this->rowOf($attempt)->raised);
        }
    }

    public function test_a_notification_signed_for_another_account_changed_on_the_way_or_unsigned_is_refused(): void
    {
        $another = $this->aShopWithKashier(merchant: 'MID-2-2', market: 'KW');
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $paid = $this->provider->pay($attempt->id);

        $this->isTold($this->provider->notification($paid), at: $another)->assertUnauthorized();
        $this->isTold($this->provider->notification($paid, signedWith: 'payment-key-of-MID-2-2'), at: $this->account)->assertUnauthorized();
        $this->isTold($this->provider->notification($paid, as: ['amount' => 1]))->assertUnauthorized();
        $this->isTold($this->provider->notification($paid, as: ['signatureKeys' => ['method']]))->assertUnauthorized();
        $this->isTold([$this->provider->notification($paid)[0], ''])->assertUnauthorized();
        $this->assertStands(PaymentState::WAITING, $attempt);

        // Signed by the other shop's own key for a payment that is not its own: its account is asked, and this payment stays where it was.
        $this->isTold($this->provider->notification($paid, signedWith: 'payment-key-of-MID-2-2'), at: $another)->assertOk();
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_news_out_of_order_does_not_unlearn_the_money(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY));
        $order = $this->provider->pay($attempt->id);
        $paid = $this->provider->notification($order);
        $this->isTold($paid)->assertOk();
        $this->provider->change($order, ['status' => 'FAILED']);
        $this->isTold([$paid[0], $paid[1]])->assertOk();
        $this->comesBack($attempt);

        $this->assertSettledOnce($attempt, $order);
    }

    public function test_an_account_that_is_off_or_a_shop_that_never_opened_it_sends_nothing(): void
    {
        $this->assertSame([], $this->provider->asked);
        $this->assertSame(0, PaymentGatewayAccount::query()->where('gateway', 'kashier')->where('storefront_country', 'SA')->count());
        $this->assertSame([], CountsWhatWasPaidFor::$times);
        $this->assertSame([], $this->offered($this->decide($this->aContext('AE', $this->aCompanyIn('AE'), 'AED', gateway: 'kashier'))));
    }
}
