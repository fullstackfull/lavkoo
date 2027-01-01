<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\Payments\Settlements\DifferenceBook;
use App\Services\Payments\Settlements\Enums\DifferenceKind;
use App\Services\Payments\Settlements\Enums\DifferenceReason;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use App\Services\Payments\Settlements\Enums\ItemKind;
use App\Services\Payments\Settlements\Enums\LineKind;
use RuntimeException;

class ALineIsCountedOnceTest extends SettlementTestCase
{
    public function test_the_same_movement_from_a_second_source_is_seen_and_not_counted_until_two_people_say_it_is_another(): void
    {
        $account = $this->account();
        $payment = $this->taken($this->attempt($account, 'A', '100', profile: $this->profile($account)));
        $lines = [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3', 'ref-A']];
        $this->statements->state(self::SOURCE, 'from-a-file', $lines);
        $this->statements->state(self::SOURCE, 'from-the-interface', $lines);
        $this->look();

        $this->assertSame(4, $payment->ties()->count());
        $this->assertSame(2, $payment->ties()->counted()->count());
        $twice = PaymentSettlementDifference::query()->sole();
        $this->assertSame(DifferenceKind::ToldTwice, $twice->kind);
        $this->assertMoney('97', $twice->difference);

        $book = app(DifferenceBook::class);
        $book->explain(difference: $twice, reason: DifferenceReason::TwoMovements, note: 'The provider took both', responsible: null, by: 1);
        $book->agree(difference: $twice, by: 2);
        $this->assertSame(4, $payment->ties()->counted()->count());
    }

    public function test_a_refund_nobody_here_knows_of_is_tied_to_nothing_and_shown(): void
    {
        $account = $this->account();
        $payment = $this->taken($this->attempt($account, 'A', '100', profile: $this->profile($account)));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3', 'ref-A'], [LineKind::Refund, '-40', 'ref-A']]);
        $this->look();

        $this->assertSame(2, $payment->ties()->counted()->count());
        $this->assertMoney('-40', PaymentSettlementDifference::query()->whereNotNull('in_force')->sole()->difference);
    }

    public function test_two_alike_in_one_statement_are_two(): void
    {
        $account = $this->account();
        $payment = $this->taken($this->attempt($account, 'A', '100', profile: $this->profile($account)));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3', 'ref-A'], [LineKind::Fee, '-3', 'ref-A']]);
        $this->look();

        $this->assertSame(3, $payment->ties()->counted()->count());
        $this->assertMoney('-3', PaymentSettlementDifference::query()->where('kind', DifferenceKind::Fee->value)->sole()->difference);
    }

    public function test_a_statement_taken_back_leaves_the_payment_as_it_was_and_the_right_one_is_tied(): void
    {
        $account = $this->account();
        $payment = $this->taken($this->attempt($account, 'A', '100', profile: $this->profile($account)), at: '2026-12-08 10:00:00');
        $this->statements->state(self::SOURCE, 'wrong', [[LineKind::Receipt, '90', 'ref-A'], [LineKind::Fee, '-3', 'ref-A']]);
        $this->statements->transfer(self::SOURCE, 'wrong', '87', '87');
        $this->look();
        $this->assertMoney('-10', PaymentSettlementDifference::query()->whereNotNull('in_force')->sole()->difference);

        $this->statements->takeBack(self::SOURCE, 'wrong');
        $this->look();
        $this->assertSame(0, $payment->ties()->counted()->count());
        $this->assertSame(0, PaymentSettlementShare::query()->count());
        $this->assertSame(0, PaymentSettlementDifference::query()->whereNotNull('in_force')->count());

        $this->statements->state(self::SOURCE, 'right', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3', 'ref-A']]);
        $this->look();
        $this->assertSame(2, $payment->ties()->counted()->count());
        $this->assertSame(0, PaymentSettlementDifference::query()->whereNotNull('in_force')->count());
        $this->assertSame(4, PaymentSettlementTie::query()->count(), 'What was taken back can still be read.');
    }

    public function test_the_same_event_told_ten_times_is_one_payment_and_one_refund(): void
    {
        $account = $this->account();
        $profile = $this->profile($account);
        $attempt = $this->attempt($account, 'A', '100', profile: $profile);
        foreach (range(1, 10) as $time) {
            $this->taken($attempt);
            $this->givenBack($attempt, '40', 'refund-1');
        }
        $this->givenBack($attempt, '10', 'refund-2');

        $this->assertSame(1, PaymentSettlementItem::query()->where('kind', ItemKind::Collected->value)->count());
        $this->assertSame(['-40.000000', '-10.000000'], PaymentSettlementItem::query()->where('kind', ItemKind::GivenBack->value)->orderBy('id')->get()->map(static fn ($item) => bcadd($item->paid_amount, '0', 6))->all());
    }

    public function test_an_amount_alone_ties_nothing_and_a_line_of_no_payment_waits_for_a_person(): void
    {
        $account = $this->account();
        $payment = $this->taken($this->attempt($account, 'A', '100', profile: $this->profile($account)));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'another-reference'], [LineKind::Fee, '-25', null]]);
        $this->assertSame(0, $this->look());

