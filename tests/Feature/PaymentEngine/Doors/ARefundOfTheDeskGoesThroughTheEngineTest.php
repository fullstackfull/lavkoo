<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\RefundState;
use App\Models\Order;
use App\Models\PaymentAttemptRefund;
use App\Models\RefundRequest;
use App\Services\Payments\Doors\RefundsAtTheDesk;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Refund\GivenBack;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensTheRefundDeskOnTheEngine;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The refund the administration gives from a refund request goes back through the account that took the money, once, and is written down only after a yes. */
class ARefundOfTheDeskGoesThroughTheEngineTest extends TestCase
{
    use OpensTheRefundDeskOnTheEngine;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openTheRefundDeskOnTheEngine();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_two_presses_by_two_people_send_it_once_and_write_it_down_once(): void
    {
        $this->theDeskSays()->assertOk()->assertJsonMissingPath('error');
        $this->theDeskSays(who: self::THEIR_COLLEAGUE);

        self::assertSame('refunded', $this->statusOf());
        self::assertSame(1, $this->fake->provider->timesCalled('refund'));
        $refund = PaymentAttemptRefund::query()->sole();
        self::assertSame([RefundState::GIVEN_BACK, '100', RefundFlows::REFUND_ID, RefundFlows::ORDER_ID, self::THE_ONE_WHO_ASKS],
            [$refund->state, $refund->amount, (int) $refund->refund_request_id, (int) $refund->order_id, (int) $refund->asked_by]);
        self::assertSame('M-' . RefundFlows::ORDER_ID, array_values($this->fake->provider->refunds)[0]['merchant']);
        self::assertSame(1, DB::table('refund_transactions')->count());
        self::assertSame(0, DB::table('wallet_transactions')->count());
    }

    public function test_a_part_is_sent_as_a_part_and_never_more_than_is_left(): void
    {
        DB::table('refund_requests')->update(['amount' => 30.5]);
        $this->theDeskSays()->assertJsonMissingPath('error');
        self::assertSame('69.5', app(GivesMoneyBack::class)->left($this->paid));

        $this->anotherRequestOfTheOrder(amount: 90);
        $this->theDeskSays(refund: 31);
        $sent = PaymentAttemptRefund::query()->get()->sum(static fn (PaymentAttemptRefund $one): float => (float) $one->amount);
        self::assertSame(100.0, $sent, 'The order cost 100, so what is left of it is what goes back.');
    }

    public function test_where_a_refund_is_a_share_of_the_original_payment_it_is_sent_and_recorded_as_that_share(): void
    {
        $this->aRefundIsAShareOfTheOriginalPayment();
        DB::table('refund_requests')->update(['amount' => 30.5]);

        $this->theDeskSays()->assertJsonMissingPath('error');
        $this->anotherRequestOfTheOrder(amount: 69.5);
        $this->theDeskSays(refund: 31)->assertJsonMissingPath('error');

        self::assertSame(['refunded', 'refunded', 2], [$this->statusOf(), $this->statusOf(refund: 31), $this->fake->provider->timesCalled('refund')]);
        self::assertSame(['30.5', '69.5'], PaymentAttemptRefund::query()->orderBy('asked_as')->pluck('amount')->map(static fn (string $amount): string => (string) (float) $amount)->all());
    }

