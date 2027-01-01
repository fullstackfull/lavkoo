<?php

namespace Tests\Feature\Odoo\Channels;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\MatchState;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\ChannelBankLine;
use App\Models\ChannelPayout;
use App\Models\ChannelStatement;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\Odoo\BankLinesFromOdoo;
use App\Services\Odoo\Channels\Odoo\DocumentsOfASettlement;
use App\Services\Odoo\Channels\Odoo\DraftBillOfFees;
use App\Services\Odoo\Channels\Odoo\SettlementsToOdoo;
use App\Services\Odoo\Channels\Odoo\StatementTies;
use App\Services\Odoo\Channels\Statements\PayoutBook;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\Installation;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Enums\Odoo\Matching\ReadState;
use App\Services\Odoo\Matching\Data\SideRead;
use App\Services\Odoo\Matching\EventComparison;
use Illuminate\Support\Facades\Http;

/** What Odoo is told of a settlement, what is taken from its bank, and the rows for the matching centre. Odoo is invented here. */
class SettlementsAndOdooTest extends SettlementTestCase
{
    private const FEES = self::HEADER . "S-9,2027-01-04,Sale,1,1000,SAR\nS-9,2027-01-04,Commission,1,-90,SAR\nS-9,2027-01-04,Storage fee,,-30,SAR\n";

