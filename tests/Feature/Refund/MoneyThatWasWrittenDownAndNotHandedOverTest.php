<?php

namespace Tests\Feature\Refund;

use App\Models\CancellationReturn;
use App\Models\MoneyNotHandedOver;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Contracts\GivesBack;
use App\Services\Refund\MaySendBack;
use App\Services\Refund\MoneyGivenAnotherWay;
use App\Services\Refund\MoneyOwedAfterACancellation;
use App\Services\Refund\NotHandedOver;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\SendsMoneyBackFromThePageOfMyFatoorah;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An order of 100 has on record that some of its money was given back another way, and a person sends money of the same payment through the gateway. What
 * comes to more than 100 is not sent until they say that the recorded money was not handed over; then the record is corrected and the two never stand together.
 */
class MoneyThatWasWrittenDownAndNotHandedOverTest extends TestCase
{
    use RestoresLanguageFiles;
    use SendsMoneyBackFromThePageOfMyFatoorah;

    private const THE_REFUND_OF_THE_DESK = 'refund-' . RefundFlows::REFUND_ID;

    private const THE_CANCELLATION = 'cancellation-' . RefundFlows::ORDER_ID;

    private const SAID = 'The cash box still has it';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->theOrderWasPaidThroughMyFatoorah();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_more_than_was_paid_waits_until_a_person_says_what_was_not_handed_over(): void
    {
        $this->theDeskWrote(60, 'cash');

        $this->thePageSends(60)->assertSessionHas(MaySendBack::SHOWN . '.records', [
            ['name' => self::THE_REFUND_OF_THE_DESK, 'order' => RefundFlows::ORDER_ID, 'way' => 'cash', 'amount' => 60.0],
        ]);
        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK]);
        $this->thePageSends(60, [], self::SAID);
        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK], '   ');
        self::assertSame([[], 0, 'cash'], [$this->sentBack(), MoneyNotHandedOver::query()->count(), $this->theWayOfTheDesk()]);

        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK], self::SAID);
        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK], self::SAID);

        self::assertSame([[60.0], 'digitally_paid'], [$this->sentBack(), $this->theWayOfTheDesk()]);
        $mark = MoneyNotHandedOver::query()->sole();
        self::assertSame(['cash', 60.0, self::SAID, 1], [$mark->way, (float) $mark->amount, $mark->reason, $mark->admin_id]);
        $line = DB::table('audit_logs')->where('action', 'order.money_was_not_handed_over')->sole();
        self::assertStringContainsString(self::SAID, (string) $line->context);
        self::assertStringContainsString('cash', (string) $line->before);
    }

    public function test_the_rest_goes_back_after_it_and_not_a_halala_more(): void
    {
        $this->theDeskWrote(60, 'cash');
        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK], self::SAID);

        $this->thePageSends(40.01, comment: 'too much');
        $this->thePageSends(40, comment: 'the rest');
        $this->thePageSends(0.01, comment: 'one more');

        self::assertSame([60.0, 40.0], $this->sentBack());
    }

    public function test_where_nothing_exceeds_nothing_is_asked(): void
    {
        $this->theDeskWrote(60, 'cash');

        $this->thePageSends(40)->assertSessionMissing(MaySendBack::SHOWN);

        self::assertSame([[40.0], 0, 'cash'], [$this->sentBack(), MoneyNotHandedOver::query()->count(), $this->theWayOfTheDesk()]);
    }

    public function test_a_tick_changes_nothing_where_nothing_exceeds(): void
    {
        $this->theDeskWrote(60, 'cash');

        $this->thePageSends(40, [self::THE_REFUND_OF_THE_DESK], self::SAID);

        self::assertSame([[40.0], 0, 'cash'], [$this->sentBack(), MoneyNotHandedOver::query()->count(), $this->theWayOfTheDesk()]);
    }

    public function test_what_is_in_the_wallet_cannot_be_said_away(): void
    {
        $this->theDeskWrote(60, 'customer_wallet');

        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK], self::SAID)->assertSessionMissing(MaySendBack::SHOWN);

        self::assertSame([[], 0, 'customer_wallet'], [$this->sentBack(), MoneyNotHandedOver::query()->count(), $this->theWayOfTheDesk()]);
    }

    public function test_the_return_of_an_edit_is_asked_about_once(): void
    {
        $edit = DB::table('order_edit_histories')->insertGetId([
            'order_id' => RefundFlows::ORDER_ID, 'order_return_amount' => 20, 'order_return_payment_status' => 'returned', 'order_return_payment_method' => 'manually',
        ]);
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['order_amount' => 80]);

        $this->thePageSends(100);
        self::assertSame([], $this->sentBack());
        $this->thePageSends(100, ['order_edit-' . $edit], self::SAID);

        self::assertSame([[100.0], 'order_edit'], [$this->sentBack(), MoneyNotHandedOver::query()->sole()->source_type]);
    }

    #[DataProvider('waysByHand')]
    public function test_a_cancelled_order_waits_again_with_what_is_left(string $way): void
    {
        $this->theOrderIsCancelled();
        $this->theListSays($way);
        self::assertSame(0, $this->howManyWait());

        $this->thePageSends(60, [self::THE_CANCELLATION], self::SAID);

        self::assertSame([[60.0], 1, 40.0], [$this->sentBack(), $this->howManyWait(), $this->owed()]);

        $this->theListSays($way);
        self::assertSame([0, 40.0], [$this->howManyWait(), CancellationReturn::query()->sole()->amount]);
    }

    /** @return array<string, array{string}> */
    public static function waysByHand(): array
    {
        return ['cash' => [MoneyOwedAfterACancellation::IN_CASH], 'a transfer' => [MoneyOwedAfterACancellation::BY_BANK_TRANSFER]];
    }

    public function test_where_the_gateway_refuses_neither_stands(): void
    {
        $this->theOrderIsCancelled();
        $this->theListSays(MoneyOwedAfterACancellation::IN_CASH);
        $this->myFatoorahAnswers(yes: false);

        $this->thePageSends(100, [self::THE_CANCELLATION], self::SAID);

        self::assertSame([[], 1, 100.0], [$this->sentBack(), $this->howManyWait(), $this->owed()]);
    }

    public function test_a_second_person_is_asked_whatever_the_amount(): void
    {
        $this->theShopSets('second_approver_refund_amount_sar', 5000);
        $this->theDeskWrote(60, 'cash');

        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK], self::SAID)->assertSessionHas(MaySendBack::SHOWN);
        self::assertSame([[], 'cash', 1], [$this->sentBack(), $this->theWayOfTheDesk(), DB::table('approval_requests')->count()]);

        $this->approvedBy($this->anotherMaster());
        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK], 'Another word');
        self::assertSame([], $this->sentBack(), 'what was approved is what was written');
        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK], self::SAID);

        self::assertSame([[60.0], 'digitally_paid'], [$this->sentBack(), $this->theWayOfTheDesk()]);
    }

    public function test_the_form_shows_the_record_and_keeps_what_was_typed(): void
    {
        $this->theDeskWrote(60, 'cash');
        $this->thePageSends(60, [self::THE_REFUND_OF_THE_DESK]);

        $form = view('admin-views.order._not-handed-over', [
            'paymentId' => $this->taken->payment_request_id, 'currency' => 'SAR', 'id' => 'here', 'errors' => new ViewErrorBag(),
        ])->render();

        self::assertStringContainsString('value="' . self::THE_REFUND_OF_THE_DESK . '"', $form);
        self::assertStringContainsString(translate('the_money_went_back_in_cash'), $form);
        self::assertSame('', trim(view('admin-views.order._not-handed-over', ['paymentId' => 'another', 'currency' => 'SAR', 'id' => 'there'])->render()));
    }

    public function test_the_door_of_the_engine_keeps_the_same_rule(): void
    {
        $this->theDeskWrote(60, 'cash');
        $attempt = $this->theOrderWasPaidThroughTheEngineToo();
        $this->engineRefuses($attempt, MoneyGivenAnotherWay::ON_RECORD);

        app(GivesBack::class)->askRefund(
            attempt: $attempt->toAttempt(), amount: '60', idempotencyKey: 'again', said: NotHandedOver::said(records: [self::THE_REFUND_OF_THE_DESK], reason: self::SAID, by: 1),
        );

        self::assertSame(['digitally_paid', 1], [$this->theWayOfTheDesk(), PaymentAttemptRefund::query()->count()]);
    }

    private function engineRefuses(PaymentAttempt $attempt, string $why): void
    {
        try {
            app(GivesBack::class)->askRefund(attempt: $attempt->toAttempt(), amount: '60', idempotencyKey: 'first');
            self::fail('Nothing refused it.');
        } catch (DomainException $refusal) {
            self::assertSame([$why, 0], [$refusal->getMessage(), PaymentAttemptRefund::query()->count()]);
        }
    }

    private function theOrderWasPaidThroughTheEngineToo(): PaymentAttempt
    {
        $attempt = (new PaymentAttempt())->forceFill($this->paid->getAttributes());
        $attempt->save();

        return $attempt->refresh();
    }

    private function theListSays(string $way): void
    {
        $this->signedInAs(self::THEIR_COLLEAGUE)
            ->post('/admin/refund-section/refund/cancelled-orders/' . RefundFlows::ORDER_ID . '/give-back', ['way' => $way, 'note' => 'agreed', ...$this->theirPassword()])
            ->assertRedirect();
    }

    private function howManyWait(): int
    {
        return app(MoneyOwedAfterACancellation::class)->count();
    }

    private function owed(): float
    {
        return app(MoneyOwedAfterACancellation::class)->owedOn(Order::query()->findOrFail(RefundFlows::ORDER_ID));
    }

    private function theWayOfTheDesk(): string
    {
        return (string) DB::table('refund_transactions')->value('payment_method');
    }
}
