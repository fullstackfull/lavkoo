<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\OperationalCostEntry;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettlementProfile;
use App\Services\OperationalCosts\Contributors\PaymentFeeContributor;
use App\Services\OperationalCosts\Sales\SaleDocumentReader;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\ProfileBook;
use App\Services\Payments\Settlements\SettlementSwitches;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesOperationalCostData;

class TheFeeReachesTheRunningCostsOnceTest extends SettlementTestCase
{
    use CreatesOperationalCostData;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['payment_method', 'transaction_ref', 'order_group_id'] as $column) {
            if (!Schema::hasColumn('orders', $column)) {
                Schema::table('orders', static fn ($table) => $table->string($column)->nullable());
            }
        }
        $this->turn(SettlementSwitches::COSTS, true);
    }

    private function order(int $id, string $reference = 'ref-A', string $gateway = 'ziina', int $amount = 40, string $group = 'def-order-group'): void
    {
        $this->storefrontSale(orderId: $id, storedPrice: $amount, createdAt: '2026-12-05 10:00:00');
        DB::table('orders')->where('id', $id)->update(['payment_method' => $gateway, 'transaction_ref' => $reference, 'order_group_id' => $group]);
    }

    private function work(int $order): void
    {
        app(PaymentFeeContributor::class)->contribute(app(SaleDocumentReader::class)->forOrder($order));
    }

    /** @return Collection<int, OperationalCostEntry> what counts now */
    private function fees(?int $order = null): Collection
    {
        return OperationalCostEntry::query()->where('cost_component', CostComponent::PaymentGateway->value)->when($order, static fn ($entries) => $entries->where('subject_id', $order))->effective()->get();
    }

    private function accountWithRules(): PaymentGatewayAccount
    {
        $this->profile($account = $this->account());

        return $account;
    }

    public function test_the_estimate_makes_room_for_the_real_fee_and_is_never_added_to_it(): void
    {
        $account = $this->accountWithRules();
        $this->order(900);
        $attempt = $this->attempt($account, 'A', '100', profile: PaymentSettlementProfile::query()->sole());
        $this->taken($attempt);
        $this->work(900);
        $this->work(900);
        $this->assertSame(CostState::Estimated, $this->fees()->sole()->state);
        $this->assertMoney('3', $this->fees()->sole()->amount);

        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3.5', 'ref-A'], [LineKind::FeeTax, '-0.18', 'ref-A']]);
        foreach (range(1, 3) as $time) {
            $this->look();
            $this->work(900);
        }
        $this->assertSame(CostState::Actual, $this->fees()->sole()->state);
        $this->assertMoney('3.5', $this->fees()->sole()->amount);
    }

    public function test_the_fee_of_a_payment_for_two_shops_is_shared_by_what_each_sold(): void
    {
        $account = $this->accountWithRules();
        $this->order(901, amount: 10, group: 'G1');
        $this->order(902, amount: 30, group: 'G1');
        $this->taken($this->attempt($account, 'A', '100', profile: PaymentSettlementProfile::query()->sole()))->update(['order_group_id' => 'G1']);
        $this->work(901);
        $this->work(902);

        $this->assertMoney('0.75', $this->fees(901)->sole()->amount);
        $this->assertMoney('2.25', $this->fees(902)->sole()->amount);
    }

    public function test_the_same_number_at_another_gateway_is_another_payment(): void
    {
        $account = $this->accountWithRules();
        $this->order(903, reference: 'ref-A', gateway: 'another');
        $this->taken($this->attempt($account, 'A', '100', profile: PaymentSettlementProfile::query()->sole()));
        $this->work(903);

        $this->assertSame(CostState::Missing, $this->fees(903)->sole()->state);
    }

    public function test_the_same_number_of_two_merchants_gives_each_order_the_fee_of_its_own_payment(): void
    {
        $account = $this->accountWithRules();
        $profile = PaymentSettlementProfile::query()->sole();
        $this->order(906, reference: 'ref-A');
        $this->order(907, reference: 'ref-A-marked');
        foreach (['A' => ['100', 'ref-A'], 'B' => ['200', 'ref-A-marked']] as $key => [$amount, $number]) {
            $item = $this->taken($this->attempt($account, $key, $amount, profile: $profile));
            DB::table('payment_settlement_items')->where('id', $item->id)->update(['provider_reference' => 'ref-A']);
            DB::table('payment_requests')->insert(['id' => "pay-{$key}", 'transaction_id' => $number]);
        }
        $this->work(906);
        $this->work(907);

        $this->assertMoney('3', $this->fees(906)->sole()->amount);
        $this->assertMoney('3', $this->fees(907)->sole()->amount);
    }

    public function test_an_unknown_tariff_is_missing_and_a_closed_period_is_left_alone(): void
    {
        $account = $this->account();
        $profile = $this->profile($account, charges: []);
        $this->order(904);
        $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->work(904);
        $this->assertSame([CostState::Missing, 'settlement_tariff_missing'], [$this->fees()->sole()->state, $this->fees()->sole()->missing_reason]);

        app(ProfileBook::class)->closeUntil(profile: $profile, day: '2026-12-05');
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3.5', 'ref-A']]);
        $this->look();
        $this->assertSame(CostState::Missing, $this->fees()->sole()->state);
    }

    public function test_switched_off_the_contract_of_the_gateway_answers_as_before(): void
    {
        $account = $this->accountWithRules();
        $this->order(905);
        $this->taken($this->attempt($account, 'A', '100', profile: PaymentSettlementProfile::query()->sole()));
        foreach ([[SettlementSwitches::COSTS], [SettlementSwitches::COSTS, SettlementSwitches::KEPT]] as $off) {
            array_map(fn (string $switch) => $this->turn($switch, false), $off);
            $this->work(905);
            $this->assertNotSame('payment_settlement', $this->fees()->sole()->source);
            $this->assertNotSame('settlement_tariff_missing', $this->fees()->sole()->missing_reason);
        }
    }
}
