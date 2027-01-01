<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Services\Fulfillment\Report\KindOfService;
use App\Services\Fulfillment\Report\ReportByCompany;
use App\Services\Fulfillment\Report\RowOfACompany;
use App\Services\OperationalCosts\Support\Money;
use Mockery\MockInterface;

/** The page of the report: the same market, days and service for every company, an estimate that says so, and no two currencies added. */
class TheReportOfTheCompaniesTest extends WhoShipsTestCase
{
    public function test_every_company_answers_the_same_questions(): void
    {
        $bosta = $this->carrierAccount('bosta', 'Bosta Cairo');
        $row = new RowOfACompany('bosta', (string) $bosta->id);
        [$row->parcels, $row->returned, $row->refused, $row->cancelled, $row->promised, $row->late] = [10, 1, 2, 1, 8, 3];
        foreach (range(1, 6) as $order) {
            $row->sawOrder($order);
            $row->deliveredWithin(60 * 30);
        }
        $row->costs(orderId: 1, amount: Money::of('55'), currency: 'EGP', isEstimate: true);
        $row->costs(orderId: 2, amount: Money::of('3'), currency: 'USD', isEstimate: false);
        RowOfACompany::add($row->waiting, 'EGP', Money::of('1200'));
        $this->reports($row);

        $page = $this->get($this->report())->assertOk();

        $page->assertSee('Bosta Cairo')->assertSee('55.00 EGP')->assertSee('3.00 USD')->assertDontSee('58.00')->assertSee(translate('partly_an_estimate'))->assertSee('1,200.00 EGP')->assertSee('3 of 8');
        $this->assertSame(['delivered' => 5, 'returned' => 1, 'refused' => 2, 'cancelled' => 1, 'underway' => 1], $page->viewData('rows')->sole()['shares']);
    }

    public function test_the_days_the_market_and_the_service_are_asked_for(): void
    {
        $this->mock(ReportByCompany::class, static function (MockInterface $report): void {
            $report->shouldReceive('of')->once()
                ->withArgs(static fn (string $market, KindOfService $kind, $from, $until): bool => [$market, $kind, $from->toDateTimeString(), $until->toDateTimeString()] === ['SA', KindOfService::Abroad, '2026-11-01 00:00:00', '2026-11-30 23:59:59'])
                ->andReturn(collect());
        });

        $this->get($this->report(['market' => 'SA', 'kind' => 'delivery_abroad', 'from' => '2026-11-01', 'until' => '2026-11-30']))->assertOk()->assertSee(translate('no_parcels_in_these_days'));
    }

    public function test_a_market_that_is_not_offered_is_not_read(): void
    {
        $this->mock(ReportByCompany::class)->shouldNotReceive('of');

        $this->get($this->report(['market' => 'XX']))->assertSessionHasErrors('market');
    }

    private function reports(RowOfACompany ...$rows): void
    {
        $this->mock(ReportByCompany::class)->shouldReceive('of')->andReturn(collect($rows));
    }

    private function report(array $asked = []): string
    {
        return route('admin.fulfillment-providers.who-ships.report', $asked);
    }
}
