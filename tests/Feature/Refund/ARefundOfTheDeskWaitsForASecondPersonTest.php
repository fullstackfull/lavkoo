<?php

namespace Tests\Feature\Refund;

use App\Services\RefundStatusService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Refund\OpensTheRefundDesk;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A large refund of the refund desk asks for a typed reason and, from the amount the shop sets for its currency, for a second person (g:297).
 *
 * The desk has always asked for a note before it gives money back, and that note is the reason the second person reads: nobody types the same
 * thing twice. The storyline is told on a refund of 100 riyals in a shop that sets the amount at 100, by two employees of the orders module.
 */
class ARefundOfTheDeskWaitsForASecondPersonTest extends TestCase
{
    use OpensTheRefundDesk;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->openTheRefundDesk();
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1);
        RefundFlows::seedRefundRequest();
        $this->anotherOrderLikeIt();
        DB::table('refund_requests')->insert(
            ['id' => self::ANOTHER_REFUND, 'order_id' => self::ANOTHER_ORDER, 'order_details_id' => self::ANOTHER_LINE]
            + (array) DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->first(),
        );
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the change the storyline is told of ------------------------------------------------------------------------------

    protected function makeTheChange(array $typed): string
    {
        return $this->toldBy($this->theDeskAnswers(typed: $typed));
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->toldBy($this->theDeskAnswers(typed: $typed, refund: self::ANOTHER_REFUND));
    }

    protected function theChangeIsMade(): bool
    {
        return $this->isPaidBack(refund: RefundFlows::REFUND_ID);
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->isPaidBack(refund: self::ANOTHER_REFUND);
    }

    protected function undoTheChange(): void
    {
        DB::table('refund_requests')->update(['status' => 'approved', 'approved_note' => null]);
        DB::table('refund_transactions')->delete();
        DB::table('wallet_transactions')->delete();
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->aSecondPersonApprovesFrom(100);
    }

    /** @return array<string, string> the note this desk has always asked for */
    protected function whatItAlwaysAsked(): array
    {
        return ['approved_note' => self::WHY];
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

    // ---- from which amount, and in which money ----------------------------------------------------------------------------

    public function test_a_refund_below_the_amount_is_paid_with_the_note_and_nobody_is_asked(): void
    {
        $this->aSecondPersonApprovesFrom('100.01');

        $this->makeTheChange($this->theProof());

        $this->assertTrue($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    /** One figure cannot serve six currencies, so the amount of one of them says nothing about a refund in another. */
    public function test_the_amount_of_another_currency_says_nothing_about_this_refund(): void
    {
        $this->aSecondPersonApprovesFrom(1, currency: 'kwd');

        $this->makeTheChange($this->theProof());

        $this->assertTrue($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    /** An order sold in dinars is given back in dinars, and it is the amount set for dinars that a hundred of them is compared with. */
    public function test_an_order_sold_in_another_currency_is_judged_in_the_money_it_was_sold_in(): void
    {
        $this->theOrderWasSoldIn(market: 'KW', currency: 'KWD');
        $this->aSecondPersonApprovesFrom(1000, currency: 'sar');
        $this->aSecondPersonApprovesFrom(100, currency: 'kwd');

        $this->makeTheChange($this->theProof());

        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(['amount' => 100.0, 'currency' => 'KWD', 'country' => 'KW'], $this->whatTheLastRequestIsWorth());
    }

    /** A refund cut into pieces is still the same refund: what has gone back for the order already counts. */
    public function test_what_already_went_back_for_the_same_order_counts(): void
    {
        $this->aSecondPersonApprovesFrom(150);
        $this->anotherLineOfTheSameOrderWentBack(amount: 50);

        $this->makeTheChange($this->theProof());
        $this->assertFalse($this->theChangeIsMade(), 'fifty went back and a hundred would follow');
        $this->assertSame(100.0, $this->whatTheLastRequestIsWorth()['amount'], 'the second person is asked about what is about to go');

        $this->makeAnotherChange($this->theProof());
        $this->assertTrue($this->theOtherChangeIsMade(), 'a hundred of another order is below the amount');
    }

    /** Seventy and ten halalas are eighty, however a computer adds them up: a sum that reaches the amount to its last decimal has reached it. */
    public function test_two_parts_that_make_up_the_amount_exactly_ask_a_second_person(): void
    {
        $this->aSecondPersonApprovesFrom('0.80');
        $this->anotherLineOfTheSameOrderWentBack(amount: 0.7);
        DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->update(['amount' => 0.1]);

        $this->makeTheChange($this->theProof());

        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(0.1, $this->whatTheLastRequestIsWorth()['amount']);
    }

    /** @return array<string, array{0: float|string}> */
    public static function valuesThatSwitchItOff(): array
    {
        return ['nothing' => [''], 'zero' => ['0'], 'a word' => ['many'], 'less than nothing' => ['-5']];
    }

    #[DataProvider('valuesThatSwitchItOff')]
    public function test_a_value_that_is_no_amount_asks_nobody(float|string $value): void
    {
        $this->aSecondPersonApprovesFrom($value);

        $this->makeTheChange($this->theProof());

        $this->assertTrue($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    // ---- which decision, and what the second person is told ----------------------------------------------------------------

    /** Agreeing that a refund is due, or refusing it, gives nobody any money. */
    public function test_a_decision_that_pays_nothing_waits_for_nobody(): void
    {
        $this->theShopAsksASecondPerson();
        DB::table('refund_requests')->update(['status' => 'pending']);

        $this->signedInAs($this->theOneWhoAsks())->postJson(self::UPDATE_REFUND_STATUS, ['id' => RefundFlows::REFUND_ID, 'refund_status' => 'approved'] + $this->theProof());
        $this->signedInAs($this->theOneWhoAsks())->postJson(self::UPDATE_REFUND_STATUS, ['id' => self::ANOTHER_REFUND, 'refund_status' => 'rejected', 'rejected_note' => 'not returned']);

        $this->assertSame(['approved', 'rejected'], DB::table('refund_requests')->orderBy('id')->pluck('status')->all());
        $this->assertSame(0, $this->howManyRequests());
    }

    /** What was approved is that refund, that way: a refund to the wallet is not an approval to pay the same money out by hand. */
    public function test_the_same_refund_paid_another_way_is_another_change(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProof());
        $this->approvedBy($this->theSecondPerson());

        $this->theDeskAnswers(typed: $this->theProof(), paidBy: 'cash', saying: 'paid at the counter');

        $this->assertSame('approved', DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->value('status'));
        $this->assertSame(2, $this->howManyRequests());
    }

    public function test_the_second_person_is_told_the_money_the_order_and_the_market(): void
    {
        $this->theShopAsksASecondPerson();

        $this->makeTheChange($this->theProof());

        $request = $this->theLastRequest();
        $this->assertSame(['amount' => 100.0, 'currency' => 'SAR', 'country' => 'SA'], $this->whatTheLastRequestIsWorth(), 'an order that names no market is of the default one');
        $this->assertSame('orders', $request->permission, 'whoever answers holds the module of the desk');
        $page = $this->signedInAs($this->theSecondPerson())->get(route('admin.marketplace.approvals.index'))->assertOk()->getContent();
        foreach ([$request->reference, self::WHY, 'Orders admin', (string) RefundFlows::ORDER_ID, 'customer_wallet'] as $said) {
            $this->assertStringContainsString($said, $page);
        }
    }

    /** What the desk refuses by itself is refused before anybody else is asked about it. */
    public function test_a_refund_the_desk_refuses_opens_no_request(): void
    {
        $this->theShopAsksASecondPerson();
        DB::table('users')->update(['loyalty_point' => 0]);

        $this->makeTheChange($this->theProof());

        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    private function theDeskAnswers(array $typed, int $refund = RefundFlows::REFUND_ID, string $paidBy = 'customer_wallet', string $saying = 'wallet'): TestResponse
    {
        return $this->signedInAs($this->theOneWhoAsks())->postJson(
            self::UPDATE_REFUND_STATUS,
            ['id' => $refund, 'refund_status' => 'refunded', 'payment_method' => $paidBy, 'payment_info' => $saying] + $typed,
        );
    }

    /** Paid once: the request says so, and the money is on the customer's wallet exactly one time. */
    private function anotherLineOfTheSameOrderWentBack(float $amount): void
    {
        DB::table('refund_requests')->insert([
            'id' => 40, 'order_details_id' => 41, 'customer_id' => RefundFlows::CUSTOMER_ID, 'order_id' => RefundFlows::ORDER_ID,
            'status' => 'refunded', 'amount' => $amount,
        ]);
    }

    private function isPaidBack(int $refund): bool
    {
        $credits = DB::table('wallet_transactions')->where('reference', RefundStatusService::REFUND_REFERENCE_PREFIX . $refund)->count();

        return DB::table('refund_requests')->where('id', $refund)->value('status') === 'refunded' && $credits === 1;
    }
}
