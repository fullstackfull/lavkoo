<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementShare;
use App\Models\PaymentSettlementTie;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use App\Services\Payments\Settlements\Enums\DifferenceKind;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\NotSettled;

/** Every rate here is invented. A gateway that carries cards, InstaPay, wallets, codes and lenders charges each its own, and one statement holds them all. */
class ALenderHasItsOwnChargeTest extends SettlementTestCase
{
    /** @return array<string, mixed> */
    private function rate(string $percent, string $fixed, ?PaymentMethodKind $way = null, ?string $programme = null, ChargedFor $for = ChargedFor::Collection, ?bool $isGivenBack = null): array
    {
        return ['charged_for' => $for, 'method' => ChargedHow::PercentAndFixed, 'percent' => $percent, 'fixed' => $fixed, 'tax_percent' => '10', 'way' => $way?->value, 'programme' => $programme, 'is_given_back' => $isGivenBack];
    }

    /** @return array<string, mixed> */
    private function by(PaymentMethodKind $way, ?string $programme = null): array
    {
        return ['way' => new ChosenWay(kind: $way, programme: $programme)];
    }

    /** @param list<array<string, mixed>> $charges */
    private function paid(array $charges, string $id, string $amount, PaymentMethodKind $way, ?string $programme = null): PaymentSettlementItem
    {
        $account = $this->account('EG', 'kashier');
        $profile = $this->profile($account, says: ['settled_currency' => 'EGP', 'time_zone' => 'Africa/Cairo'], charges: $charges);

        return $this->taken($this->attempt($account, $id, $amount, 'EGP', $profile, $this->by($way, $programme) + ['market' => 'EG']));
    }

    public function test_the_lender_goes_before_the_way_and_the_way_before_the_rest(): void
    {
        $account = $this->account('EG', 'kashier');
        $profile = $this->profile($account, says: ['settled_currency' => 'EGP'], charges: [
            $this->rate('2', '1'), $this->rate('1', '0', PaymentMethodKind::INSTAPAY), $this->rate('5', '0', PaymentMethodKind::PAY_LATER), $this->rate('7', '3', PaymentMethodKind::PAY_LATER, 'valu'),
        ]);
        $fee = fn (string $id, PaymentMethodKind $way, ?string $programme = null): array => $this->taken($this->attempt($account, $id, '1000', 'EGP', $profile, $this->by($way, $programme) + ['market' => 'EG']))->only(['expected_fee', 'expected_fee_tax', 'programme']);

        $this->assertEquals(['21', '2.1', null], $this->short($fee('A', PaymentMethodKind::CARD)));
        $this->assertEquals(['10', '1', null], $this->short($fee('B', PaymentMethodKind::INSTAPAY)));
        $this->assertEquals(['73', '7.3', 'valu'], $this->short($fee('C', PaymentMethodKind::PAY_LATER, 'valu')));
        $this->assertEquals(['50', '5', 'forsa'], $this->short($fee('D', PaymentMethodKind::PAY_LATER, 'forsa')));
        $this->assertSame([], PaymentSettlementItem::query()->where('attempt_key', 'D')->sole()->worked_out_by['unsure']);
        $fee('E', PaymentMethodKind::PAY_LATER);
        $this->assertSame(['programme'], PaymentSettlementItem::query()->where('attempt_key', 'E')->sole()->worked_out_by['unsure'], 'A charge for one lender may have held, and nobody said which it was.');
    }

    public function test_the_share_of_the_shop_in_the_instalments_stands_beside_the_fee_and_both_are_taken(): void
    {
        $item = $this->paid([$this->rate('2', '1'), $this->rate('6', '0', PaymentMethodKind::BANK_INSTALMENTS, 'cib', ChargedFor::Instalments)], 'A', '1000', PaymentMethodKind::BANK_INSTALMENTS, 'cib');

        // 21 and 60, and a tenth of each for the tax.
        $this->assertEquals(['81', '60', '8.1', '910.9'], $this->short($item->only(['expected_fee', 'expected_share', 'expected_fee_tax', 'expected_net'])));
    }

    public function test_instalments_without_a_price_of_their_own_are_not_taken_for_an_ordinary_payment(): void
    {
        $item = $this->paid([$this->rate('2', '1')], 'A', '1000', PaymentMethodKind::PAY_LATER, 'valu');

        $this->assertNull($item->expected_fee);
        $this->assertNull($item->expected_net);
        $this->assertSame('instalments', $item->worked_out_by['no_charge_is_known_for']);
    }

