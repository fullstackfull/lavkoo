<?php

namespace Tests\Feature\Odoo\Matching;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\Matching\MatchingSetting;
use App\Models\Odoo\OdooScopeRow;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\ScopeBook;
use App\Services\Odoo\Matching\BooksOfOdoo;
use App\Services\Odoo\Matching\MatchingScopes;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\Odoo\OdooInMemory;
use Tests\Support\Odoo\OpensOdooScopes;

/** The centre over the real doors of the engine, against the stand-in for Odoo. */
class WithTheEngineTest extends MatchingTestCase
{
    use BuildsOdooWorld;
    use OpensOdooScopes;

    private OdooInMemory $odoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(Scopes::class, ScopeBook::class);
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        $this->odoo = (new OdooInMemory(self::ODOO_HOST))->listen();
        $this->odoo->shapes['res.company'] += ['fiscalyear_lock_date' => ['type' => 'date'], 'hard_lock_date' => ['type' => 'date'], 'currency_id' => ['type' => 'many2one', 'relation' => 'res.currency']];
        $this->odoo->shapes['account.move.line'] = [
            'id' => ['type' => 'integer'], 'balance' => ['type' => 'monetary'], 'date' => ['type' => 'date'], 'parent_state' => ['type' => 'selection'], 'company_id' => ['type' => 'many2one', 'relation' => 'res.company'], 'write_date' => ['type' => 'datetime'],
        ];
        $this->odoo->records['res.company'][1] += ['fiscalyear_lock_date' => '2027-01-31', 'currency_id' => [7, 'SAR']];
        foreach ([[1, 'posted', '2027-03-04', 'income', -900.5], [1, 'posted', '2027-03-31', 'expense', 100.25], [1, 'draft', '2027-03-05', 'income', -50.0], [1, 'posted', '2027-04-01', 'income', -60.0], [2, 'posted', '2027-03-04', 'income', -70.0], [1, 'posted', '2027-03-04', 'asset_cash', 900.5]] as [$company, $state, $day, $type, $balance]) {
            $this->odoo->put('account.move.line', ['company_id' => $company, 'parent_state' => $state, 'date' => $day, 'account_id.account_type' => $type, 'balance' => $balance]);
        }
    }

    public function testTheProfitAndTheLocksAreOfThisCompanyAndThisMonthAlone(): void
    {
        $scope = $this->openOdooScope($this->odooEngineConnection(), country: 'SA');
        $this->setOdooPolicy($scope, OdooDomain::Sales, SyncDirection::FromOdoo);
        $said = app(BooksOfOdoo::class)->of($scope, $this->march());

        $this->assertSame(['read', ['fiscalyear_lock_date' => '2027-01-31'], '800.250000', 'SAR'], [$said['state'], $said['locks'], $said['profit'], $said['currency']]);
        $this->assertSame([], array_diff(array_column($this->odoo->calls, 1), ['search_read', 'search_count', 'fields_get']), 'nothing but reading is ever asked of Odoo');
    }

    public function testASwitchedOffEngineIsNotConnectedAndABrokenLineIsNotRead(): void
    {
        $scope = $this->openOdooScope($this->odooEngineConnection(), country: 'SA');
        $this->setOdooPolicy($scope, OdooDomain::Sales, SyncDirection::FromOdoo);
        unset($this->odoo->shapes['account.move.line']);
        $this->assertSame('not_read', app(BooksOfOdoo::class)->of($scope, $this->march())['state']);
        app(Installation::class)->rowOrNew()->update(['is_on' => false]);
        Installation::forget();
        $this->assertSame(['not_connected', null], [app(BooksOfOdoo::class)->of($scope, $this->march())['state'], app(BooksOfOdoo::class)->of($scope, $this->march())['profit']]);
    }

    public function testWhatWasComparedIsStillReadAfterItsScopeWasClosed(): void
    {
        $scope = $this->openOdooScope($this->odooEngineConnection(), country: 'SA');
        MatchingSetting::query()->delete();
        $this->assertSame([], app(MatchingScopes::class)->visible(), 'no domain of it was opened and nothing was ever switched on for it');
        $this->setOdooPolicy($scope, OdooDomain::Sales, SyncDirection::FromOdoo);
        $this->app->forgetInstance(MatchingScopes::class);
        $this->turnOn($scope);
        $this->source->rows[$scope->id] = [$this->row('shop', 'payout:1', '5'), $this->row('odoo', 'payout:1', '4')];
        $this->compare($scope);
        OdooScopeRow::query()->whereKey($scope->id)->update(['is_open' => false]);

        $this->assertSame([$scope->id], array_keys(app(MatchingScopes::class)->visible()));
        $this->assertSame([], app(MatchingScopes::class)->all(), 'the daily run leaves it alone');
        $this->get(route('admin.accounting.odoo.matching.index'))->assertOk()->assertSee('shop of payout:1');
    }

    private function march(): MatchingPeriod
    {
        return new MatchingPeriod(from: '2027-03-01', until: '2027-03-31', timezone: 'Asia/Riyadh');
    }
}
