<?php

namespace Tests\Feature\Odoo\Lab\Acceptance;

use App\Enums\Odoo\MatchState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\ChannelBankLine;
use App\Models\ChannelPayout;
use App\Models\ChannelStatementLine;
use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooEvent;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\Bank\WhereAPayoutStands;
use App\Services\Odoo\Channels\MovementGroup;
use App\Services\Odoo\Channels\Odoo\SettlementsToOdoo;
use App\Services\Odoo\Channels\Statements\PayoutBook;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Engine\Approvals;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Odoo\Channels\SettlementTestCase;
use Tests\Support\Odoo\StandsOnAnOdoo;

/** The statement of a market from its file to the draft bill of its fees in Odoo, and from a line of the bank in Odoo back to what stays open here. */
class StatementOfAMarketTest extends SettlementTestCase
{
    use StandsOnAnOdoo {
        buildSalesChannelSchema as private buildTheTables;
    }

    /** The pages of the settlements stand on the same tables, which are there already when the simulator asks for them. */
    protected function buildSalesChannelSchema(): void
    {
        if (!Schema::hasTable('sales_channel_accounts')) {
            $this->buildTheTables();
        }
    }

    #[DataProvider('releasesAtHand')]
    public function test_730_are_expected_720_come_by_the_bank_of_odoo_and_10_stay_open(string $release): void
    {
        $this->standOnAnOdoo($release);
        if ($this->isReal()) {
            $this->assertSame('127.0.0.1', parse_url($this->here['base_url'], PHP_URL_HOST));
            Http::allowStrayRequests([$this->here['base_url'] . '/*']);
        }
        $books = $this->hand('catalogue');
        $scope = $this->scopeOf($this->connectionOf('catalogue'));
        $number = 'S-' . bin2hex(random_bytes(5));
        $journal = $books->create('account.journal', ['name' => "Bank {$number}", 'type' => 'bank', 'code' => strtoupper(bin2hex(random_bytes(2))), 'company_id' => $scope->companyId]);
        $bank = $this->bank();
        $bank->update(['legal_entity_id' => $scope->legalEntityId]);
        $cream = $this->here['products']['cream'];
        $this->setOdooPolicy($scope, OdooDomain::Settlements, SyncDirection::Both, ['settings' => [
            'document' => SettlementsToOdoo::DRAFT_BILL, 'partners' => ['a marketplace' => $this->here['partners']['supplier']], 'products' => ['commission' => $cream, 'storage' => $cream],
            'journal' => $books->find('account.journal', [['type', '=', 'purchase'], ['company_id', '=', $scope->companyId]], ['name'])[0]['id'], 'bank_accounts' => [$journal => $bank->id],
        ]]);
        $sales = fn (): array => [count($books->find('sale.order', [], ['name'])), count($books->find('account.move', [['move_type', '=', 'out_invoice']], ['name']))];
        $salesBefore = $sales();

        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), str_replace('S-1,', "{$number},", self::A_WEEK));
        $this->assertSame(['730.000000', '50.000000', '-120.000000'], [$this->figures($statement)->payable()->toStorage(), $this->figures($statement)->held()->toStorage(), $this->figures($statement)->of(MovementGroup::Fee)->toStorage()]);
        $payout = app(PayoutBook::class)->announce(source: $statement->source, reference: $number, amount: '730', on: '2027-01-10', parts: [$statement->id => '730'], by: 1);

        $books->create('account.bank.statement.line', ['journal_id' => $journal, 'date' => '2027-01-12', 'amount' => 720, 'payment_ref' => "TRANSFER {$number}"]);
        foreach (range(1, 3) as $again) {
            $this->assertArrayNotHasKey('failed', app(HearingRun::class)->run(evenIfNotDue: true));
        }
        $line = ChannelBankLine::query()->sole();
        $this->assertSame(['720.000000', 'odoo', '730.000000'], [$line->amount, $line->came_by, $this->figures($statement)->open()->toStorage()], 'a line of the bank ties itself to nothing');
        app(BankBook::class)->payout(line: $line, payout: $payout, told: [], by: 1);

        app(StatementBook::class)->approve($statement, 1);
        $this->tell();
        app(Approvals::class)->decide(approvalId: OdooApproval::query()->sole()->id, isGiven: true, adminId: 1);
        $this->tell(times: 5);
        $this->assertSame([OdooEvent::TOLD, null], [OdooEvent::query()->sole()->state, OdooEvent::query()->sole()->reason]);

        $after = $this->figures($statement);
        $this->assertSame(['720.000000', '10.000000', '50.000000', '-120.000000', '1000.000000'], [
            $after->arrived->toStorage(), $after->open()->toStorage(), $after->held()->toStorage(), $after->of(MovementGroup::Fee)->toStorage(), $after->of(MovementGroup::Sale)->toStorage(),
        ]);
        $this->assertSame(MatchState::Partial, app(WhereAPayoutStands::class)->of(ChannelPayout::query()->whereKey($payout->id)->get())[$payout->id]['state']);

        $bills = $books->find('account.move', [['ref', '=', $number]], ['move_type', 'state', 'amount_untaxed']);
        $this->assertCount(1, $bills);
        $this->assertSame(['in_invoice', 'draft', 120.0], [$bills[0]['move_type'], $bills[0]['state'], (float) $bills[0]['amount_untaxed']], 'the 50 held back and the 10 that are missing are no fee');
        $this->assertSame([$salesBefore, 6, 0], [$sales(), ChannelStatementLine::query()->count(), DB::table('sales_channel_events')->count()], 'the transfer is no sale, on neither side');
    }

    private function tell(int $times = 1): void
    {
        for ($time = 0; $time < $times; $time++) {
            OdooEvent::query()->update(['due_at' => null]);
            app(TellingRun::class)->run();
        }
    }
}
