<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Models\PaymentSettlementProfile;
use App\Models\PaymentSettlementShare;
use App\Services\Payments\Settlements\ClaimsOnPayments;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use App\Services\Payments\Settlements\Enums\DifferenceKind;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\MoneyOfTheEngine;
use App\Services\Payments\Settlements\StatementsBesidePayments;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsTheRegisterOfMarkets;

/** Dinars of Iraq: three places in the books, whole dinars from the provider. And a bank inside the page of another provider is a way of that provider. Every rate is invented. */
class WholeDinarsAndTheWayInsideAPageTest extends SettlementTestCase
{
    use BuildsTheRegisterOfMarkets;

    private const ENGINE = ['payment_attempt_refunds', 'payment_attempt_events', 'payment_attempts'];

    private const SOURCE_OF_THE_BANK = 8;

    protected function setUp(): void
    {
        parent::setUp();
        array_map(Schema::dropIfExists(...), self::ENGINE);
        foreach (['2027_08_01_100300_create_the_attempts_to_take_a_payment', '2027_08_01_100600_say_who_ended_an_attempt_nobody_answered', '2027_08_01_100700_say_what_a_contract_with_a_gateway_allows', '2027_08_01_100800_say_which_ways_an_account_carries'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $this->buildTheRegisterOfMarkets();
        $this->addMarket([...$this->jordan(), 'code' => 'IQ', 'country' => 'IQ', 'path' => 'iq', 'currency' => 'IQD', 'name' => 'Iraq', 'timezone' => 'Asia/Baghdad', 'phone' => null]);
    }

    protected function tearDown(): void
    {
        array_map(Schema::dropIfExists(...), [...self::ENGINE, 'payment_account_ways', 'payment_way_places']);
        parent::tearDown();
    }

    /** @param list<array<string, mixed>>|null $charges */
    private function rules(PaymentGatewayAccount $account, ?array $charges = null, int $source = self::SOURCE, array $says = []): PaymentSettlementProfile
    {
        return $this->profile($account, says: $says + ['settled_currency' => 'IQD', 'time_zone' => 'Asia/Baghdad', 'statement_source_id' => $source], charges: $charges ?? [$this->percent('1.5')]);
    }

    /** @return array<string, mixed> */
    private function percent(string $percent, ?PaymentMethodKind $way = null, ?string $programme = null): array
    {
        return ['charged_for' => ChargedFor::Collection, 'method' => ChargedHow::Percent, 'percent' => $percent, 'tax_percent' => '0', 'way' => $way?->value, 'programme' => $programme];
    }

    /** @param array<string, mixed> $more */
    private function collected(PaymentGatewayAccount $account, PaymentSettlementProfile $profile, string $id, string $amount, array $more = []): PaymentAttempt
    {
        $row = new PaymentAttempt();
        $row->forceFill($more + [
            'id' => $id, 'payment_request_id' => 'pay-' . $id, 'subject' => 'order:' . $id, 'market' => 'IQ', 'company_id' => 1, 'gateway' => $account->gateway, 'account_id' => $account->id, 'assignment_id' => 1,
            'external_merchant' => 'M-1', 'environment' => 'live', 'credentials_version' => 1, 'settings_version' => 1, 'settlement_profile_id' => $profile->id, 'amount' => $amount, 'currency' => 'IQD', 'units' => (int) $amount,
            'channel' => 'web', 'reference_scope' => $account->gateway . ':M-1', 'provider_reference' => 'ref-' . $id, 'idempotency_key' => 'key-' . $id, 'state' => PaymentState::COLLECTED, 'collected_at' => '2026-12-05 10:00:00',
        ])->save();

        return $row;
    }

    private function item(string $attempt): PaymentSettlementItem
    {
        return PaymentSettlementItem::query()->where('attempt_key', $attempt)->sole();
    }

    /** @return array<string, string> */
    private function standing(): array
    {
        return PaymentSettlementDifference::query()->whereNotNull('in_force')->orderBy('about_key')->get()
            ->mapWithKeys(static fn (PaymentSettlementDifference $one): array => [$one->kind->value . ' ' . $one->state->value => bcadd((string) $one->difference, '0', 3)])->all();
    }

    public function test_a_fee_of_a_part_of_a_dinar_stays_exact_and_the_whole_dinar_of_the_provider_is_a_difference_until_the_rules_call_it_rounding(): void
    {
        foreach (['qi_card' => [[], DifferenceState::Open], 'asiapay' => [['tolerances' => ['IQD' => '1']], DifferenceState::WithinRounding]] as $gateway => [$says, $state]) {
            $source = $gateway === 'qi_card' ? self::SOURCE : self::SOURCE_OF_THE_BANK;
            $account = $this->account('IQ', $gateway);
            $this->collected($account, $this->rules($account, source: $source, says: $says), $id = 'of-' . $gateway, '25250');
            app(MoneyOfTheEngine::class)->read();
            $this->assertMoney('378.75', $this->item($id)->expected_fee);
            $this->assertMoney('24871.25', $this->item($id)->expected_net);

            $this->statements->state($source, 'S-' . $gateway, [[LineKind::Receipt, '25250', 'ref-' . $id], [LineKind::Fee, '-379', 'ref-' . $id]], 'IQD');
            app(StatementsBesidePayments::class)->look($source);
            $found = $this->item($id)->differences()->whereNotNull('in_force')->sole();
            $this->assertSame([DifferenceKind::Fee, $state], [$found->kind, $found->state]);
            $this->assertMoney('-0.25', $found->difference, 'The part of a dinar is shown and nothing is rounded away.');
        }
    }

    public function test_a_third_place_is_kept_and_one_transfer_of_whole_dinars_is_shared_out_to_the_last_of_them(): void
    {
        $account = $this->account('IQ', 'zaincash');
        $profile = $this->rules($account, charges: [$this->percent('1.333')]);
        foreach (['A', 'B', 'C'] as $id) {
            $this->collected($account, $profile, $id, '10001');
        }
        app(MoneyOfTheEngine::class)->read();
        $this->assertMoney('133.313', $this->item('A')->expected_fee, 'Three places, as the dinar has.');

        $lines = array_merge(...array_map(static fn (string $id): array => [[LineKind::Receipt, '10001', 'ref-' . $id], [LineKind::Fee, '-133', 'ref-' . $id]], ['A', 'B', 'C']));
        $this->statements->state(self::SOURCE, 'S1', $lines, 'IQD');
        $this->statements->transfer(self::SOURCE, 'S1', '10000', '10000', key: 'T1', currency: 'IQD');
        $this->statements->transfer(self::SOURCE, 'S1', '19604', '19604', key: 'T2', currency: 'IQD');
        $this->look();

        $this->assertMoney('29604', PaymentSettlementShare::query()->sum('arrived'));
        foreach (['A', 'B', 'C'] as $id) {
            $this->assertMoney('9868', $this->item($id)->shares()->sum('arrived'));
        }
        $this->assertSame([], PaymentSettlementDifference::query()->whereNotNull('in_force')->where('about', '!=', 'payment')->get()->all());
    }

    public function test_a_bank_inside_the_page_of_wayl_is_a_way_of_wayl_and_never_the_account_of_that_bank(): void
    {
        $wayl = $this->account('IQ', 'wayl');
        $bank = $this->account('IQ', 'fib');
        $ofWayl = $this->rules($wayl, charges: [$this->percent('3'), $this->percent('2', programme: 'fib')]);
        $ofTheBank = $this->rules($bank, charges: [$this->percent('1')], source: self::SOURCE_OF_THE_BANK);
        $page = ['way' => PaymentMethodKind::HOSTED_PAGE->value];
        $this->collected($wayl, $ofWayl, 'A', '50000', $page + ['kept' => [MoneyOfTheEngine::PAID_WAY => 'provider_app', MoneyOfTheEngine::PAID_PROGRAMME => 'fib']]);
        $this->collected($wayl, $ofWayl, 'B', '50000', $page + ['kept' => [MoneyOfTheEngine::PAID_WAY => 'FIB Bank', MoneyOfTheEngine::PAID_PROGRAMME => 'FIB Bank']]);
        // The bank's own payment, which the bank happens to call by the same number.
        $this->collected($bank, $ofTheBank, 'C', '50000', ['provider_reference' => 'ref-A']);
        app(MoneyOfTheEngine::class)->read();

        $this->assertSame(['wayl', $wayl->id, 'provider_app', 'fib'], array_values($this->item('A')->only(['gateway', 'merchant_account_id', 'way', 'programme'])));
        $this->assertSame(['hosted_page', null], array_values($this->item('B')->only(['way', 'programme'])), 'A word that is no name of ours is not taken for a way.');
        $this->assertMoney('1000', $this->item('A')->expected_fee);
        $this->assertMoney('1500', $this->item('B')->expected_fee);
        $this->assertSame(['programme'], $this->item('B')->worked_out_by['unsure']);
        $this->assertMoney('500', $this->item('C')->expected_fee);

        $this->statements->state(self::SOURCE, 'WAYL-1', [[LineKind::Receipt, '50000', 'ref-A', ['label' => 'FIB']], [LineKind::Fee, '-1000', 'ref-A', ['label' => 'FIB']]], 'IQD');
        $this->look();
        $this->assertSame(2, $this->item('A')->ties()->counted()->count());
        $this->assertSame(0, $this->item('C')->ties()->count(), 'A statement of Wayl never speaks of a payment at the bank itself.');

        $this->statements->state(self::SOURCE_OF_THE_BANK, 'FIB-1', [[LineKind::Receipt, '50000', 'ref-A'], [LineKind::Fee, '-500', 'ref-A']], 'IQD');
        app(StatementsBesidePayments::class)->look(self::SOURCE_OF_THE_BANK);
        $this->assertSame(2, $this->item('C')->ties()->counted()->count());
        $this->assertSame(2, $this->item('A')->ties()->count());
        $this->assertSame(0, PaymentSettlementDifference::query()->whereNotNull('in_force')->count());
    }

    public function test_a_page_of_many_ways_says_that_a_charge_for_one_of_them_may_have_held(): void
    {
        $account = $this->account('IQ', 'wayl');
        $profile = $this->rules($account, charges: [$this->percent('3'), $this->percent('2', PaymentMethodKind::CARD)]);
        $this->collected($account, $profile, 'A', '50000', ['way' => PaymentMethodKind::HOSTED_PAGE->value]);
        $this->collected($account, $profile, 'B', '50000', ['way' => PaymentMethodKind::HOSTED_PAGE->value, 'kept' => [MoneyOfTheEngine::PAID_WAY => 'card']]);
        app(MoneyOfTheEngine::class)->read();

        $this->assertSame(['way'], $this->item('A')->worked_out_by['unsure']);
        $this->assertSame([], $this->item('B')->worked_out_by['unsure']);
        $this->assertMoney('1000', $this->item('B')->expected_fee);
    }

    public function test_two_real_payments_of_one_order_at_two_gateways_both_stay_and_the_second_waits_for_a_person(): void
    {
        $wayl = $this->account('IQ', 'wayl');
        $bank = $this->account('IQ', 'fib');
        $twice = ['subject' => 'order:9', 'raised' => AttemptRaised::COLLECTED_TWICE];
        $this->collected($bank, $this->rules($bank, charges: [$this->percent('1')], source: self::SOURCE_OF_THE_BANK), 'A', '75000', $twice);
        $this->collected($wayl, $this->rules($wayl, charges: [$this->percent('3')]), 'B', '75000', $twice + ['collected_at' => '2026-12-05 10:05:00']);
        app(MoneyOfTheEngine::class)->read();
        $this->statements->state(self::SOURCE_OF_THE_BANK, 'FIB-1', [[LineKind::Receipt, '75000', 'ref-A'], [LineKind::Fee, '-750', 'ref-A']], 'IQD');
        $this->statements->state(self::SOURCE, 'WAYL-1', [[LineKind::Receipt, '75000', 'ref-B'], [LineKind::Fee, '-2250', 'ref-B']], 'IQD');
        $this->look();
        app(StatementsBesidePayments::class)->look(self::SOURCE_OF_THE_BANK);
        app(ClaimsOnPayments::class)->look();

        $this->assertMoney('150000', PaymentSettlementItem::query()->sum('settled_amount'), 'Both were really paid, and both stay in the books.');
        $this->assertSame(['paid_twice open' => '75000.000'], $this->standing());
        $this->assertSame('B', PaymentSettlementDifference::query()->whereNotNull('in_force')->sole()->about_key);
        $this->assertSame(0, PaymentAttemptRefund::query()->count(), 'Nothing is given back by itself.');
    }
}
