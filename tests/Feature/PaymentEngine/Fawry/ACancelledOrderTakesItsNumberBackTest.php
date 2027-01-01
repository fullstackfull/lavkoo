<?php

namespace Tests\Feature\PaymentEngine\Fawry;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Events\OrderChangedStatus;
use App\Models\PaymentAccountWay;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\EndsAnAttempt;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\PaysThroughFawry;
use Tests\Support\Payments\WalksALocalPayment;

/** A number of Fawry lives as long as the goods are kept for it, and no longer than its order. On the simulator. */
final class ACancelledOrderTakesItsNumberBackTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;
    use PaysThroughFawry;
    use WalksALocalPayment;

    private PaymentGatewayAccount $account;

    private int $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->aShopWithFawry();
        $this->order = $this->anOrderOf('EG', (int) $this->account->legal_entity_id, 125.50);
    }

    public function test_the_number_is_cancelled_at_fawry_and_asked_for_once(): void
    {
        $attempt = $this->started($this->aFawryAttempt(order: $this->order));

        $this->cancelTheOrder();
        $this->cancelTheOrder();

        $this->assertSame([PaymentState::CANCELLED, null], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        $this->assertSame(['CANCELED'], array_column($this->fawry->orders, 'orderStatus'));
        $this->assertNothingWasGivenBack();
    }

    public function test_a_number_paid_before_it_could_be_cancelled_is_money_for_a_person(): void
    {
        $attempt = $this->started($this->aFawryAttempt(order: $this->order));
        $this->fawry->pays($attempt->id);

        $this->cancelTheOrder();

        $this->assertRecordedForAPerson($attempt, AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED);
        $this->assertNothingWasGivenBack();
    }

    public function test_while_fawry_is_out_of_reach_it_stays_listed_and_is_cancelled_later(): void
    {
        $attempt = $this->started($this->aFawryAttempt(order: $this->order));
        $this->fawry->isOutOfReach = true;

        $this->cancelTheOrder();
        $this->assertSame([PaymentState::WAITING, AttemptRaised::OPEN_AFTER_THE_ORDER_WAS_CANCELLED], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);

        $this->fawry->isOutOfReach = false;
        $this->travel(40)->minutes();
        app(FollowsAttempts::class)->follow();
        $this->assertSame([PaymentState::CANCELLED, null], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
    }

    public function test_a_person_ends_the_number_at_fawry_as_well(): void
    {
        $attempt = $this->started($this->aFawryAttempt(order: $this->order));
        $this->travel(31)->minutes();

        app(EndsAnAttempt::class)->end(attemptId: $attempt->id, because: 'The customer asked', by: 12);

        $this->assertSame([PaymentState::CANCELLED, 12], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->ended_by]);
        $this->assertSame(['CANCELED'], array_column($this->fawry->orders, 'orderStatus'));
    }

    public function test_the_hours_a_shop_chose_are_the_life_of_the_number(): void
    {
        $attempt = $this->aNumberKeptFor(hours: 24);

        $this->assertSame((string) now()->addHours(24)->getTimestampMs(), $this->fawry->asked[0]['body']['paymentExpiry']);
        $this->assertSame('2027-01-11T22:00:00+02:00', $attempt->shown->endsAt);

        $this->travel(23)->hours();
        $number = $this->fawry->pays($attempt->id);
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, $number);
    }

    public function test_minutes_named_at_the_account_shorten_the_number_and_the_hold_together(): void
    {
        $accounts = app(MerchantAccounts::class);
        $accounts->switch(account: $accounts->verify(account: $accounts->renewKeys(account: $this->account, secrets: ['number_valid_minutes' => '90']), by: 1), on: true);

        $attempt = $this->aNumberKeptFor(hours: 24);

        $until = now()->addMinutes(90);
        $this->assertSame((string) $until->getTimestampMs(), $this->fawry->asked[0]['body']['paymentExpiry']);
        $this->assertSame($until->toDateTimeString(), $this->rowOf($attempt)->held_until->toDateTimeString());
    }

    private function aNumberKeptFor(int $hours): Attempt
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-10 20:00:00', 'UTC'));
        $this->theGoodsAreHeldFor(minutes: 15);
        PaymentAccountWay::query()->create([
            'account_id' => $this->account->id, 'market' => 'EG', 'company_id' => $this->account->legal_entity_id, 'currency' => 'EGP',
            'kind' => 'pay_code', 'programme' => 'fawry', 'pays' => true, 'shows' => true, 'hold_hours' => $hours,
        ]);

        return $this->started($this->aFawryAttempt(lines: [1], way: ['kind' => 'pay_code', 'programme' => 'fawry']));
    }

    private function cancelTheOrder(): void
    {
        DB::table('orders')->where('id', $this->order)->update(['order_status' => 'canceled']);
        event(new OrderChangedStatus(orderId: $this->order, status: 'canceled'));
        $this->app->terminate();
    }

    private function assertNothingWasGivenBack(): void
    {
        $this->assertSame(0, $this->fawry->countOf('/payments/refund') + $this->fawry->countOf('/payment/cancel'));
    }
}