    public function test_the_share_stated_by_itself_is_compared_by_itself_and_within_one_fee_it_is_no_difference(): void
    {
        $item = $this->paid([$this->rate('2', '1'), $this->rate('6', '0', PaymentMethodKind::BANK_INSTALMENTS, null, ChargedFor::Instalments)], 'A', '1000', PaymentMethodKind::BANK_INSTALMENTS);
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '1000', 'ref-A'], [LineKind::Fee, '-81', 'ref-A'], [LineKind::FeeTax, '-8.1', 'ref-A']], 'EGP');
        $this->look();
        $this->assertSame(0, $item->differences()->whereNotNull('in_force')->count());

        $this->statements->takeBack(self::SOURCE, 'S1');
        $this->statements->state(self::SOURCE, 'S2', [[LineKind::Receipt, '1000', 'ref-A'], [LineKind::Fee, '-21', 'ref-A'], [LineKind::InstalmentShare, '-65', 'ref-A'], [LineKind::FeeTax, '-8.1', 'ref-A']], 'EGP');
        $this->look();
        $found = $item->differences()->whereNotNull('in_force')->sole();
        $this->assertSame(DifferenceKind::InstalmentShare, $found->kind);
        $this->assertMoney('-5', $found->difference);
    }

    public function test_a_refund_costs_what_its_lender_asks_and_gives_back_only_what_the_rules_say(): void
    {
        $account = $this->account('EG', 'kashier');
        $profile = $this->profile($account, says: ['settled_currency' => 'EGP'], charges: [
            $this->rate('2', '1', isGivenBack: false), $this->rate('6', '0', PaymentMethodKind::PAY_LATER, 'valu', ChargedFor::Instalments, true),
            $this->rate('0', '5', for: ChargedFor::Refund), $this->rate('1', '10', PaymentMethodKind::PAY_LATER, 'valu', ChargedFor::Refund),
        ]);
        $attempt = $this->attempt($account, 'A', '1000', 'EGP', $profile, $this->by(PaymentMethodKind::PAY_LATER, 'valu') + ['market' => 'EG']);
        $this->taken($attempt);
        $refund = $this->givenBack($attempt, '500', 'R-1');

        // The refund costs 5 + 10; of the 60 for the instalments the half comes back, and of the 21 nothing.
        $this->assertEquals(['-15', '-30', '-1.5', '-483.5', 'valu'], $this->short($refund->only(['expected_fee', 'expected_share', 'expected_fee_tax', 'expected_net', 'programme'])));
    }

    public function test_one_settlement_of_many_ways_keeps_each_reference_and_what_is_missing_comes_with_the_next_reading(): void
    {
        $account = $this->account('EG', 'kashier');
        $profile = $this->profile($account, says: ['settled_currency' => 'EGP'], charges: [$this->rate('1', '0'), $this->rate('5', '0', PaymentMethodKind::PAY_LATER)]);
        $ways = ['A' => [PaymentMethodKind::INSTAPAY, null], 'B' => [PaymentMethodKind::PAY_CODE, 'fawry'], 'C' => [PaymentMethodKind::PAY_LATER, 'valu'], 'D' => [PaymentMethodKind::CARD, null]];
        foreach ($ways as $id => [$way, $programme]) {
            $this->taken($this->attempt($account, $id, '100', 'EGP', $profile, $this->by($way, $programme) + ['market' => 'EG']));
        }
        $of = static fn (string $id, string $fee, string $tax): array => [[LineKind::Receipt, '100', 'ref-' . $id], [LineKind::Fee, $fee, 'ref-' . $id], [LineKind::FeeTax, $tax, 'ref-' . $id]];
        $first = [...$of('A', '-1', '-0.1'), ...$of('B', '-1', '-0.1'), ...$of('C', '-5', '-0.5')];
        $this->statements->state(self::SOURCE, 'S1', $first, 'EGP');
        $this->statements->transfer(self::SOURCE, 'S1', '391.2', '391.2', currency: 'EGP');
        $this->assertSame(9, $this->look());
        $this->assertNull(PaymentSettlementItem::query()->where('attempt_key', 'D')->sole()->ties()->first(), 'Nobody stated it, and nothing is made up for it.');
        $this->assertSame([DifferenceKind::StillOwed], PaymentSettlementDifference::query()->whereNotNull('in_force')->where('about', 'statement')->get()->pluck('kind')->all());

        $this->assertSame(0, $this->look(), 'The same settlement read again adds nothing.');
        $this->statements->state(self::SOURCE, 'S1', [...$first, ...$of('D', '-1', '-0.1')], 'EGP');
        $this->statements->transfer(self::SOURCE, 'S1', '391.2', '391.2', currency: 'EGP');
        $this->assertSame(3, $this->look());
        $this->assertSame(12, PaymentSettlementTie::query()->counted()->count());
        $this->assertSame(0, PaymentSettlementDifference::query()->whereNotNull('in_force')->count());
        $this->assertMoney('391.2', PaymentSettlementShare::query()->sum('arrived'));
        $this->assertSame(['ref-A', 'ref-B', 'ref-C', 'ref-D'], PaymentSettlementItem::query()->orderBy('attempt_key')->pluck('provider_reference')->all());
    }

    public function test_what_the_customer_pays_the_lender_later_and_the_transfer_to_the_bank_are_no_second_income(): void
    {
        $item = $this->paid([$this->rate('5', '0', PaymentMethodKind::PAY_LATER)], 'A', '1200', PaymentMethodKind::PAY_LATER, 'valu');
        // The second line names an instalment of the customer at the lender by a number of the lender.
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '1200', 'ref-A'], [LineKind::Fee, '-60', 'ref-A'], [LineKind::FeeTax, '-6', 'ref-A'], [LineKind::Receipt, '100', 'lender-1'], [LineKind::Transfer, '-1134', null]], 'EGP');
        $this->look();

        $this->assertSame(1, PaymentSettlementItem::query()->count(), 'A payment is written from the engine and never from a statement.');
        $this->assertMoney('1134', $item->ties()->counted()->sum('amount'));
        $this->assertSame([DifferenceKind::NoSuchPayment], PaymentSettlementDifference::query()->whereNotNull('in_force')->where('about', 'line')->get()->pluck('kind')->all());
    }

    public function test_two_charges_for_one_lender_are_refused(): void
    {
        $this->expectException(NotSettled::class);
        $this->profile($this->account(), charges: [$this->rate('5', '0', PaymentMethodKind::PAY_LATER, 'valu'), $this->rate('6', '0', PaymentMethodKind::PAY_LATER, 'valu')]);
    }

    /** @param array<string, mixed> $figures @return list<string|null> */
    private function short(array $figures): array
    {
        return array_values(array_map(static fn (?string $figure): ?string => $figure !== null && is_numeric($figure) ? (string) (float) $figure : $figure, $figures));
    }
}
