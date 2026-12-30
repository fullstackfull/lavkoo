<?php

namespace Tests\Feature\Payments;

use App\Events\AddFundToWalletEvent;
use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\HookOfASettledPayment;
use App\Services\Payments\PaymentFollowUps;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/** Money for a wallet that was taken and not credited stands in the list of the administration, and is credited once from there. */
class MoneyThatWasPaidForNoOrderIsListedTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        Schema::dropIfExists('payment_follow_ups');
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
        $this->customer = $this->aCustomer(balance: 10);
        Event::fake([AddFundToWalletEvent::class]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_follow_ups');

        parent::tearDown();
    }

    public function test_a_top_up_whose_credit_broke_off_is_listed_and_credited_once_by_another_attempt(): void
    {
        $payment = $this->aTopUpWhoseCreditBreaksOff();

        $case = PaymentFollowUp::query()->openCases()->sole();
        $this->assertSame([$payment->id, PaymentFollowUps::NOT_CARRIED_OUT, 100.0], [$case->payment_id, $case->reason, $case->paid_amount]);
        $this->assertSame(10.0, $this->walletBalanceOf($this->customer));

        $this->assertTrue(app(FollowsUpPayments::class)->mayBeTriedAgain(case: $case));
        app(FollowsUpPayments::class)->tryAgain(case: $case);
        app(FollowsUpPayments::class)->tryAgain(case: $case->refresh());

        $this->assertSame(110.0, $this->walletBalanceOf($this->customer));
        $this->assertSame(PaymentFollowUp::CLOSED, $case->refresh()->state);
    }

    public function test_an_attempt_that_breaks_off_again_leaves_the_case_where_it_is(): void
    {
        $this->aTopUpWhoseCreditBreaksOff();
        $case = PaymentFollowUp::query()->openCases()->sole();
        Schema::rename('wallet_transactions', 'away_for_a_moment');

        app(FollowsUpPayments::class)->tryAgain(case: $case);

        Schema::rename('away_for_a_moment', 'wallet_transactions');
        $this->assertTrue($case->refresh()->isOpen());
        $this->assertSame(10.0, $this->walletBalanceOf($this->customer));
    }

    public function test_a_shop_that_cannot_tell_a_second_credit_from_a_first_offers_no_other_attempt(): void
    {
        $this->aTopUpWhoseCreditBreaksOff();
        Schema::drop('wallet_top_ups');
        $case = PaymentFollowUp::query()->openCases()->sole();

        $this->assertFalse(app(FollowsUpPayments::class)->mayBeTriedAgain(case: $case));
        app(FollowsUpPayments::class)->tryAgain(case: $case);

        $this->assertSame(10.0, $this->walletBalanceOf($this->customer));
        $this->assertTrue($case->refresh()->isOpen());
    }

    public function test_money_that_was_credited_before_something_else_broke_is_not_listed(): void
    {
        $payment = $this->aPaidTopUp(customer: $this->customer, amount: 100);
        app(HookOfASettledPayment::class)->run(payment: $payment);

        app(HookOfASettledPayment::class)->listUnlessItIsCarriedOut(payment: $payment);

        $this->assertSame([110.0, 0], [$this->walletBalanceOf($this->customer), PaymentFollowUp::count()]);
    }

    public function test_a_case_that_was_carried_out_another_way_finishes_itself(): void
    {
        $payment = $this->aTopUpWhoseCreditBreaksOff();
        app(HookOfASettledPayment::class)->run(payment: $payment);

        app(FollowsUpPayments::class)->run();

        $this->assertSame(PaymentFollowUp::CLOSED, PaymentFollowUp::sole()->state);
    }

    private function aTopUpWhoseCreditBreaksOff(): PaymentRequest
    {
        $payment = $this->aPaidTopUp(customer: $this->customer, amount: 100);
        Schema::rename('wallet_transactions', 'away_for_a_moment');
        app(HookOfASettledPayment::class)->run(payment: $payment);
        Schema::rename('away_for_a_moment', 'wallet_transactions');

        return $payment;
    }
}
