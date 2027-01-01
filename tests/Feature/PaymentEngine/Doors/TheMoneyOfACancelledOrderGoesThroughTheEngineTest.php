<?php

namespace Tests\Feature\PaymentEngine\Doors;

use App\Enums\Payments\RefundState;
use App\Models\CancellationReturn;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Refund\MoneyOwedAfterACancellation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\OpensTheRefundDeskOnTheEngine;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** An order that was paid through the engine and called off leaves the list of waiting customers only once its money has gone back through its account. */
class TheMoneyOfACancelledOrderGoesThroughTheEngineTest extends TestCase
{
    use OpensTheRefundDeskOnTheEngine;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openTheRefundDeskOnTheEngine();
        DB::table('refund_requests')->delete();
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['order_status' => 'canceled', 'is_guest' => 1]);
        foreach (['2027_05_05_100000_tell_a_return_by_its_pieces.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_way_it_was_paid_sends_it_once_and_takes_the_order_off_the_list(): void
    {
        $this->giveBack(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID);
        $this->giveBack(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID);

        $refund = PaymentAttemptRefund::query()->sole();
        self::assertSame([RefundState::GIVEN_BACK, '100', null, RefundFlows::ORDER_ID], [$refund->state, $refund->amount, $refund->refund_request_id, (int) $refund->order_id]);
        self::assertSame([1, 100.0], [$this->fake->provider->timesCalled('refund'), CancellationReturn::query()->sole()->amount]);
    }

    public function test_where_a_refund_is_a_share_of_the_original_payment_the_order_leaves_the_list_as_well(): void
    {
        $this->aRefundIsAShareOfTheOriginalPayment();
        $this->giveBack(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID);

        self::assertSame([1, 100.0], [$this->fake->provider->timesCalled('refund'), CancellationReturn::query()->sole()->amount]);
    }

    public function test_while_nobody_knows_the_order_stays_on_the_list_and_no_other_way_is_open(): void
    {
        $this->fake->provider->losesTheNextAnswer = true;
        $this->giveBack(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID);
        foreach ([MoneyOwedAfterACancellation::IN_CASH, MoneyOwedAfterACancellation::BY_BANK_TRANSFER, MoneyOwedAfterACancellation::NOTHING_IS_OWED] as $way) {
            $this->giveBack($way);
        }
        self::assertSame([1, 0], [$this->fake->provider->timesCalled('refund'), CancellationReturn::query()->count()]);

        app(GivesMoneyBack::class)->say(refund: PaymentAttemptRefund::query()->sole(), wasGivenBack: true, evidence: 'The list of the provider', by: 1);
        $this->giveBack(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID);
        self::assertSame([1, 1], [$this->fake->provider->timesCalled('refund'), CancellationReturn::query()->count()]);
    }

    public function test_a_transfer_by_hand_is_written_down_as_it_always_was(): void
    {
        $this->giveBack(MoneyOwedAfterACancellation::BY_BANK_TRANSFER);
        $this->giveBack(MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID);

        self::assertSame([0, 'by_bank_transfer'], [$this->fake->provider->timesCalled('refund'), CancellationReturn::query()->sole()->way]);
    }

    private function giveBack(string $way): void
    {
        $this->signedInAs(self::THE_ONE_WHO_ASKS)
            ->post('/admin/refund-section/refund/cancelled-orders/' . RefundFlows::ORDER_ID . '/give-back', ['way' => $way, 'note' => 'transfer 4711', ...$this->theirPassword()])
            ->assertRedirect();
    }
}