    private function scope(?int $entity = null, string $country = 'SA', string $channel = ''): OdooScope
    {
        return new OdooScope(id: 1, installation: 'test', accountId: 1, database: 'invented', companyId: 5, legalEntityId: $entity, storefrontCountry: $country, channel: $channel);
    }

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2027_07_01_100000_create_the_odoo_engine.php'))->up();
        Installation::forget();
    }

    /** @param array<string, mixed> $settings @param array<string, mixed>|null $tax as Odoo keeps the one that was chosen */
    private function odooHolds(array $settings, ?array $tax = null): void
    {
        $this->app->instance(PolicyBook::class, new class($settings) implements PolicyBook {
            public function __construct(private readonly array $settings)
            {
            }

            public function direction(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection
            {
                return SyncDirection::cases()[0];
            }

            public function decidesOn(OdooScope $scope, OdooDomain $domain, string $field): string
            {
                return 'shop';
            }

            public function startsOn(OdooScope $scope, OdooDomain $domain): ?string
            {
                return null;
            }

            public function setting(OdooScope $scope, OdooDomain $domain, string $name): mixed
            {
                return $this->settings[$name] ?? null;
            }
        });
        $this->app->instance(ReadsOdoo::class, new class($tax) implements ReadsOdoo {
            public function __construct(private readonly ?array $tax)
            {
            }

            public function all(OdooScope $scope, string $model, array $where, array $fields): iterable
            {
                return $model === 'res.currency' ? [new RemoteRecord(ref: new RemoteRef(model: $model, id: 77), values: ['name' => $where[0][2]])] : [];
            }

            public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord
            {
                return $ref->model === 'account.tax' && $this->tax !== null ? new RemoteRecord(ref: $ref, values: $this->tax) : null;
            }

            public function count(OdooScope $scope, string $model, array $where): int
            {
                return 0;
            }

            public function has(OdooScope $scope, string $model, array $fields = []): bool
            {
                return true;
            }
        });
    }

    /** @return list<DraftBillOfFees> */
    private function told(ChannelStatement $statement, ?OdooScope $scope = null): array
    {
        $event = new ShopEvent(domain: OdooDomain::Settlements, name: StatementBook::APPROVED, of: new LocalRef(type: 'channel_settlement', id: (string) $statement->id));

        return iterator_to_array(app(SettlementsToOdoo::class)->steps($scope ?? $this->scope(), $event), false);
    }

    /** @return array<string, mixed> */
    private function settings(ChannelStatement $statement): array
    {
        return ['document' => SettlementsToOdoo::DRAFT_BILL, 'partners' => [$statement->source->provider => 12], 'journal' => 3, 'products' => ['commission' => 41, 'storage' => 42]];
    }

    private function approved(string $file = self::FEES, array $source = []): ChannelStatement
    {
        $statement = $this->take($this->source($source), $file);
        app(StatementBook::class)->approve($statement, 1);

        return $statement->fresh('source');
    }

    public function test_a_statement_of_a_shipping_company_makes_no_bill_because_its_fees_are_costs_where_it_is_kept(): void
    {
        $statement = $this->take($this->source(['template' => 'carrier_statement', 'name' => 'Swift']), "Statement No,Date,Order ID,COD Amount,Delivery Fee,Net Payable,Currency\n77,2027-01-02,1,1000,90,910,SAR\n");
        app(StatementBook::class)->approve($statement, 1);
        $this->odooHolds(['products' => ['shipping' => 41]] + $this->settings($statement->fresh('source')));

        $this->assertSame([], $this->told($statement));
        $this->assertFalse(app(StatementTies::class)->mayTie($this->scope(), (string) $statement->id, ''));
    }

    public function test_the_fees_of_an_approved_statement_become_one_draft_bill_with_no_sale_and_no_transfer_in_it(): void
    {
        $statement = $this->approved();
        $this->odooHolds($this->settings($statement));
        [$bill] = $this->told($statement);
        $values = $bill->values();

        $this->assertSame(['in_invoice', 5, 12, 3, 77, 'S-9'], [$values['move_type'], $values['company_id'], $values['partner_id'], $values['journal_id'], $values['currency_id'], $values['ref']]);
        $lines = array_column($values['invoice_line_ids'], 2);
        $this->assertEqualsCanonicalizing([[41, '90.000000'], [42, '30.000000']], array_map(static fn (array $line): array => [$line['product_id'], $line['price_unit']], $lines));
        $this->assertSame(['account.move', 'create'], [$bill->model(), $bill->method()]);
        $this->assertNotNull($bill->needsApproval(), 'a person says yes before it is written');
        $this->assertTrue($bill->is(new RemoteRecord(ref: new RemoteRef('account.move', 9), values: ['company_id' => [5, 'x'], 'partner_id' => [12, 'x'], 'currency_id' => [77, 'x'], 'ref' => 'S-9', 'invoice_origin' => $values['invoice_origin']])));
        $this->assertFalse($bill->is(new RemoteRecord(ref: new RemoteRef('account.move', 9), values: ['company_id' => [5, 'x'], 'partner_id' => [12, 'x'], 'currency_id' => [77, 'x'], 'ref' => 'S-9', 'invoice_origin' => false])), 'a bill somebody wrote by hand is not ours');
        $this->assertSame(['120.000000', 'SAR'], [$bill->amount(), $bill->currency()]);
        $this->assertSame([], array_diff(array_keys($values), $bill->mayFill()));
    }

    public function test_nothing_is_told_while_anything_is_not_chosen_or_not_approved(): void
    {
        $statement = $this->approved();
        $settings = $this->settings($statement);
        foreach (['document', 'partners', 'journal', 'products'] as $missing) {
            $this->odooHolds(array_diff_key($settings, [$missing => null]));
            $this->assertHeld($statement, "without {$missing}");
        }
        $this->odooHolds($settings);
        $this->assertHeld($statement, 'another company', $this->scope(entity: 999));
        $this->assertSame([], $this->told($this->take($this->source(['name' => 'Second']), self::FEES)), 'not approved');
        $this->switch();
        $this->assertHeld($statement, 'the switch is off');
    }

    /** Held, and not answered with nothing: an event that is answered with nothing counts as told for good. */
    private function assertHeld(ChannelStatement $statement, string $why, ?OdooScope $scope = null): void
    {
        try {
            $this->told($statement, $scope);
        } catch (OdooStoppedHere $stopped) {
            $this->assertStringStartsWith('settlement', $stopped->reason);

            return;
        }
        $this->fail('Not held: ' . $why);
    }

    public function test_a_tax_nobody_chose_an_account_for_is_not_guessed(): void
    {
        $statement = $this->approved(self::FEES . "S-9,2027-01-04,VAT on commission,1,-13.5,SAR\n");
        $this->odooHolds($this->settings($statement));
        $this->assertHeld($statement, 'no tax was chosen');
    }

    public function test_a_tax_that_comes_to_another_sum_than_the_channel_charged_is_not_sent(): void
    {
        $statement = $this->approved(self::FEES . "S-9,2027-01-04,VAT on commission,1,-13.5,SAR\n");
        $settings = $this->settings($statement) + ['tax_of_fees' => 8];
        $tax = ['amount_type' => 'percent', 'amount' => 15.0, 'price_include' => false];

        foreach (['another rate' => ['amount' => 5.0] + $tax, 'inside the price' => ['price_include' => true] + $tax, 'no share of a price' => ['amount_type' => 'fixed'] + $tax, 'gone' => null] as $why => $there) {
            $this->odooHolds($settings, $there);
            $this->assertHeld($statement, $why);
        }
        $this->odooHolds($settings, $tax);
        $lines = array_column(array_column($this->told($statement)[0]->values()['invoice_line_ids'], 2), 'tax_ids', 'product_id');
        $this->assertSame([41 => [[6, 0, [8]]], 42 => [[6, 0, []]]], $lines);
    }

    public function test_a_tax_on_only_some_of_the_fees_of_a_kind_is_not_laid_on_all_of_them(): void
    {
        $statement = $this->approved(self::FEES . "S-9,2027-01-05,Commission,2,-50,SAR\nS-9,2027-01-04,VAT on commission,1,-13.5,SAR\n");
        $this->odooHolds($this->settings($statement) + ['tax_of_fees' => 8], ['amount_type' => 'percent', 'amount' => 15.0, 'price_include' => false]);
        $this->assertHeld($statement, 'fifteen per cent of 140 are not 13.5');
    }

    private function record(int $id, string $amount, array $with = []): RemoteRecord
    {
        return new RemoteRecord(ref: new RemoteRef('account.bank.statement.line', $id), values: $with + ['journal_id' => [8, 'Bank'], 'company_id' => [5, 'x'], 'date' => '2027-01-12', 'amount' => $amount, 'currency_id' => [77, 'SAR'], 'foreign_currency_id' => false, 'amount_currency' => '0', 'payment_ref' => 'PAY-1', 'state' => 'posted']);
    }

    public function test_a_bank_line_of_odoo_is_taken_once_and_only_from_a_journal_that_was_chosen(): void
    {
        $bank = $this->bank();
        $this->odooHolds(['bank_accounts' => [8 => $bank->id]]);
        $scope = $this->scope(entity: $bank->legal_entity_id);
        $hears = app(BankLinesFromOdoo::class);

        $this->assertSame([InboundResult::Created, 0], [$hears->preview($scope, $this->record(1, '720')), ChannelBankLine::count()]);
        $this->assertSame(InboundResult::Created, $hears->take($scope, $this->record(1, '720')));
        foreach (range(1, 10) as $again) {
            $this->assertSame(InboundResult::Unchanged, $hears->take($scope, $this->record(1, '720')));
        }
        $this->assertSame(1, ChannelBankLine::count());
        $this->assertSame(InboundResult::OutOfScope, $hears->take($scope, $this->record(2, '5', ['journal_id' => [9, 'Other']])));
        $this->assertSame(InboundResult::OutOfScope, $hears->take($scope, $this->record(3, '5', ['company_id' => [6, 'Other']])));
        $this->assertSame(InboundResult::OutOfScope, $hears->take($scope, $this->record(4, '5', ['state' => 'draft'])));
        $this->assertSame(InboundResult::Refused, $hears->take($scope, $this->record(5, '5', ['currency_id' => [1, 'AED']])));
    }

    public function test_a_line_from_a_file_and_from_odoo_waits_for_a_person_and_pays_nothing_twice(): void
    {
        $statement = $this->take($this->source(), self::A_WEEK);
        $payout = app(PayoutBook::class)->announce(source: $statement->source, reference: 'PAY-1', amount: '730', on: '2027-01-10', parts: [$statement->id => '730'], by: 1);
        $bank = $this->bank();
        [$line] = $this->bankLines($bank, "2027-01-12,PAY-1,720\n");
        app(BankBook::class)->payout(line: $line, payout: $payout, told: [], by: 1);

        $this->odooHolds(['bank_accounts' => [8 => $bank->id]]);
        app(BankLinesFromOdoo::class)->take($this->scope(entity: $bank->legal_entity_id), $this->record(1, '720'));
        $second = ChannelBankLine::where('came_by', 'odoo')->sole();
        $this->assertTrue($second->may_repeat);
        $this->expectException(NotTaken::class);
        app(BankBook::class)->payout(line: $second, payout: $payout->fresh(), told: ['amount' => '10'], by: 1);
    }

    /** @return list<MatchingRow> */
    private function rows(string $payer, ?OdooScope $scope = null): array
    {
        $gives = app('odoo.matching.' . $payer . '_settlements');
        $this->assertInstanceOf(GivesRowsToMatch::class, $gives);

        return iterator_to_array($gives->rows($scope ?? $this->scope(), new MatchingPeriod(from: '2027-01-01', until: '2027-01-31', timezone: 'Asia/Riyadh')), false);
    }

    public function test_the_matching_centre_gets_the_statement_and_what_the_bank_shows_of_it(): void
    {
        $statement = $this->take($this->source(), self::A_WEEK);
        $this->assertCount(1, $this->rows('marketplace'), 'without a bank there is no row of a bank');
        $payout = app(PayoutBook::class)->announce(source: $statement->source, reference: 'PAY-1', amount: '730', on: '2027-01-10', parts: [$statement->id => '730'], by: 1);
        [$line] = $this->bankLines($this->bank(), "2027-02-12,PAY-1,720\n");
        app(BankBook::class)->payout(line: $line, payout: $payout, told: [], by: 1);

        [$channel, $bank] = $this->rows('marketplace');
        $this->assertSame(['channel', '730.000000', 'bank', '720.000000'], [$channel->side, $channel->amount, $bank->side, $bank->amount]);
        $this->assertSame([$channel->event, '10.000000', '120.000000', 'payout'], [$bank->event, $channel->figures['open'], $channel->figures['fee'], $bank->local->type]);
        $this->assertSame([[], []], [$this->rows('gateway'), $this->rows('carrier')]);
        $this->assertSame([], $this->rows('marketplace', $this->scope(country: 'KW')));
        $this->assertSame([], $this->rows('marketplace', $this->scope(entity: 999)));
        Http::assertNothingSent();
    }

    public function test_a_settlement_that_arrived_whole_agrees_though_nobody_names_the_tax_of_its_fees_a_second_time(): void
    {
        $statement = $this->take($this->source(), self::A_WEEK);
        $payout = app(PayoutBook::class)->announce(source: $statement->source, reference: 'PAY-1', amount: '730', on: '2027-01-10', parts: [$statement->id => '730'], by: 1);
        [$line] = $this->bankLines($this->bank(), "2027-01-12,PAY-1,730\n");
        app(BankBook::class)->payout(line: $line, payout: $payout, told: [], by: 1);

        $verdict = app(EventComparison::class)->of(rows: $this->rows('marketplace'), needs: ['channel', 'bank'], reads: $this->bothSidesRead(), today: '2027-01-31', companyCurrency: 'SAR');
        $this->assertSame([MatchState::Matched, 'agrees'], [$verdict->state, $verdict->reason]);
    }

    public function test_a_transfer_in_another_currency_that_came_short_does_not_agree_in_silence(): void
    {
        $bank = $this->bank(['currency' => 'KWD']);
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::HEADER . "S-1,2027-01-04,Sale,1001,1000,SAR\n");
        $payout = app(PayoutBook::class)->announce(source: $statement->source, reference: 'PAY-1', amount: '1000', on: '2027-01-10', parts: [$statement->id => '1000'], by: 1);
        [$line] = $this->bankLines($bank, "2027-01-11,PAY-1,60.000\n");
        $use = app(BankBook::class)->payout(line: $line, payout: $payout, told: ['rate' => '0.0820', 'rate_day' => '2027-01-10'], by: 1);
        $this->assertSame('-22.000000', $use->exchange_difference);

        // The same whether the company keeps its books in the money of the payout, of the bank or of neither.
        foreach (['SAR', 'KWD', 'AED'] as $companyCurrency) {
            $verdict = app(EventComparison::class)->of(rows: $this->rows('marketplace'), needs: ['channel', 'bank'], reads: $this->bothSidesRead(), today: '2027-01-31', companyCurrency: $companyCurrency);
            $this->assertSame([MatchState::Differs, 'exchange_difference', '-268.292683'], [$verdict->state, $verdict->reason, $verdict->headline->parts['exchange_difference'] ?? null], $companyCurrency);
        }
    }

    /** @return array<string, SideRead> */
    private function bothSidesRead(): array
    {
        return ['channel' => new SideRead(side: 'channel', state: ReadState::Whole), 'bank' => new SideRead(side: 'bank', state: ReadState::Whole)];
    }

    public function test_the_parts_of_a_shared_payout_add_up_to_it(): void
    {
        $source = $this->source();
        $statements = array_map(fn (int $of): ChannelStatement => $this->take($source, self::HEADER . "N-{$of},2027-01-0{$of},Sale,{$of},100,SAR\n", name: "{$of}.csv"), [1, 2, 3]);
        $payout = app(PayoutBook::class)->announce(source: $source, reference: 'ALL', amount: '300', on: '2027-01-10', parts: array_fill_keys(array_map(static fn ($one): int => $one->id, $statements), '100'), by: 1);
        [$first, $second] = $this->bankLines($this->bank(), "2027-01-12,ALL,100\n2027-01-13,ALL,200\n");
        app(BankBook::class)->payout(line: $first, payout: $payout, told: [], by: 1);
        $ofTheBank = fn (): array => array_values(array_filter($this->rows('marketplace'), static fn (MatchingRow $row): bool => $row->side === 'bank'));
        $this->assertSame([false], array_values(array_unique(array_map(static fn (MatchingRow $row): bool => $row->isFinal, $ofTheBank()))), 'a share of a part is nobody\'s knowledge');

        app(BankBook::class)->payout(line: $second, payout: $payout->fresh(), told: [], by: 1);
        $rows = $ofTheBank();
        $this->assertEqualsWithDelta(300, array_sum(array_map(static fn (MatchingRow $row): float => (float) $row->amount, $rows)), 0.00001);
        $this->assertSame([true], array_values(array_unique(array_map(static fn (MatchingRow $row): bool => $row->isFinal, $rows))));
        $this->assertSame(1, ChannelPayout::count());
    }

    public function test_an_approval_without_an_engine_breaks_nothing(): void
    {
        $this->assertNotNull($this->approved()->approved_at);
        $this->switch(ChannelMoney::STATEMENTS);
        $this->assertSame([], app(DocumentsOfASettlement::class)->of($this->approved(source: ['name' => 'Second'])) ?? []);
    }
}