    public function test_what_somebody_gave_back_on_the_payments_page_is_not_left_for_the_desk(): void
    {
        app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->paid, amount: '60', askedAs: 'by-the-payments-page'));

        $this->theDeskSays()->assertJsonPath('error', translate('this_is_more_than_what_is_left_to_give_back'));
        self::assertSame(['approved', 1], [$this->statusOf(), $this->fake->provider->timesCalled('refund')]);
    }

    public function test_an_unknown_answer_is_said_asked_about_again_and_never_sent_twice(): void
    {
        $this->fake->provider->losesTheNextAnswer = true;
        $unknown = translate('nobody_knows_yet_whether_the_gateway_gave_this_back_it_is_not_sent_again');

        $this->theDeskSays()->assertJsonPath('error', $unknown);
        $this->theDeskSays()->assertJsonPath('error', $unknown);
        self::assertSame(['approved', 1], [$this->statusOf(), $this->fake->provider->timesCalled('refund')]);

        foreach (['cash', 'customer_wallet'] as $way) {
            $this->theDeskSays(paidBy: $way)->assertJsonPath('error', $this->onItsWay());
        }
        $this->theDeskSays(status: 'rejected')->assertJsonPath('error', $this->onItsWay());
        self::assertSame('approved', $this->statusOf());

        app(GivesMoneyBack::class)->say(refund: PaymentAttemptRefund::query()->sole(), wasGivenBack: true, evidence: 'The list of the provider', by: 1);
        $this->theDeskSays()->assertJsonMissingPath('error');
        self::assertSame(['refunded', 1], [$this->statusOf(), $this->fake->provider->timesCalled('refund')]);
    }

    public function test_one_that_waits_is_read_at_the_next_press(): void
    {
        $this->fake->provider->refundsAre = RefundState::WAITING;
        $this->theDeskSays()->assertJsonPath('error', translate('the_gateway_took_this_refund_and_has_not_finished_it_yet_look_again_later'));
        self::assertSame('approved', $this->statusOf());

        $key = PaymentAttemptRefund::query()->sole()->id;
        $this->fake->provider->refunds[$key]['state'] = RefundState::GIVEN_BACK;
        $this->theDeskSays()->assertJsonMissingPath('error');
        self::assertSame(['refunded', 1], [$this->statusOf(), $this->fake->provider->timesCalled('refund')]);
    }

    public function test_after_a_refusal_it_may_be_sent_again_or_given_another_way(): void
    {
        $this->fake->provider->refundsAre = RefundState::REFUSED;
        $this->theDeskSays()->assertJsonPath('error', translate('the_gateway_refused_to_give_this_money_back_and_nothing_was_sent'));

        $this->fake->provider->refundsAre = RefundState::GIVEN_BACK;
        $this->theDeskSays()->assertJsonMissingPath('error');
        self::assertSame(['refunded', 2], [$this->statusOf(), $this->fake->provider->timesCalled('refund')]);
        self::assertSame(['refund-30-1', 'refund-30-2'], PaymentAttemptRefund::query()->orderBy('asked_as')->pluck('asked_as')->all());
    }

    public function test_a_way_that_cannot_give_money_back_leaves_a_task_and_is_written_down_once_a_person_closed_it(): void
    {
        $this->theProviderIs(['capabilities' => array_values(array_filter(PaymentCapability::cases(), static fn (PaymentCapability $one): bool => $one !== PaymentCapability::REFUND))]);
        $asATask = translate('the_gateway_cannot_give_this_back_so_it_waits_for_a_person_in_refunds_to_finish_by_hand');

        $this->theDeskSays()->assertJsonPath('error', $asATask);
        $this->theDeskSays()->assertJsonPath('error', $asATask);
        $task = PaymentAttemptRefund::query()->sole();
        self::assertSame([RefundState::CLAIMED, 'approved', 0], [$task->state, $this->statusOf(), $this->fake->provider->timesCalled('refund')]);
        $this->theDeskSays(paidBy: 'cash')->assertJsonPath('error', $this->onItsWay());

        app(GivesMoneyBack::class)->settleClaim(refund: $task, wasGivenBack: true, evidence: 'Transfer 4711', by: 1);
        $this->theDeskSays()->assertJsonMissingPath('error');
        self::assertSame(['refunded', 0], [$this->statusOf(), $this->fake->provider->timesCalled('refund')]);
    }

    public function test_a_part_of_a_way_that_goes_back_whole_only_is_a_task_and_not_the_whole(): void
    {
        $this->theProviderIs(['capabilities' => array_values(array_filter(PaymentCapability::cases(), static fn (PaymentCapability $one): bool => $one !== PaymentCapability::PARTIAL_REFUND))]);
        DB::table('refund_requests')->update(['amount' => 40]);

        $this->theDeskSays()->assertJsonPath('error', translate('the_gateway_cannot_give_this_back_so_it_waits_for_a_person_in_refunds_to_finish_by_hand'));
        self::assertSame([RefundState::CLAIMED, '40', 0], [PaymentAttemptRefund::query()->sole()->state, PaymentAttemptRefund::query()->sole()->amount, $this->fake->provider->timesCalled('refund')]);
    }

    public function test_an_account_that_was_stopped_and_has_new_keys_still_gives_back(): void
    {
        $account = $this->accountThatTookIt();
        app(MerchantAccounts::class)->renewKeys(account: $account, secrets: [FakeConnector::SECRET => 'a-newer-made-up-key']);
        app(MerchantAccounts::class)->switch(account: $account->refresh(), on: false);
        $this->aMerchant(company: $account->legal_entity_id, country: 'SA', merchant: 'M-ANOTHER');

        $this->theDeskSays()->assertJsonMissingPath('error');
        self::assertSame(['refunded', 'M-' . RefundFlows::ORDER_ID], [$this->statusOf(), array_values($this->fake->provider->refunds)[0]['merchant']]);
    }

    public function test_nothing_is_sent_before_the_second_person_agrees(): void
    {
        $this->theShopSets('second_approver_refund_amount_sar', 100);
        $this->theDeskSays()->assertJsonPath('error', fn (?string $told): bool => filled($told));

        self::assertSame(['approved', 0, 0], [$this->statusOf(), $this->fake->provider->timesCalled('refund'), PaymentAttemptRefund::query()->count()]);
    }

    public function test_the_wallet_and_cash_stay_as_they_were_and_send_nothing(): void
    {
        $this->theDeskSays(paidBy: 'customer_wallet')->assertJsonMissingPath('error');

        self::assertSame(['refunded', 0, 1], [$this->statusOf(), $this->fake->provider->timesCalled('refund'), DB::table('wallet_transactions')->count()]);
        $this->theDeskSays();
        self::assertSame(0, PaymentAttemptRefund::query()->count(), 'What the wallet got is not sent through the gateway as well.');
    }

    public function test_of_two_people_who_choose_two_ways_at_one_moment_the_gateway_is_not_asked_after_the_wallet_was_paid(): void
    {
        $order = Order::query()->findOrFail(RefundFlows::ORDER_ID);
        DB::table('refund_requests')->update(['status' => 'refunded']);

        $said = app(RefundsAtTheDesk::class)->giveBack(what: GivenBack::byTheDesk(RefundFlows::REFUND_ID), order: $order, stored: 100, by: 1);

        self::assertSame([false, translate('this_money_was_given_back_already')], [$said->isDone(), $said->inWords()]);
        self::assertSame(0, $this->fake->provider->timesCalled('refund'));
    }

    public function test_an_order_of_an_old_gateway_is_written_down_as_it_always_was(): void
    {
        DB::table('payment_attempts')->delete();

        $this->theDeskSays()->assertJsonMissingPath('error');
        self::assertSame(['refunded', 0, 0], [$this->statusOf(), $this->fake->provider->timesCalled('refund'), PaymentAttemptRefund::query()->count()]);
    }

    public function test_a_shop_says_neither_that_it_went_back_nor_refuses_what_is_on_its_way(): void
    {
        $refund = RefundRequest::query()->findOrFail(RefundFlows::REFUND_ID);
        $desk = app(RefundsAtTheDesk::class);
        self::assertSame([true, false], [$desk->isThePlatformsToSend($refund, 'refunded'), $desk->isThePlatformsToSend($refund, 'rejected')]);

        $this->fake->provider->losesTheNextAnswer = true;
        $this->theDeskSays();
        self::assertTrue($desk->isThePlatformsToSend($refund, 'rejected'));
    }

    private function onItsWay(): string
    {
        return translate('this_money_already_goes_back_through_the_gateway_so_no_other_way_can_be_chosen');
    }

    private function anotherRequestOfTheOrder(float $amount): void
    {
        $line = (array) DB::table('order_details')->where('id', RefundFlows::ORDER_DETAILS_ID)->first();
        DB::table('order_details')->insert(['id' => 21] + $line);
        DB::table('refund_requests')->insert(['id' => 31, 'order_details_id' => 21, 'amount' => $amount, 'status' => 'approved']
            + (array) DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->first());
    }
}