        $this->assertSame(0, $payment->ties()->count());
        $this->assertEqualsCanonicalizing([DifferenceKind::NoSuchPayment, DifferenceKind::OfNoPayment], PaymentSettlementDifference::query()->get()->pluck('kind')->all());
    }

    public function test_two_references_that_lead_to_two_payments_tie_neither(): void
    {
        $account = $this->account();
        $profile = $this->profile($account);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->taken($this->attempt($account, 'B', '100', profile: $profile));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A', ['ourReference' => 'B']], [LineKind::Receipt, '100', null, ['ourReference' => 'pay-B']]]);

        $this->assertSame(1, $this->look());
        $this->assertSame('B', PaymentSettlementTie::query()->sole()->item->attempt_key);
    }

    public function test_the_statement_of_one_account_never_touches_a_payment_of_another(): void
    {
        $own = $this->account();
        $other = $this->account(country: 'KW');
        $this->profile($own);
        $payment = $this->taken($this->attempt($other, 'A', '100', profile: $this->profile($other, ['statement_source_id' => 99])));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A']]);
        $this->look();

        $this->assertSame(0, $payment->ties()->count());
        $this->assertSame(DifferenceKind::NoSuchPayment, PaymentSettlementDifference::query()->sole()->kind);
    }

    public function test_one_settlement_paid_by_three_transfers_shares_every_coin_out_once(): void
    {
        $account = $this->account(country: 'KW');
        $profile = $this->profile($account, ['settled_currency' => 'KWD', 'time_zone' => 'Asia/Kuwait'], [$this->fixed('0')]);
        foreach (['A' => '10.333', 'B' => '20.111', 'C' => '0.005'] as $id => $amount) {
            $this->taken($this->attempt($account, $id, $amount, 'KWD', $profile));
        }
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '10.333', 'ref-A'], [LineKind::Receipt, '20.111', 'ref-B'], [LineKind::Receipt, '0.005', 'ref-C'], [LineKind::Fee, '-0.100', null]], currency: 'KWD');
        foreach (['T1' => '7.001', 'T2' => '13.337', 'T3' => '10.011'] as $key => $amount) {
            $this->statements->transfer(self::SOURCE, 'S1', $amount, $amount, key: $key, currency: 'KWD');
        }
        $this->look();

        foreach (['A' => '10.333', 'B' => '20.111', 'C' => '0.005'] as $id => $amount) {
            $shares = PaymentSettlementItem::query()->where('attempt_key', $id)->sole()->shares;
            $this->assertMoney($amount, $shares->reduce(static fn (string $sum, PaymentSettlementShare $share): string => bcadd($sum, $share->arrived, 6), '0'));
            $shares->each(fn (PaymentSettlementShare $share) => $this->assertMoney(bcadd($share->amount, '0', 3), $share->amount, 'A share is a whole number of fils.'));
        }
        $this->assertSame(DifferenceKind::OfNoPayment, PaymentSettlementDifference::query()->sole()->kind);
    }

    public function test_two_opposite_differences_are_both_shown_and_a_changed_figure_opens_what_was_agreed(): void
    {
        $account = $this->account();
        $profile = $this->profile($account, ['tolerances' => ['AED' => '0.05']]);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->taken($this->attempt($account, 'B', '100', profile: $profile));
        $this->taken($this->attempt($account, 'C', '100', profile: $profile));
        $this->statements->state(self::SOURCE, 'S1', [
            [LineKind::Receipt, '99', 'ref-A'], [LineKind::Fee, '-2', 'ref-A'], [LineKind::Receipt, '100', 'ref-B'], [LineKind::Fee, '-4', 'ref-B'], [LineKind::Receipt, '100', 'ref-C'], [LineKind::Fee, '-3.05', 'ref-C'],
        ]);
        $this->look();

        $rows = PaymentSettlementDifference::query()->orderBy('id')->get();
        $this->assertSame([['amount', '-1.000000', 'open'], ['fee', '1.000000', 'open'], ['fee', '-1.000000', 'open'], ['fee', '-0.050000', 'within_rounding']],
            $rows->map(static fn ($row): array => [$row->kind->value, bcadd($row->difference, '0', 6), $row->state->value])->all());

        $book = app(DifferenceBook::class);
        $book->explain(difference: $rows[2], reason: DifferenceReason::TariffChanged, note: 'New price list', responsible: null, by: 1);
        $book->agree(difference: $rows[2], by: 2);
        $this->look();
        $this->assertSame(DifferenceState::Agreed, $rows[2]->fresh()->state);

        $this->statements->state(self::SOURCE, 'S2', [[LineKind::Fee, '-1', 'ref-B']]);
        $this->look();
        $this->assertSame(DifferenceState::Agreed, $rows[2]->fresh()->state);
        $this->assertNotNull($rows[2]->fresh()->ended_at);
        $this->assertMoney('-2', PaymentSettlementDifference::query()->where('in_force', $rows[2]->fresh()->about . ':' . $rows[2]->about_key . ':fee')->sole()->difference);
    }

    public function test_a_payment_nobody_stated_is_late_after_its_days_of_grace_and_no_sooner(): void
    {
        $account = $this->account();
        $profile = $this->profile($account, ['days_to_arrive' => 2, 'days_of_grace' => 2]);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile), at: '2026-12-06 08:00:00');
        $this->taken($this->attempt($account, 'B', '100', profile: $profile), at: '2026-12-05 08:00:00');
        $this->artisan('payments:settlements')->assertSuccessful();

        $late = PaymentSettlementDifference::query()->sole();
        $this->assertSame([DifferenceKind::Late, 'B', DifferenceState::Waiting], [$late->kind, $late->item->attempt_key, $late->state]);

        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-B'], [LineKind::Fee, '-3', 'ref-B']]);
        $this->look();
        $this->assertSame(DifferenceState::EndedByEvidence, $late->fresh()->state);
    }

    public function test_a_look_that_was_cut_in_the_middle_leaves_nothing_and_the_next_one_counts_once(): void
    {
        $account = $this->account();
        $profile = $this->profile($account);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-5', 'ref-A']]);
        $this->statements->transfer(self::SOURCE, 'S1', '95', '95');
        PaymentSettlementDifference::creating(static fn () => throw new RuntimeException('The server went away.'));

        try {
            $this->look();
            $this->fail('The cut was not felt.');
        } catch (RuntimeException) {
            $this->assertSame([0, 0, 0], [PaymentSettlementTie::query()->count(), PaymentSettlementShare::query()->count(), PaymentSettlementDifference::query()->count()]);
        }

        PaymentSettlementDifference::flushEventListeners();
        $this->assertSame([2, 0], [$this->look(), $this->look()]);
        $this->assertSame([2, 1, 1], [PaymentSettlementTie::query()->count(), PaymentSettlementShare::query()->count(), PaymentSettlementDifference::query()->count()]);
    }
}
