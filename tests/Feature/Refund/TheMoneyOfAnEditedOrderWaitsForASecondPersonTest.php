<?php

namespace Tests\Feature\Refund;

use Illuminate\Support\Facades\DB;
use Tests\Support\Refund\OpensTheRefundDesk;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * What an edited order owes its customer is a refund too, and from the amount of its currency it waits for a second person like any other (g:297).
 *
 * The form has always asked for a note, which is the reason the second person reads. The storyline is told on an order that was edited down by
 * 40 riyals in a shop that sets the amount at 40.
 */
class TheMoneyOfAnEditedOrderWaitsForASecondPersonTest extends TestCase
{
    use OpensTheRefundDesk;
    use RestoresLanguageFiles;

    private const GIVE_IT_BACK = '/admin/orders/customer-return-amount';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openTheRefundDesk();
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', editReturnAmount: RefundFlows::RETURN_AMOUNT);
        $this->anotherOrderLikeIt();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->giveBackWhatIsOwedOn(order: RefundFlows::ORDER_ID, typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->giveBackWhatIsOwedOn(order: self::ANOTHER_ORDER, typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->isGivenBack(order: RefundFlows::ORDER_ID);
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->isGivenBack(order: self::ANOTHER_ORDER);
    }

    protected function undoTheChange(): void
    {
        DB::table('orders')->update(['edit_return_amount' => RefundFlows::RETURN_AMOUNT, 'order_amount' => RefundFlows::ORDER_AMOUNT]);
        DB::table('order_edit_histories')->update(['order_return_payment_status' => 'pending']);
        DB::table('wallet_transactions')->delete();
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->aSecondPersonApprovesFrom(RefundFlows::RETURN_AMOUNT);
    }

    /** @return array<string, string> the note this form has always asked for */
    protected function whatItAlwaysAsked(): array
    {
        return ['order_return_payment_note' => self::WHY];
    }

    protected function theProof(): array
    {
        return $this->whatItAlwaysAsked();
    }

    protected function theProofAndTheReason(): array
    {
        return $this->whatItAlwaysAsked();
    }

    protected function theProofWithoutAReason(): array
    {
        return [];
    }

    public function test_an_amount_below_the_one_that_was_set_is_given_back_with_the_note(): void
    {
        $this->aSecondPersonApprovesFrom(RefundFlows::RETURN_AMOUNT + 1);

        $this->makeTheChange($this->theProof());

        $this->assertTrue($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    /** An order edited twice hands back twice: what the first edit gave back counts, and a return that is still owed does not. */
    public function test_what_an_earlier_edit_gave_back_counts(): void
    {
        $this->aSecondPersonApprovesFrom(RefundFlows::RETURN_AMOUNT + 5);
        $earlier = ['edit_by' => 'admin', 'order_return_amount' => 5];
        DB::table('order_edit_histories')->insert($earlier + ['id' => 1001, 'order_id' => RefundFlows::ORDER_ID, 'order_return_payment_status' => 'returned']);
        DB::table('order_edit_histories')->insert($earlier + ['id' => 1002, 'order_id' => self::ANOTHER_ORDER, 'order_return_payment_status' => 'pending']);

        $this->makeTheChange($this->theProof());
        $this->assertSame(RefundFlows::RETURN_AMOUNT, (float) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('edit_return_amount'));
        $this->assertSame(1, $this->howManyRequests());

        $this->makeAnotherChange($this->theProof());
        $this->assertSame(0.0, (float) DB::table('orders')->where('id', self::ANOTHER_ORDER)->value('edit_return_amount'));
        $this->assertSame(1, $this->howManyRequests());
    }

    /** Money agreed to go to the wallet is not money agreed to be handed over by hand. */
    public function test_the_same_amount_given_back_another_way_is_another_change(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProof());
        $this->approvedBy($this->theSecondPerson());

        $this->giveBackWhatIsOwedOn(order: RefundFlows::ORDER_ID, typed: $this->theProof(), way: 'manually');

        $this->assertSame(RefundFlows::RETURN_AMOUNT, (float) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('edit_return_amount'));
        $this->assertSame(2, $this->howManyRequests());
    }

    /** The form shows an amount and the order owes one: while they differ it is this form's own refusal, and nobody is asked. */
    public function test_an_amount_the_order_does_not_owe_opens_no_request(): void
    {
        $this->theShopAsksASecondPerson();

        $this->giveBackWhatIsOwedOn(order: RefundFlows::ORDER_ID, typed: $this->theProof() + ['amount' => '41']);

        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    private function giveBackWhatIsOwedOn(int $order, array $typed, string $way = 'wallet'): string
    {
        return $this->toldBy($this->signedInAs($this->theOneWhoAsks())->post(
            self::GIVE_IT_BACK,
            $typed + ['order_id' => $order, 'amount' => RefundFlows::storedReturnAmount(), 'order_return_payment_method' => $way],
        ));
    }

    /** Given back once: the order owes nothing any more and one credit of the amount is on the wallet for it. */
    private function isGivenBack(int $order): bool
    {
        $owed = (float) DB::table('orders')->where('id', $order)->value('edit_return_amount');
        $returned = DB::table('order_edit_histories')->where('order_id', $order)->value('order_return_payment_status');

        return $owed === 0.0 && $returned !== 'pending' && DB::table('wallet_transactions')->where('credit', RefundFlows::RETURN_AMOUNT)->exists();
    }
}
