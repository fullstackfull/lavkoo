<?php

namespace Tests\Feature\Odoo\Channels;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\ChannelBankLine;
use App\Models\ChannelStatement;
use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooEvent;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\Odoo\DocumentsOfASettlement;
use App\Services\Odoo\Channels\Odoo\SettlementsToOdoo;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\Approvals;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\Engine\Ties;
use App\Services\Odoo\Engine\WaitingRoom;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Odoo\StandsOnAnOdoo;

/**
 * The draft bill of the fees in the simulated Odoo 17, 18 and 19, or in the real one of the lab:
 *
 *     ODOO_LAB_WHERE="$(scripts/odoo-lab/lab.sh where 18.0)" vendor/bin/phpunit tests/Feature/Odoo/Channels/TheBillOfFeesInOdooTest.php
 */
class TheBillOfFeesInOdooTest extends SettlementTestCase
{
    use StandsOnAnOdoo {
        buildSalesChannelSchema as private buildTheTables;
    }

    private const FEES = self::HEADER . "S-9,2027-01-04,Sale,1,1000,SAR\nS-9,2027-01-04,Commission,1,-90,SAR\nS-9,2027-01-04,Storage fee,,-30,SAR\n";

    /** The pages of this part stand on the same tables, which are there already when the simulator asks for them. */
    protected function buildSalesChannelSchema(): void
    {
        if (!Schema::hasTable('sales_channel_accounts')) {
            $this->buildTheTables();
        }
    }

    private function tell(int $times = 1): void
    {
        foreach (range(1, $times) as $again) {
            OdooEvent::query()->update(['due_at' => null]);
            app(TellingRun::class)->run();
        }
    }

    #[DataProvider('releasesAtHand')]
    public function test_it_is_written_once_as_a_draft_also_when_the_answer_is_lost(string $release): void
    {
        $scope = $this->stand($release);
        $number = $this->approved();
        $this->tell();
        $this->assertSame('needs_approval', OdooEvent::sole()->reason);
        $this->assertSame([], $this->billsOf($number));
        app(Approvals::class)->decide(approvalId: OdooApproval::sole()->id, isGiven: true, adminId: 1);

        $this->loseTheNextAnswerTo('account.move', 'create');
        $this->tell(5);
        $this->assertSame([OdooEvent::TOLD, null], [OdooEvent::sole()->state, OdooEvent::sole()->reason]);
        $bills = $this->billsOf($number);
        $this->assertCount(1, $bills);
        $this->assertSame(['in_invoice', 'draft'], [$bills[0]['move_type'], $bills[0]['state']]);
        $this->assertEquals(120, $bills[0]['amount_untaxed']);
        $this->assertSame([$bills[0]['id']], array_map(static fn ($bill): int => $bill->id, app(DocumentsOfASettlement::class)->of(ChannelStatement::sole())));
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_bill_written_by_hand_is_proposed_and_once_tied_no_second_one_is_written(string $release): void
    {
        $scope = $this->stand($release);
        $number = $this->approved();
        $bill = $this->hand('catalogue')->create('account.move', [
            'move_type' => 'in_invoice', 'partner_id' => $this->here['partners']['supplier'], 'ref' => $number, 'invoice_date' => '2027-01-04',
            'invoice_line_ids' => [[0, 0, ['name' => 'Fees', 'quantity' => 1, 'price_unit' => 120, 'tax_ids' => [[6, 0, []]]]]],
        ]);
        $this->tell();
        $this->assertSame('found_something_else', OdooEvent::sole()->reason);

        $part = app(Ties::class)->parts()['channel_settlement,account.move'];
        [$proposal] = $part->untied($scope, $number, 10);
        $this->assertSame([$bill, 'same_reference', true], [$proposal->remote?->id, $proposal->because, $proposal->isCertain]);
        $this->assertFalse($part->mayTie($scope, '999', ''));
        $this->assertSame(['tied' => 1, 'refused' => []], app(Ties::class)->tie($scope, $part, [['id' => $proposal->local->id, 'line' => '', 'remote' => $bill]], adminId: 1));
        $this->assertSame([], $part->untied($scope, $number, 10));
        $this->switch();
        $closed = app(Ties::class)->parts()['channel_settlement,account.move'];
        $this->assertSame([[], false], [$closed->untied($scope, '', 10), $closed->mayTie($scope, $proposal->local->id, '')], 'closed settlements offer nothing');
        $this->switch(ChannelMoney::STATEMENTS, ChannelMoney::BANK);

        $this->assertTrue(app(WaitingRoom::class)->tellAgain(eventId: OdooEvent::sole()->id, adminId: 1));
        $this->tell();
        $this->assertSame(OdooEvent::TOLD, OdooEvent::sole()->state);
        $this->assertCount(1, $this->billsOf($number));
    }

    #[DataProvider('releasesAtHand')]
    public function test_a_line_of_the_bank_is_read_once(string $release): void
    {
        if (!$this->isReal()) {
            $this->markTestSkipped('The simulator does not work out account.bank.statement.line.amount_currency yet; asked of the lab. It is read from a real Odoo.');
        }
        $scope = $this->stand($release);
        $hand = $this->hand('catalogue');
        $journal = $hand->create('account.journal', ['name' => 'Bank of the test', 'type' => 'bank', 'code' => 'T' . random_int(100, 999), 'company_id' => $scope->companyId]);
        $bank = $this->bank();
        $bank->update(['legal_entity_id' => $scope->legalEntityId]);
        $this->setOdooPolicy($scope, OdooDomain::Settlements, SyncDirection::FromOdoo, ['settings' => ['bank_accounts' => [$journal => $bank->id]]]);
        $hand->create('account.bank.statement.line', ['journal_id' => $journal, 'date' => '2027-01-12', 'amount' => 720.12, 'payment_ref' => 'PAY-1']);
        foreach (range(1, 3) as $again) {
            app(HearingRun::class)->run(evenIfNotDue: true);
        }
        $this->assertSame(['720.120000', 'PAY-1', 'odoo'], [ChannelBankLine::sole()->amount, ChannelBankLine::sole()->description, ChannelBankLine::sole()->came_by]);
    }

    private function stand(string $release): OdooScope
    {
        $this->standOnAnOdoo($release);
        if ($this->isReal()) {
            $this->assertSame('127.0.0.1', parse_url($this->here['base_url'], PHP_URL_HOST));
            Http::allowStrayRequests([$this->here['base_url'] . '/*']);
        }
        $scope = $this->scopeOf($this->connectionOf('catalogue'));
        $journal = $this->hand('catalogue')->find('account.journal', [['type', '=', 'purchase'], ['company_id', '=', $scope->companyId]], ['name'])[0]['id'];
        $product = $this->here['products']['cream'];
        $this->setOdooPolicy($scope, OdooDomain::Settlements, SyncDirection::ToOdoo, ['settings' => [
            'document' => SettlementsToOdoo::DRAFT_BILL, 'partners' => ['a marketplace' => $this->here['partners']['supplier']], 'journal' => $journal, 'products' => ['commission' => $product, 'storage' => $product],
        ]]);

        return $scope;
    }

    /** A number of its own each time, because a real Odoo keeps what the last run wrote. */
    private function approved(): string
    {
        $number = 'S-' . bin2hex(random_bytes(5));
        app(StatementBook::class)->approve($this->take($this->source(), str_replace('S-9', $number, self::FEES)), 1);

        return $number;
    }

    /** @return list<array<string, mixed>> */
    private function billsOf(string $number): array
    {
        return $this->hand('catalogue')->find('account.move', [['ref', '=', $number]], ['move_type', 'state', 'amount_untaxed']);
    }
}
