<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\Odoo\FinancialDecision;
use App\Services\Odoo\Data\FinancialEventKind;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Payments\Settlements\Enums\Fact;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\Odoo\PaymentsToMatch;
use App\Services\Payments\Settlements\Odoo\SettlementOfPaymentEvents;
use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Payments\Settlements\StandingOfPayments;

class EachPaymentIsComparedFromThreeSidesTest extends SettlementTestCase
{
    private function scope(int $company = 1, string $market = 'AE'): OdooScope
    {
        return new OdooScope(id: 1, installation: 'main', accountId: 1, database: 'books', companyId: 1, legalEntityId: $company, storefrontCountry: $market, channel: '');
    }

    /** @return list<array{string, string, string}> */
    private function rows(OdooScope $scope, string $from = '2026-12-01', string $until = '2026-12-31'): array
    {
        $rows = app(PaymentsToMatch::class)->rows(scope: $scope, period: new MatchingPeriod(from: $from, until: $until, timezone: 'Asia/Dubai'));

        return array_map(static fn (MatchingRow $row): array => [$row->side, $row->event, bcadd($row->amount, '0', 2)], [...$rows]);
    }

    public function test_the_shop_the_gateway_and_the_bank_each_speak_of_a_payment_and_ten_reads_say_the_same(): void
    {
        $account = $this->account();
        $profile = $this->profile($account);
        $payment = $this->taken($this->attempt($account, 'A', '100', profile: $profile));
        $this->taken($this->attempt($account, 'B', '50', profile: $profile));
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '100', 'ref-A'], [LineKind::Fee, '-3', 'ref-A'], [LineKind::Held, '-10', 'ref-A']]);
        $this->statements->transfer(self::SOURCE, 'S1', '87', '87');
        $this->look();

        $told = [['shop', 'payment:pay-A', '97.00'], ['gateway', 'payment:pay-A', '97.00'], ['bank', 'payment:pay-A', '87.00'], ['shop', 'payment:pay-B', '47.00']];
        foreach (range(1, 10) as $time) {
            $this->assertSame($told, $this->rows($this->scope()));
        }
        $this->assertSame([], $this->rows($this->scope(company: 2)));
        $this->assertSame([], $this->rows($this->scope(market: 'KW')));
        $this->assertSame(['shop', 'gateway', 'bank'], array_column($this->rows($this->scope(), '2026-12-07', '2026-12-07'), 0), 'A payment that arrived within the days brings all its rows.');
        $this->assertCount(3, [...app(PaymentsToMatch::class)->rowsOf(scope: $this->scope(), local: new LocalRef(type: 'payment', id: 'pay-A'))]);
        $this->assertSame(Fact::NotUsed, app(StandingOfPayments::class)->of($payment->newCollection([$payment->fresh()]))[$payment->id]->isInOdoo);

        $this->turn(SettlementSwitches::KEPT, false);
        $this->assertSame([], $this->rows($this->scope()));
    }

    public function test_a_payment_of_a_test_is_no_money_for_the_books(): void
    {
        $account = $this->account();
        $this->taken($this->attempt($account, 'A', '100', profile: $this->profile($account), route: ['environment' => 'test']));

        $this->assertSame([], $this->rows($this->scope()));
    }

    public function test_every_movement_has_a_decision_and_none_writes_a_document(): void
    {
        $kinds = collect(app(SettlementOfPaymentEvents::class)->kinds());

        $this->assertCount(6, $kinds->pluck('code')->unique());
        $this->assertTrue($kinds->every(static fn (FinancialEventKind $kind): bool => $kind->decision !== FinancialDecision::CreatesADocument && $kind->why !== ''));
        $this->assertContains(PaymentsToMatch::class, array_map(get_class(...), [...$this->app->tagged('odoo.matching')]));
    }
}
