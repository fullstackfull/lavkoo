<?php

namespace Tests\Feature\Odoo\Channels;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\ChannelBankLine;
use App\Models\ChannelStatement;
use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooPolicy;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Channels\Odoo\DocumentsOfASettlement;
use App\Services\Odoo\Channels\Odoo\SettlementsToOdoo;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\Approvals;
use App\Services\Odoo\Engine\HearingRun;
use App\Services\Odoo\Engine\TellingRun;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\Odoo\OdooInMemory;
use Tests\Support\Odoo\OpensOdooScopes;

/** The same work with the real engine between this part and an Odoo in memory. */
class SettlementsThroughTheEngineTest extends SettlementTestCase
{
    use BuildsOdooWorld;
    use OpensOdooScopes;

    private const FEES = self::HEADER . "S-9,2027-01-04,Sale,1,1000,SAR\nS-9,2027-01-04,Commission,1,-90,SAR\nS-9,2027-01-04,Storage fee,,-30,SAR\n";

    private OdooInMemory $odoo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        cache()->flush();
        $this->odoo = (new OdooInMemory(self::ODOO_HOST))->listen();
        $id = ['id' => ['type' => 'integer'], 'write_date' => ['type' => 'datetime']];
        $one = static fn (string $model): array => ['type' => 'many2one', 'relation' => $model];
        $this->odoo->shapes += [
            'res.currency' => $id + ['name' => ['type' => 'char']],
            'account.move' => $id + [
                'move_type' => ['type' => 'selection'], 'state' => ['type' => 'selection'], 'company_id' => $one('res.company'), 'partner_id' => $one('res.partner'), 'journal_id' => $one('account.journal'),
                'currency_id' => $one('res.currency'), 'invoice_date' => ['type' => 'date'], 'ref' => ['type' => 'char'], 'invoice_origin' => ['type' => 'char'],
                'invoice_line_ids' => ['type' => 'one2many', 'relation' => 'account.move.line'], 'statement_line_id' => $one('account.bank.statement.line'),
            ],
            'account.move.line' => $id + [
                'name' => ['type' => 'char'], 'quantity' => ['type' => 'float'], 'price_unit' => ['type' => 'float'], 'product_id' => $one('product.product'), 'tax_ids' => ['type' => 'many2many', 'relation' => 'account.tax'],
            ],
            'account.bank.statement.line' => $id + [
                'journal_id' => $one('account.journal'), 'company_id' => $one('res.company'), 'date' => ['type' => 'date'], 'amount' => ['type' => 'monetary'], 'currency_id' => $one('res.currency'),
                'foreign_currency_id' => $one('res.currency'), 'amount_currency' => ['type' => 'monetary'], 'payment_ref' => ['type' => 'char'], 'state' => ['type' => 'selection'],
            ],
        ];
        $this->odoo->put('res.currency', ['name' => 'SAR'], 77);
    }

    public static function transports(): array
    {
        return ['JSON-2 of 19' => [OdooTransport::Json2], 'XML-RPC of 17 and 18' => [OdooTransport::XmlRpc]];
    }

    /** @param array<string, mixed> $settings */
    private function open(array $settings, SyncDirection $direction = SyncDirection::ToOdoo, OdooTransport $transport = OdooTransport::Json2, ?int $entity = null): OdooScope
    {
        $scope = $this->openOdooScope(account: $this->odooEngineConnection($transport), legalEntityId: $entity);
        $this->setOdooPolicy($scope, OdooDomain::Settlements, $direction, ['settings' => $settings]);

        return $scope;
    }

    /** @return array<string, mixed> */
    private function chosen(): array
    {
        return ['document' => SettlementsToOdoo::DRAFT_BILL, 'partners' => ['a marketplace' => 12], 'journal' => 3, 'products' => ['commission' => 41, 'storage' => 42]];
    }

    private function approved(string $name = 'A marketplace', string $file = self::FEES): ChannelStatement
    {
        $statement = $this->take($this->source(['name' => $name]), $file);
        app(StatementBook::class)->approve($statement, 1);

        return $statement->fresh('source');
    }

    private function tell(int $times = 1): void
    {
        foreach (range(1, $times) as $again) {
            OdooEvent::query()->update(['due_at' => null]);
            app(TellingRun::class)->run();
        }
    }

    private function sayYes(): void
    {
        $asked = OdooApproval::query()->where('state', Approvals::ASKED)->sole();
        $this->assertSame(['settlement_bill', 'SAR'], [$asked->kind, $asked->currency]);
        $this->assertEquals(120, (float) $asked->amount);
        $this->assertTrue(app(Approvals::class)->decide(approvalId: $asked->id, isGiven: true, adminId: 1));
    }

    #[DataProvider('transports')]
    public function test_a_bill_waits_for_a_yes_and_is_written_once_however_often_it_is_told(OdooTransport $transport): void
    {
        $this->open($this->chosen(), transport: $transport);
        $statement = $this->approved();
        $this->tell(3);
        $this->assertSame(['held', 'needs_approval', 0], [OdooEvent::sole()->state, OdooEvent::sole()->reason, $this->odoo->countCalls('create')]);

        $this->sayYes();
        $this->tell(10);
        $this->assertSame([OdooEvent::TOLD, 1], [OdooEvent::sole()->state, $this->odoo->countCalls('create')]);
        $bill = $this->odoo->records['account.move'][array_key_first($this->odoo->records['account.move'])];
        $this->assertEquals([90, 30], array_map(static fn (array $line): float => (float) $line[2]['price_unit'], $bill['invoice_line_ids']));
        $this->assertArrayNotHasKey('state', $bill, 'posting it is for a person in Odoo');
        $this->assertCount(1, app(DocumentsOfASettlement::class)->of($statement));
    }

    #[DataProvider('transports')]
    public function test_an_answer_that_was_lost_is_looked_for_and_the_bill_is_not_written_twice(OdooTransport $transport): void
    {
        $this->open($this->chosen(), transport: $transport);
        $this->approved();
        $this->tell();
        $this->sayYes();
        $this->odoo->nextWrites = ['lost_after'];
        $this->tell(5);
        $this->assertSame([OdooEvent::TOLD, 1, 1], [OdooEvent::sole()->state, $this->odoo->countCalls('create'), count($this->odoo->records['account.move'])]);
    }

    public function test_a_bill_written_by_hand_for_the_same_statement_stops_it_for_a_person(): void
    {
        $this->open($this->chosen());
        $this->odoo->put('account.move', ['move_type' => 'in_invoice', 'state' => 'posted', 'company_id' => 1, 'partner_id' => 12, 'currency_id' => 77, 'ref' => 'S-9']);
        $this->approved();
        $this->tell();
        $this->assertSame([OdooEvent::NEEDS_PERSON, 'found_something_else', 0], [OdooEvent::sole()->state, OdooEvent::sole()->reason, $this->odoo->countCalls('create')]);
    }

    public function test_what_is_not_chosen_yet_is_held_and_goes_on_once_it_is(): void
    {
        $scope = $this->open(array_diff_key($this->chosen(), ['journal' => true]));
        $this->approved();
        $this->tell();
        $this->assertSame(['held', 'settlement_journal_not_chosen'], [OdooEvent::sole()->state, OdooEvent::sole()->reason]);

        OdooPolicy::query()->where('scope_id', $scope->id)->update(['settings' => json_encode($this->chosen())]);
        $this->app->forgetScopedInstances();
        $this->tell();
        $this->sayYes();
        $this->tell();
        $this->assertSame(OdooEvent::TOLD, OdooEvent::sole()->state);
    }

    public function test_one_statement_that_waits_does_not_hold_up_the_next_of_the_same_source(): void
    {
        $this->open($this->chosen());
        $this->approved();
        app(StatementBook::class)->approve($this->take(source: ChannelStatement::sole()->source, content: str_replace('S-9', 'S-10', str_replace('2027-01-04', '2027-01-11', self::FEES))), 1);
        $this->tell();
        $this->assertSame(['needs_approval', 'needs_approval'], OdooEvent::query()->orderBy('id')->pluck('reason')->all());
        $this->assertSame(2, OdooApproval::query()->where('state', Approvals::ASKED)->count());
    }

    public function test_nothing_is_kept_and_nobody_is_called_while_the_domain_is_closed(): void
    {
        $this->open($this->chosen(), SyncDirection::Off);
        $calls = count($this->odoo->calls);
        $this->approved();
        $this->tell();
        $this->assertSame([0, $calls], [OdooEvent::query()->count(), count($this->odoo->calls)]);
    }

    public function test_the_lines_of_the_bank_are_heard_once_from_the_chosen_journal_alone(): void
    {
        $bank = $this->bank();
        $this->open(['bank_accounts' => [8 => $bank->id]], SyncDirection::FromOdoo, entity: $bank->legal_entity_id);
        $line = ['company_id' => 1, 'date' => '2027-01-12', 'amount' => 720.125, 'currency_id' => [77, 'SAR'], 'payment_ref' => 'PAY-1', 'state' => 'posted'];
        $this->odoo->put('account.bank.statement.line', $line + ['journal_id' => 8]);
        $this->odoo->put('account.bank.statement.line', $line + ['journal_id' => 9]);
        $this->odoo->put('account.bank.statement.line', ['company_id' => 2, 'journal_id' => 8] + $line);
        foreach (range(1, 3) as $again) {
            app(HearingRun::class)->run(evenIfNotDue: true);
        }
        $this->assertSame(['720.125000', 'PAY-1', 'odoo'], [ChannelBankLine::sole()->amount, ChannelBankLine::sole()->description, ChannelBankLine::sole()->came_by]);
        $this->assertSame(0, $this->odoo->countCalls('create') + $this->odoo->countCalls('write'));
    }
}
