<?php

namespace Tests\Feature\Profiles;

use App\Utils\OrderManager;
use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCommissionMovement;
use App\Models\Profile\ProfileLedgerEntry;
use App\Models\Profile\ProfileStatement;
use App\Services\Profiles\Commission\CommissionLines;
use App\Services\Profiles\Commission\CommissionStatements;
use App\Services\Profiles\ProfileRefusedException;
use Illuminate\Support\Facades\DB;

/** The example of the study with each of its cases, and the currencies that are written with other decimals. */
class WhatAnOrderEarnsSomebodyTest extends CommissionTestCase
{
    public function test_a_line_that_comes_back_in_parts_earns_by_what_stays_and_not_by_what_was_left(): void
    {
        $this->real();
        [$order, $a] = $this->theExample();
        [$whole] = $this->left($order);
        $money = (float) OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $a)['total_refundable_amount'];

        $this->refunded($order, $a, $money / 2);
        $this->assertEqualsWithDelta($whole / 2, $this->left($order)[0], 0.001);
        $this->refunded($order, $a, $money / 4);
        $this->assertEqualsWithDelta($whole / 4, $this->left($order)[0], 0.02);
        $this->refunded($order, $a, $money / 4);
        $this->assertEqualsWithDelta(0, $this->left($order)[0], 0.001);
        $this->assertTheBooksAddUp();
    }

    public function test_the_example_comes_to_eight_and_ten_and_five_and_forty(): void
    {
        $this->real();
        [$order] = $this->theExample();

        $this->assertSame([8.1, 5.4], $this->left($order));
        $this->assertSame([81.0, 54.0], ProfileCommissionLine::query()->orderBy('id')->get()->map->base_amount->all());
        $this->assertSame([false, 'waiting', 'SAR'], array_values(ProfileCommissionLine::query()->first()->only(['is_trial', 'status', 'currency'])));
        $this->assertSame(0, ProfileLedgerEntry::query()->count(), 'nothing is owed before somebody approves it');
        $this->assertTheBooksAddUp();
    }

    public function test_one_a_product_that_comes_back_takes_what_it_earned_and_no_more(): void
    {
        $this->real();
        [$order, , $b] = $this->theExample();
        $refund = $this->refunded($order, $b);
        app(CommissionLines::class)->afterARefund($refund, $order);

        $this->assertSame([8.1, 0.0], $this->left($order));
        $this->assertSame(['waiting', 'reversed'], ProfileCommissionLine::query()->orderBy('id')->pluck('status')->all());
        $this->assertTheBooksAddUp();
    }

    public function test_a_part_that_comes_back_takes_its_part_and_the_last_one_the_rest(): void
    {
        $this->real();
        [$order, $a] = $this->theExample();
        $this->refunded($order, $a, 90 / 3);
        $this->assertSame([5.4, 5.4], $this->left($order));
        $this->refunded($order, $a);
        $this->assertSame([0.0, 5.4], $this->left($order));
        $this->assertTheBooksAddUp();
    }

    public function test_two_one_of_a_taken_off_an_order_counts_every_line_again(): void
    {
        $this->real();
        [$order, $a] = $this->theExample();
        $edit = $this->oneOfATakenOff($order, $a, coupon: 10.5);
        app(CommissionLines::class)->afterAnEdit($order, $edit);

        $this->assertSame([4.05, 5.4], $this->left($order));
        $this->assertSame([-4.05], ProfileCommissionMovement::query()->where('kind', 'edit')->get()->map->amount_change->all());
        $this->assertTheBooksAddUp();
    }

    public function test_three_a_code_of_a_fixed_amount_lies_on_what_is_left_of_the_order(): void
    {
        $this->real();
        [$order, $a] = $this->theExample();
        $this->oneOfATakenOff($order, $a, coupon: 15);

        $this->assertEqualsWithDelta([3.857, 5.143], $this->left($order), 0.00005);
        $this->assertEqualsWithDelta(9.0, array_sum($this->left($order)), 0.00005);
        $this->assertTheBooksAddUp();
    }

    public function test_four_two_people_share_one_order_and_its_return(): void
    {
        $this->real();
        $lina = $this->published('influencer', ['slug' => 'lina', 'name' => 'Lina']);
        [$order, , $b] = $this->theExample(credits: [$this->noor->id => 60, $lina->id => 40]);
        $this->assertSame([[4.86, 3.24], [3.24, 2.16]], [$this->left($order), $this->left($order, $lina)]);

        $this->refunded($order, $b);
        $this->assertSame([[4.86, 0.0], [3.24, 0.0]], [$this->left($order), $this->left($order, $lina)]);
        $this->assertTheBooksAddUp();
    }

    public function test_the_part_of_somebody_who_bought_for_themselves_is_nobodys(): void
    {
        $this->real();
        [$order] = $this->theExample(credits: [$this->noor->id => 60]);

        $this->assertSame([4.86, 3.24], $this->left($order));
    }

    public function test_five_what_comes_back_after_the_payment_is_taken_off_the_next_one(): void
    {
        $this->real();
        [$order, , $b] = $this->theExample();
        $this->delivered($order);
        $this->assertSame(2, $this->approvedOf($order));
        $this->assertSame(13.5, $this->owed());
        $statement = $this->paidOutside();
        $this->assertSame([13.5, 0.0], [$statement->to_pay, $this->owed()]);
        $this->assertSame(['paid', 'paid'], ProfileCommissionLine::query()->pluck('status')->all());

        $this->refunded($order, $b);
        $this->assertSame(-5.4, $this->owed());
        $this->assertNothingToPay();

        [$next] = $this->sold([[1, 200]]);
        $this->delivered($next);
        $this->approvedOf($next);
        $again = $this->paidOutside();
        $this->assertSame([0.0, 20.0, -5.4, 14.6, 0.0], [$again->opening, $again->earned, $again->reversed, $again->to_pay, $again->carried]);
        $this->assertSame(0.0, $this->owed());
        $this->assertTheBooksAddUp();
    }

    public function test_six_a_cancelled_order_leaves_nothing_and_a_later_return_takes_nothing_more(): void
    {
        $this->real();
        [$order, , $b] = $this->theExample();
        DB::table('orders')->where('id', $order)->update(['order_status' => 'canceled']);
        $lines = app(CommissionLines::class);
        $this->assertSame(2, $lines->followTheOrder($order)['cancelled']);
        $this->assertSame(0, $lines->followTheOrder($order)['cancelled']);
        $this->assertSame(-13.5, round((float) ProfileCommissionMovement::query()->where('kind', 'cancel')->sum('amount_change'), 4));
        $this->refunded($order, $b);
        $this->assertSame([0.0, 0.0], $this->left($order));

        DB::table('orders')->where('id', $order)->update(['order_status' => 'pending']);
        DB::table('refund_requests')->delete();
        $lines->followTheOrder($order);
        $this->assertSame([8.1, 5.4], $this->left($order), 'an order that is open again earns again');
        $this->assertTheBooksAddUp();
    }

    public function test_dinars_have_three_decimals_and_two_people_share_whole_fils(): void
    {
        $this->real(['percent' => 7.5]);
        $lines = [[1, 12.345], [1, 7.25]];
        [$order] = $this->sold($lines, coupon: 1.96, currency: 'KWD');
        $this->assertSame([11.11, 6.525], ProfileCommissionLine::query()->orderBy('id')->get()->map->base_amount->all());
        $this->assertSame([0.833, 0.49], $this->left($order));

        $lina = $this->published('influencer', ['slug' => 'lina', 'name' => 'Lina']);
        [$shared] = $this->sold($lines, coupon: 1.96, credits: [$this->noor->id => 60, $lina->id => 40], currency: 'KWD');
        $this->assertSame([0.5, 0.333], [$this->left($shared)[0], $this->left($shared, $lina)[0]]);
        $this->assertTheBooksAddUp();
    }

    public function test_pounds_and_dinars_of_iraq_are_paid_in_whole_notes_and_the_rest_is_carried(): void
    {
        $this->real(['percent' => 7.5]);
        foreach (['IQD' => [750.0, 175.875], 'SYP' => [900.0, 25.875]] as $currency => $expected) {
            [$order] = $this->sold([[1, 12345]], currency: $currency);
            $this->assertSame([925.875], $this->left($order), $currency);
            $this->delivered($order);
            $this->approvedOf($order);
            $statement = $this->paidOutside($currency);
            $this->assertSame($expected, [$statement->to_pay, $statement->carried], $currency);
            $this->assertSame($expected[1], $this->owed(), $currency);
            $this->assertNothingToPay($currency);
        }
    }

    /** Drawn, approved by another, paid outside, and agreed to by another again. */
    private function paidOutside(string $currency = 'SAR'): ProfileStatement
    {
        $statements = app(CommissionStatements::class);
        $statement = $statements->draw($this->noor, $currency, 0, self::ASKS);
        $this->secondSays(true);
        $statements->writeThatItWasPaid($statement->fresh(), now(), 'By the bank, number 7', self::ASKS);
        $this->secondSays(true);

        return $statement->fresh();
    }

    private function assertNothingToPay(string $currency = 'SAR'): void
    {
        try {
            app(CommissionStatements::class)->draw($this->noor, $currency, 0, self::ASKS);
            $this->fail('A statement was drawn over nothing.');
        } catch (ProfileRefusedException) {
            $this->assertSame(0, ProfileStatement::query()->where('status', 'draft')->count());
        }
    }
}
