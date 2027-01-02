<?php

namespace Tests\Feature\PaymentEngine\Fawry;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Fawry\FawryConnector;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\PaysThroughFawry;
use Tests\Support\Payments\SimulatedFawry;
use Tests\Support\Payments\WalksALocalPayment;

/**
 * A Fawry number from the button to the money, and what goes wrong on the way, on the simulator.
 *
 * Fawry's documents name no currency in an answer about a payment; the description promises that it deals in EGP alone, and the engine settles by that.
 */
final class ANumberIsPaidAtAnOutletTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;
    use PaysThroughFawry;
    use WalksALocalPayment;

    private PaymentGatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->aShopWithFawry(secrets: ['number_valid_minutes' => '1440']);
    }

    public function test_a_number_is_made_for_the_attempt_and_waits_though_the_answer_says_paid(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 20:00:00', 'UTC'));
        $attempt = $this->started($this->aFawryAttempt());

        $this->assertSame([PaymentState::WAITING, '783507916'], [$attempt->state, $attempt->providerReference]);
        $this->assertEquals(
            new ShownToPay(as: ShownToPay::CODE, text: '783507916', endsAt: '2027-01-11T22:00:00+02:00', programme: 'fawry'),
            $attempt->shown,
            'The end is told in the time of Egypt.',
        );
        $this->assertNotSettled($attempt);

        $sent = $this->fawry->asked[0];
        $this->assertSame([SimulatedFawry::STAGING, '/ECommerceWeb/Fawry/payments/charge'], [$sent['host'], $sent['path']]);
        $this->assertSame(['125.50', 'EGP', '01001234567', 'PayAtFawry'], [$sent['body']['amount'], $sent['body']['currencyCode'], $sent['body']['customerMobile'], $sent['body']['paymentMethod']]);
        $this->assertArrayNotHasKey('customerName', $sent['body']);
        $this->assertArrayNotHasKey('customerProfileId', $sent['body']);
    }

    public function test_a_price_with_piastres_is_shown_and_asked_for_exactly(): void
    {
        $attempt = $this->started($this->aFawryAttempt(amount: 1250.50));

        $this->assertStringContainsString('1,250.50', $this->comesBack($attempt)->assertOk()->getContent());
        $this->assertSame(['1250.50', 'EGP'], [$this->fawry->asked[0]['body']['amount'], $this->fawry->asked[0]['body']['currencyCode']]);
    }

    public function test_no_key_and_no_phone_is_written_into_the_log(): void
    {
        $this->openTheDoorOfNotifications();
        $logged = '';
        Event::listen(MessageLogged::class, static function (MessageLogged $line) use (&$logged): void {
            $logged .= $line->message . json_encode($line->context);
        });
        $lost = $this->aFawryAttempt();
        $this->fawry->loseTheNextAnswer();
        $this->started($lost);
        $attempt = $this->started($this->aFawryAttempt());
        $this->fawry->pays($attempt->id);
        $this->isTold($this->fawry->notification($attempt->id, signedWith: 'another key'), $this->account);
        $this->isTold($this->fawry->notification($attempt->id), $this->account);

        $this->assertSame(PaymentState::COLLECTED, $this->rowOf($attempt)->state);
        foreach (['made-up-key-one', '01001234567', '1001234567', 'Mona', 'mona@'] as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }
    }

    public function test_a_page_opened_ten_times_shows_one_number(): void
    {
        $attempt = $this->aFawryAttempt();
        $shown = [];

        foreach (range(1, 10) as $ignored) {
            $shown[] = $this->started($attempt)->shown->text;
            $this->comesBack($attempt)->assertOk();
        }

        $this->assertSame(['783507916'], array_values(array_unique($shown)));
        $this->assertSame(1, $this->fawry->countOf('/payments/charge'));
        $this->assertCount(1, $this->fawry->orders);
    }

    public function test_two_presses_at_once_send_one_request(): void
    {
        $attempt = $this->aFawryAttempt();
        $provider = app(AsksTheProvider::class);

        $provider->start(attemptId: $attempt->id, returnTo: 'https://shop.test/back', notifyAt: '');
        $provider->start(attemptId: $attempt->id, returnTo: 'https://shop.test/back', notifyAt: '');
        // Both pages held the attempt as it was before either was answered.
        $again = app(FawryConnector::class)->start(account: $this->opened(), attempt: $this->rowOf($attempt)->toAttempt(), returnTo: '', notifyAt: '');

        $this->assertSame(1, $this->fawry->countOf('/payments/charge'));
        $this->assertSame('783507916', $again->reference);
    }

    public function test_money_in_another_currency_is_not_settled(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $this->fawry->pays($attempt->id, ['currencyCode' => 'USD']);

        $this->comesBack($attempt);

        $this->assertSame(PaymentState::IN_REVIEW, $this->rowOf($attempt)->state);
        $this->assertNotSettled($attempt);
    }

    public function test_money_paid_at_an_outlet_settles_once_and_the_fee_is_not_taken_for_the_amount(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $number = $this->fawry->pays($attempt->id);

        foreach (range(1, 3) as $ignored) {
            $this->comesBack($attempt)->assertRedirectContains('payment-success');
        }

        $this->assertSettledOnce($attempt, $number);
        $kept = $this->rowOf($attempt)->kept;
        $this->assertSame(['127.5', '2', 'PAYATFAWRY'], [$kept['fawry_paid_amount'], $kept['fawry_fees'], $kept['fawry_paid_by']]);
    }

    public function test_an_order_at_another_amount_is_not_settled(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $this->fawry->pays($attempt->id, ['orderAmount' => 125.49]);

        $this->comesBack($attempt);

        $this->assertSame([PaymentState::IN_REVIEW, AttemptRaised::ANOTHER_AMOUNT], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        $this->assertNotSettled($attempt);
    }

    public function test_a_number_never_lives_longer_than_the_goods_are_kept(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 20:00:00', 'UTC'));
        $this->theGoodsAreHeldFor(minutes: 15);

        $attempt = $this->started($this->aFawryAttempt(lines: [1]));

        $this->assertSame((string) now()->addMinutes(15)->getTimestampMs(), $this->fawry->asked[0]['body']['paymentExpiry']);
        $this->assertSame('2027-01-10T22:15:00+02:00', $attempt->shown->endsAt);
    }

    public function test_without_minutes_or_a_hold_no_end_is_sent_and_the_one_fawry_names_is_shown(): void
    {
        $accounts = app(MerchantAccounts::class);
        $accounts->switch(account: $accounts->verify(account: $accounts->renewKeys(account: $this->account, secrets: ['number_valid_minutes' => '0']), by: 1), on: true);
        $attempt = $this->started($this->aFawryAttempt());

        $this->assertArrayNotHasKey('paymentExpiry', $this->fawry->asked[0]['body']);
        $this->assertNotNull($attempt->shown->endsAt);
    }

    public function test_a_number_that_ended_is_ended_here_and_another_may_be_asked_for(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $attempt = $this->started($this->aFawryAttempt(order: $order));
        $this->fawry->becomes($attempt->id, 'EXPIRED');

        $this->travel(10)->minutes();
        app(FollowsAttempts::class)->follow();
        $this->assertSame(PaymentState::EXPIRED, $this->rowOf($attempt)->state);

        $second = $this->started($this->aFawryAttempt(order: $order));
        $this->assertSame('783507917', $second->providerReference);
    }

    public function test_a_cancelled_number_is_ended_by_what_fawry_then_says(): void
    {
        $attempt = $this->started($this->aFawryAttempt());

        $answer = app(FawryConnector::class)->end(account: $this->opened(), attempt: $attempt);

        $this->assertSame(PaymentState::CANCELLED, $answer->state);
        $this->assertSame(0, $this->fawry->countOf('/payments/refund') + $this->fawry->countOf('/payment/cancel'), 'Neither of the two others is asked for.');
        $this->assertSame(PaymentState::CANCELLED, app(FawryConnector::class)->end(account: $this->opened(), attempt: $attempt)->state, 'Cancelled twice is cancelled.');
    }

    public function test_a_number_paid_in_the_moment_it_is_cancelled_is_paid(): void
    {
        $attempt = $this->started($this->aFawryAttempt());
        $this->fawry->pays($attempt->id);

        $this->assertSame(PaymentState::COLLECTED, app(FawryConnector::class)->end(account: $this->opened(), attempt: $attempt)->state);
    }

    public function test_money_after_the_goods_were_let_go_of_is_recorded_for_a_person_and_sends_no_parcel(): void
    {
        $this->theGoodsAreHeldFor(minutes: 15);
        $attempt = $this->started($this->aFawryAttempt(lines: [1]));
        $this->fawry->pays($attempt->id);

        $this->travel(16)->minutes();
        $this->comesBack($attempt);

        $this->assertRecordedForAPerson($attempt, AttemptRaised::AFTER_THE_HOLD_ENDED);
    }

    public function test_money_after_the_number_was_said_to_have_ended_is_recorded_all_the_same(): void
    {
        $this->theGoodsAreHeldFor(minutes: 15);
        $attempt = $this->started($this->aFawryAttempt(lines: [1]));
        $this->fawry->becomes($attempt->id, 'EXPIRED');
        $this->comesBack($attempt);
        $this->assertSame(PaymentState::EXPIRED, $this->rowOf($attempt)->state);

        $this->travel(16)->minutes();
        $this->fawry->pays($attempt->id);
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        $this->assertRecordedForAPerson($attempt, AttemptRaised::AFTER_THE_HOLD_ENDED);
    }

    public function test_money_after_the_order_was_cancelled_is_recorded_for_a_person_and_sends_no_parcel(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $attempt = $this->started($this->aFawryAttempt(order: $order));
        DB::table('orders')->where('id', $order)->update(['order_status' => 'canceled']);
        $this->fawry->pays($attempt->id);

        $this->comesBack($attempt);

        $this->assertRecordedForAPerson($attempt, AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED);
    }

    public function test_an_answer_that_never_came_is_asked_for_and_the_number_is_found(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $attempt = $this->aFawryAttempt(order: $order);
        $this->fawry->loseTheNextAnswer();
        $attempt = $this->started($attempt);
        $this->assertSame([PaymentState::UNKNOWN, null], [$attempt->state, $attempt->providerReference]);
        $this->assertNull($attempt->shown);

        $this->travel(10)->minutes();
        app(FollowsAttempts::class)->follow();

        $found = $this->rowOf($attempt)->toAttempt();
        $this->assertSame([PaymentState::WAITING, '783507916'], [$found->state, $found->providerReference]);
        $this->assertSame('783507916', $found->shown->text);
        $this->assertSame(1, $this->fawry->countOf('/payments/charge'));
    }

    public function test_while_nobody_knows_whether_a_number_was_made_no_second_payment_is_begun(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $attempt = $this->aFawryAttempt(order: $order);
        $this->fawry->loseTheNextAnswer();
        $this->started($attempt);
        $this->fawry->orders = [];

        $this->expectException(PaymentIsStillDecidedException::class);
        $this->aFawryAttempt(order: $order);
    }

    public function test_an_answer_about_another_reference_or_another_amount_shows_no_number(): void
    {
        foreach ([['merchantRefNumber' => str_repeat('a', 32)], ['orderAmount' => 1.0]] as $instead) {
            $this->fawry->answersInstead = $instead;
            $attempt = $this->started($this->aFawryAttempt());

            $this->assertNull($attempt->providerReference);
            $this->assertNotSame(PaymentState::WAITING, $attempt->state);
        }
    }

    public function test_a_customer_without_an_egyptian_mobile_is_sent_to_nobody(): void
    {
        $attempt = $this->started($this->aFawryAttempt(phone: '+966501234567'));

        $this->assertSame(PaymentState::FAILED, $attempt->state);
        $this->assertSame([], $this->fawry->asked);
        $this->assertSame('not_sent_customer_phone_not_egyptian', $this->rowOf($attempt)->events()->value('said'));
    }

    private function opened(): AccountInUse
    {
        return app(MerchantAccounts::class)->open(account: $this->account->refresh());
    }

    private function assertNotSettled(Attempt $attempt): void
    {
        $this->assertFalse((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        $this->assertSame(0, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);
    }
}
