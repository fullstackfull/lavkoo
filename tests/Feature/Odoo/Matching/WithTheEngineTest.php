<?php

namespace Tests\Feature\Odoo\Matching;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\Matching\MatchingSetting;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooWriteRow;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\ScopeBook;
use App\Services\Odoo\Engine\UnknownWrites;
use App\Services\Odoo\Matching\BooksOfOdoo;
use App\Services\Odoo\Matching\ClosingDesk;
use App\Services\Odoo\Matching\MatchingScopes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\Odoo\FakeOdooServer;
use Tests\Support\Odoo\OdooInMemory;
use Tests\Support\Odoo\OpensOdooScopes;

/** The centre over the real doors of the engine, against the stand-in for Odoo. */
class WithTheEngineTest extends MatchingTestCase
{
    use BuildsOdooWorld;
    use OpensOdooScopes;

    private OdooInMemory $odoo;
    private FakeOdooServer $simulator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(Scopes::class, ScopeBook::class);
        $this->buildOdooSchema();
        $this->buildOdooEngine();
    }

    /** A small Odoo whose every record the test names itself. */
    private function standOnOdooInMemory(): void
    {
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
        $this->standOnOdooInMemory();
        $scope = $this->openOdooScope($this->odooEngineConnection(), country: 'SA');
        $this->setOdooPolicy($scope, OdooDomain::Sales, SyncDirection::FromOdoo);
        $said = app(BooksOfOdoo::class)->of($scope, $this->march());

        $this->assertSame(['read', ['fiscalyear_lock_date' => '2027-01-31'], '800.250000', 'SAR'], [$said['state'], $said['locks'], $said['profit'], $said['currency']]);
        $this->assertSame([], array_diff(array_column($this->odoo->calls, 1), ['search_read', 'search_count', 'fields_get']), 'nothing but reading is ever asked of Odoo');
    }

    public function testASwitchedOffEngineIsNotConnectedAndABrokenLineIsNotRead(): void
    {
        $this->standOnOdooInMemory();
        $scope = $this->openOdooScope($this->odooEngineConnection(), country: 'SA');
        $this->setOdooPolicy($scope, OdooDomain::Sales, SyncDirection::FromOdoo);
        unset($this->odoo->shapes['account.move.line']);
        $this->assertSame('not_read', app(BooksOfOdoo::class)->of($scope, $this->march())['state']);
        app(Installation::class)->rowOrNew()->update(['is_on' => false]);
        Installation::forget();
        $this->assertSame(['not_connected', null], [app(BooksOfOdoo::class)->of($scope, $this->march())['state'], app(BooksOfOdoo::class)->of($scope, $this->march())['profit']]);
    }

    public function testAWriteWhoseEndIsUnknownIsAnOpenDifferenceOfItsOwnCompanyUntilAPersonDecides(): void
    {
        $this->standOnOdooInMemory();
        $scope = $this->openOdooScope($this->odooEngineConnection(), country: 'SA');
        $write = static fn (int $scopeId, string $state): OdooWriteRow => OdooWriteRow::query()->create([
            'scope_id' => $scopeId, 'name' => 'a_document', 'domain' => 'sales', 'model' => 'account.move', 'method' => 'create', 'local_type' => 'order', 'local_id' => $state, 'digest' => 'x', 'state' => $state,
        ]);
        $unknown = $write($scope->id, OdooWriteRow::UNKNOWN);
        $write($scope->id, OdooWriteRow::DONE);
        $write($scope->id + 1, OdooWriteRow::UNKNOWN);
        $blocked = static fn (): ?int => array_column(app(ClosingDesk::class)->freeze($scope, '2027-03', 1)->blockers, 'count', 'what')['writes_whose_end_is_unknown'] ?? null;

        $this->assertSame(1, $blocked());
        $this->get(route('admin.accounting.odoo.matching.index', ['scope' => $scope->id]))->assertOk()
            ->assertSee(translate('odoo_matching_blocker_writes_whose_end_is_unknown'))->assertDontSee(translate('everything_that_was_compared_agrees'));
        $this->assertTrue(app(UnknownWrites::class)->isNotThere($unknown->id, 1, 'Looked in Odoo'));
        $this->assertNull($blocked());
        $this->get(route('admin.accounting.odoo.matching.index', ['scope' => $scope->id]))->assertOk()->assertDontSee(translate('odoo_matching_blocker_writes_whose_end_is_unknown'));
    }

    public function testWhatWasComparedIsStillReadAfterItsScopeWasClosed(): void
    {
        $this->standOnOdooInMemory();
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

    /** The simulator answers with the field shapes recorded from the real releases, so a name or a question one of them does not know fails here. */
    #[DataProvider('releases')]
    public function testEachReleaseIsAskedOnlyWhatItKnows(string $release, array $locks): void
    {
        $this->simulator = FakeOdooServer::lab($release);
        $account = $this->odooEngineConnection($release === '19.0' ? OdooTransport::Json2 : OdooTransport::XmlRpc);
        $this->simulator->serve($account);
        $scope = $this->openOdooScope(account: $account->fresh(), companyId: $this->simulator->where()['companies']['north'], country: 'SA');
        foreach (['north' => 1000.25, 'gulf' => 77.0] as $company => $sale) {
            $this->enter($company, '2027-03-10', $sale, 'income');
        }
        $this->enter('north', '2027-03-31', -250.5, 'expense');
        $this->enter('north', '2027-04-01', 9.0, 'income');
        $this->enter('north', '2027-03-12', 8.0, 'income', isPosted: false);
        $said = app(BooksOfOdoo::class)->of($scope, $this->march());

        $this->assertSame(['read', $locks, '749.750000'], [$said['state'], $said['locks'], $said['profit']]);
        $this->simulator->assertNothingWritten();
    }

    /** @return array<string, array{0: string, 1: array<string, string>}> */
    public static function releases(): array
    {
        return array_map(static fn (string $release): array => [$release, ['fiscalyear_lock_date' => '2026-06-30']], ['17' => '17.0', '18' => '18.0', '19' => '19.0']);
    }

    private function enter(string $company, string $day, float $earned, string $type, bool $isPosted = true): void
    {
        $id = $this->simulator->where()['companies'][$company];
        $isOfIt = static fn (array $row): bool => in_array($id, (array) ($row['company_ids'] ?? $row['company_id']), true);
        $account = fn (string $wanted): int => $this->simulator->rows('account.account', static fn (array $row): bool => $row['account_type'] === $wanted && $isOfIt($row))[0]['id'];
        $journal = $this->simulator->rows('account.journal', static fn (array $row): bool => $row['type'] === 'general' && $isOfIt($row))[0]['id'];
        $line = static fn (int $on, float $balance): array => [0, 0, ['account_id' => $on, 'name' => 'entry', 'debit' => max(0.0, $balance), 'credit' => max(0.0, -$balance)]];
        $hand = $this->simulator->as('shop', $id);
        $move = $hand->create('account.move', ['move_type' => 'entry', 'journal_id' => $journal, 'date' => $day, 'line_ids' => [$line($account($type), -$earned), $line($account('asset_cash'), $earned)]]);
        $isPosted && $hand->call('account.move', 'action_post', [$move]);
    }

    private function march(): MatchingPeriod
    {
        return new MatchingPeriod(from: '2027-03-01', until: '2027-03-31', timezone: 'Asia/Riyadh');
    }
}
