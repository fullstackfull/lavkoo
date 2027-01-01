<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\DifferenceKind;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use App\Services\Payments\Settlements\Enums\Fact;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\FiguresOfASource;
use App\Services\Payments\Settlements\StandingOfPayments;

class TheFiguresTheOwnerWroteTest extends SettlementTestCase
{
    /** 100 SAR settled as 97 AED with a fee of 3, and 10 KWD settled as 119 AED with a fee of 4: 94 and 115, 209 together. */
    private function twoPaymentsOfTwoMarkets(string $arrived): array
    {
        $account = $this->account();
        $riyals = $this->profile($account, ['market' => 'SA', 'currency' => 'SAR'], [$this->fixed('3')]);
        $dinars = $this->profile($account, ['market' => 'KW', 'currency' => 'KWD'], [$this->fixed('4')]);
        $first = $this->taken($this->attempt($account, 'A', '100', 'SAR', $riyals, ['market' => 'SA']), more: ['settledCurrency' => 'AED', 'settledAmount' => '97']);
        $second = $this->taken($this->attempt($account, 'B', '10', 'KWD', $dinars, ['market' => 'KW']), more: ['settledCurrency' => 'AED', 'settledAmount' => '119']);
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '97', 'ref-A'], [LineKind::Fee, '-3', 'ref-A'], [LineKind::Receipt, '119', 'ref-B'], [LineKind::Fee, '-4', 'ref-B']]);
        $this->statements->transfer(self::SOURCE, 'S1', '209', $arrived);

        return [$first, $second];
    }

    public function test_two_payments_of_two_markets_come_in_one_transfer_that_is_used_once(): void
    {
        [$first, $second] = $this->twoPaymentsOfTwoMarkets(arrived: '209');

        $this->assertMoney('94', $first->expected_net);
        $this->assertMoney('115', $second->expected_net);
        $this->assertSame(['SAR', 'AED'], [$first->paid_currency, $first->settled_currency]);
        $this->assertMoney('100', $first->paid_amount);

        foreach (range(1, 10) as $time) {
            $this->assertSame($time === 1 ? 4 : 0, $this->look());
        }

        $this->assertSame(4, PaymentSettlementTie::query()->count());
        $this->assertSame(2, PaymentSettlementShare::query()->count());
        $this->assertMoney('94', $first->shares()->sole()->arrived);
        $this->assertMoney('115', $second->shares()->sole()->arrived);
        $this->assertSame(0, PaymentSettlementDifference::query()->count());

        $standing = app(StandingOfPayments::class)->of($first->newCollection([$first->fresh()]))[$first->id];
        $this->assertSame([Fact::Yes, Fact::Yes, Fact::Yes, Fact::NotUsed], [$standing->isPaid, $standing->isTransferred, $standing->isReceived, $standing->isInOdoo]);
        $this->assertTrue($standing->open()->isZero());
    }

    public function test_a_transfer_two_short_leaves_two_open_and_puts_it_on_neither_payment(): void
    {
        [$first, $second] = $this->twoPaymentsOfTwoMarkets(arrived: '207');
        $this->look();

        $short = PaymentSettlementDifference::query()->sole();
        $this->assertSame([DifferenceKind::TransferShort, DifferenceState::Waiting], [$short->kind, $short->state]);
        $this->assertMoney('-2', $short->difference);
        $this->assertMoney('94', $first->shares()->sole()->amount);
        $this->assertNull($first->shares()->sole()->arrived);
        $this->assertNull($second->shares()->sole()->arrived);
        $this->assertMoney('2', app(FiguresOfASource::class)->between(self::SOURCE, null, null)['AED']->open());

        $this->statements->transfer(self::SOURCE, 'S1', '209', '209');
        $this->look();
        $this->assertSame(DifferenceState::EndedByEvidence, $short->fresh()->state);
        $this->assertMoney('115', $second->shares()->sole()->arrived);
    }

    public function test_a_thousand_collected_leaves_eight_hundred_and_twenty_with_the_held_money_apart(): void
    {
        $account = $this->account();
        $profile = $this->profile($account, charges: [$this->fixed('30'), $this->fixed('0', ChargedFor::Refund)]);
        $attempt = $this->attempt($account, 'A', '1000', profile: $profile);
        $payment = $this->taken($attempt);
        $refund = $this->givenBack($attempt, '100', 'refund-1');
        $this->assertMoney('970', $payment->expected_net);
        $this->assertMoney('-100', $refund->expected_net);

        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '1000', 'ref-A'], [LineKind::Refund, '-100', 'refund-1'], [LineKind::Fee, '-30', 'ref-A'], [LineKind::Held, '-50', 'ref-A']]);
        $this->statements->transfer(self::SOURCE, 'S1', '820', '810');
        $this->look();

        $figures = app(FiguresOfASource::class)->between(self::SOURCE, null, null)['AED'];
        $this->assertMoney('820', $figures->payable());
        $this->assertMoney('10', $figures->open());
        $this->assertMoney('50', $figures->held());
        $this->assertMoney('-30', $figures->kind(LineKind::Fee));
        $this->assertSame([DifferenceKind::TransferShort], PaymentSettlementDifference::query()->get()->pluck('kind')->all(), 'Held money is no difference and no fee.');

        // What was held comes free: owed again, and no sale.
        $this->statements->state(self::SOURCE, 'S2', [[LineKind::Released, '50', 'ref-A']], on: '2026-12-08');
        $this->look();
        $later = app(FiguresOfASource::class)->between(self::SOURCE, '2026-12-08', null)['AED'];
        $this->assertMoney('0', $later->held());
        $this->assertMoney('0', $later->kind(LineKind::Receipt));
        $this->assertMoney('50', $later->kind(LineKind::Released));
        $this->assertMoney('870', app(FiguresOfASource::class)->between(self::SOURCE, null, null)['AED']->payable());
        $this->assertSame(1, $payment->newQuery()->where('kind', 'collected')->count());
    }

    public function test_eight_hundred_and_ten_announced_of_eight_hundred_and_twenty_leaves_ten_owed(): void
    {
        $account = $this->account();
        $profile = $this->profile($account, charges: [$this->fixed('30')]);
        $this->taken($this->attempt($account, 'A', '850', profile: $profile));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '850', 'ref-A'], [LineKind::Fee, '-30', 'ref-A']]);
        $this->statements->transfer(self::SOURCE, 'S1', '810', '810');
        $this->look();

        $owed = PaymentSettlementDifference::query()->sole();
        $this->assertSame([DifferenceKind::StillOwed, DifferenceState::Waiting], [$owed->kind, $owed->state]);
        $this->assertMoney('-10', $owed->difference);
    }
}
