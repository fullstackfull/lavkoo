<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAccountWay;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\Payments\CountsWhatWasPaidFor;

/** Nobody can take a code of Basata back, so it may be paid after everything else is over. And what is opened in one market is not open in another. */
final class ACodeOfBasataIsPaidLateTest extends KashierTestCase
{
    public function test_a_code_paid_after_its_order_was_cancelled_is_kept_shown_and_ships_nothing(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $attempt = $this->started($this->aKashierAttempt($this->basata(), order: $order));
        DB::table('orders')->where('id', $order)->update(['order_status' => 'canceled']);

        $this->isTold($this->provider->notification($this->provider->pay($attempt->id)))->assertOk();

        $this->assertKeptForAPerson($attempt, AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED);
    }

    public function test_a_code_paid_after_the_goods_were_let_go_of_is_kept_and_shown(): void
    {
        $attempt = $this->started($this->aKashierAttempt($this->basata()));
        DB::table('payment_attempts')->where('id', $attempt->id)->update(['held_until' => now()->subHour()]);

        $this->isTold($this->provider->notification($this->provider->pay($attempt->id)))->assertOk();

        $this->assertKeptForAPerson($attempt, AttemptRaised::AFTER_THE_HOLD_ENDED);
    }

    public function test_instapay_opened_in_one_market_is_not_taken_in_another(): void
    {
        $there = $this->aShopWithKashier(merchant: 'MID-2-2', market: 'KW');
        PaymentAccountWay::query()->where(['account_id' => $there->id, 'kind' => PaymentMethodKind::INSTAPAY->value])->delete();

        $this->assertNotNull($this->started($this->aKashierAttempt(PaymentMethodKind::INSTAPAY))->shown);
        $asked = count($this->provider->asked);
        try {
            $this->aKashierAttempt(PaymentMethodKind::INSTAPAY, market: 'KW');
            $this->fail('InstaPay was begun where nobody opened it.');
        } catch (PaymentWayNotOfferedException) {
            $this->assertCount($asked, $this->provider->asked);
        }
    }

    public function test_no_key_phone_or_name_is_written_into_the_log_on_the_whole_way(): void
    {
        $logged = '';
        Event::listen(MessageLogged::class, static function (MessageLogged $line) use (&$logged): void {
            $logged .= $line->message . json_encode($line->context);
        });
        $wallet = $this->started($this->aKashierAttempt(PaymentMethodKind::MOBILE_WALLET, from: ['address' => '+201010101010', 'agreed' => true]));
        $paid = $this->provider->pay($wallet->id);
        $this->isTold($this->provider->notification($paid, signedWith: 'another key'));
        $this->provider->loseTheAnswerTo('GENERATE_CODE');
        $this->started($this->aKashierAttempt($this->basata()));
        $this->isTold($this->provider->notification($paid));
        $this->assertSettledOnce($wallet, $paid);

        foreach (['ksk_test_', 'payment-key-of', '01010101010', '01001234567', 'Mona', 'mona@'] as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }
    }

    private function basata(): ChosenWay
    {
        return new ChosenWay(kind: PaymentMethodKind::PAY_CODE, programme: 'basata');
    }

    private function assertKeptForAPerson(Attempt $attempt, AttemptRaised $why): void
    {
        $row = $this->rowOf($attempt);

        $this->assertSame([PaymentState::COLLECTED, $why, null], [$row->state, $row->raised, $row->carried_out_at]);
        $this->assertTrue((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        $this->assertSame(0, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);
        $this->assertSame(1, DB::table('payment_follow_ups')->count());
    }
}
