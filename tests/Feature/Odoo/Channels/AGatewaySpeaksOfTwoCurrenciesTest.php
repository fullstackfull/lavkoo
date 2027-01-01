<?php

namespace Tests\Feature\Odoo\Channels;

use App\Enums\OperationalCosts\CostComponent;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementLine;
use App\Models\ChannelStatementSource;
use App\Models\LegalEntity;
use App\Models\OperationalCostEntry;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\Contracts\HearsOfStatements;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\SourceKind;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/** What the payments part rests on: the statement of a gateway, its references, its second currency, and being told of a change. */
class AGatewaySpeaksOfTwoCurrenciesTest extends SettlementTestCase
{
    private const TWO = "Settlement No,Date,Merchant Reference,Payment ID,Type,Transaction Amount,Transaction Currency,Exchange Rate,Gross,Fee,Net,Settlement Currency\n"
        . "G-1,2027-01-02,501,pay_1,Payment,100,SAR,0.97,97,3,94,AED\n"
        . "G-1,2027-01-02,502,pay_2,Payment,10.000,KWD,11.9,119,4,115,AED\n";

    /** @var list<string> */
    private array $heard = [];

    private function gateway(array $with = []): ChannelStatementSource
    {
        return $this->source($with + ['name' => 'A gateway', 'template' => 'gateway_statement', 'currency' => 'AED']);
    }

    public function test_two_payments_in_other_currencies_are_counted_in_the_settled_one_and_keep_what_the_customer_paid(): void
    {
        $statement = $this->take($this->gateway(), self::TWO);
        $this->assertSame('209.000000', $this->figures($statement)->payable()->toStorage());
        $sales = ChannelStatementLine::where('kind', MovementKind::Sale)->orderBy('id')->get();
        $this->assertSame(
            [['501', 'pay_1', '97.000000', 'AED', '100.000000', 'SAR', '0.9700000000'], ['502', 'pay_2', '119.000000', 'AED', '10.000000', 'KWD', '11.9000000000']],
            $sales->map(static fn (ChannelStatementLine $line): array => [$line->order_reference, $line->item_reference, $line->amount, $line->currency, $line->original_amount, $line->original_currency, $line->provider_rate])->all(),
        );
        $fees = ChannelStatementLine::where('kind', MovementKind::Commission)->get();
        $this->assertSame([['-3.000000', null], ['-4.000000', null]], $fees->map(static fn (ChannelStatementLine $line): array => [$line->amount, $line->original_amount])->all(), 'the amount of the customer stands once');
    }

    public function test_an_amount_of_a_transaction_alone_is_the_settled_one(): void
    {
        $statement = $this->take($this->gateway(), "Settlement No,Date,Order ID,Type,Transaction Amount,Fee,Net\nG-2,2027-01-02,1,Payment,100,3,97\n");
        $this->assertSame('97.000000', $this->figures($statement)->payable()->toStorage());
        $this->assertSame(['100.000000', null], [ChannelStatementLine::where('kind', MovementKind::Sale)->sole()->amount, ChannelStatementLine::where('kind', MovementKind::Sale)->sole()->original_amount]);
    }

    public function test_a_rate_that_could_be_two_figures_is_refused(): void
    {
        $read = $this->read($this->gateway(), str_replace(',0.97,', ',"1,234",', self::TWO));
        $this->assertFalse($read->canBeTaken());
        $this->assertStringContainsString('2', $read->refusals[0]);
    }

    public static function labels(): array
    {
        return [
            ['Refund fee', MovementKind::RefundFee], ['Refund processing fee', MovementKind::RefundFee], ['Chargeback fee', MovementKind::DisputeFee], ['Payout fee', MovementKind::TransferFee],
            ['FX fee', MovementKind::ConversionFee], ['Cross-border fee', MovementKind::ConversionFee], ['Adjustment', MovementKind::Adjustment], ['Refund', MovementKind::Refund], ['Chargeback', MovementKind::Dispute],
            ['Payout', MovementKind::Transfer],
        ];
    }

    #[DataProvider('labels')]
    public function test_each_fee_of_a_gateway_has_its_own_kind(string $label, MovementKind $kind): void
    {
        $this->take($this->gateway(), "Settlement No,Date,Order ID,Type,Net\nG-3,2027-01-02,1,Payment,500\nG-3,2027-01-02,1,{$label},-5\n");
        $this->assertSame($kind, ChannelStatementLine::where('label', $label)->sole()->kind);
        $this->assertSame($kind->isFee() ? CostComponent::PaymentGateway : null, $kind->costComponent(SourceKind::Gateway));
    }

    public function test_the_holder_of_a_merchant_account_may_be_another_company_and_only_for_a_gateway(): void
    {
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists('legal_entities'));
        $holder = LegalEntity::query()->create(['legal_name' => 'The holder', 'country' => 'AE', 'functional_currency' => 'AED']);
        $this->assertSame($holder->id, $this->gateway(['legal_entity_id' => $holder->id])->legal_entity_id);
        $this->expectException(NotTaken::class);
        $this->source(['legal_entity_id' => $holder->id]);
    }

    public function test_the_fees_of_a_gateway_are_not_handed_to_the_costs_from_here(): void
    {
        $this->switch(ChannelMoney::STATEMENTS, ChannelMoney::BANK, ChannelMoney::COSTS);
        app(StatementBook::class)->approve($this->take($this->gateway(), self::TWO), 1);
        $this->assertSame(0, OperationalCostEntry::query()->count());
    }

    public function test_the_matching_centre_gets_one_row_for_the_statement_of_a_gateway(): void
    {
        $source = $this->gateway();
        $statement = $this->take($source, self::TWO);
        $scope = new OdooScope(id: 1, installation: 'test', accountId: 1, database: 'invented', companyId: 5, legalEntityId: $source->legal_entity_id);
        $rows = [...app('odoo.matching.gateway_settlements')->rows($scope, new MatchingPeriod(from: '2027-01-01', until: '2027-01-31', timezone: 'Asia/Riyadh'))];
        $this->assertSame([['gateway', 'channel_settlement:' . $statement->id, '209.000000', 'AED']], array_map(static fn ($row): array => [$row->side, $row->event, $row->amount, $row->currency], $rows));
    }

    private function listen(?string $failsOn = null): void
    {
        $hear = function (string $what, ChannelStatement $statement) use ($failsOn): void {
            $this->heard[] = $what . ' ' . $statement->number;
            throw_if($what === $failsOn, new RuntimeException('no'));
        };
        $this->app->instance('test.hears', new class ($hear) implements HearsOfStatements {
            public function __construct(private readonly \Closure $hear)
            {
            }

            public function taken(ChannelStatement $statement): void
            {
                ($this->hear)('taken', $statement);
            }

            public function changed(ChannelStatement $statement): void
            {
                ($this->hear)('changed', $statement);
            }

            public function approved(ChannelStatement $statement): void
            {
                ($this->hear)('approved', $statement);
            }

            public function takenBack(ChannelStatement $statement): void
            {
                ($this->hear)('takenBack', $statement);
            }
        });
        $this->app->tag(['test.hears'], StatementBook::HEARERS);
    }

    public function test_another_part_hears_of_every_change_once(): void
    {
        $this->listen();
        $book = app(StatementBook::class);
        $source = $this->gateway();
        $statement = $this->take($source, "Settlement No,Date,Order ID,Type,Net\nG-4,2027-01-02,1,Payment,500\nG-4,2027-01-02,1,Moonlight levy,-5\n");
        $named = $book->decideKind(source: $source, label: ChannelStatementLine::whereNull('kind')->orderByDesc('id')->first()->label, kind: MovementKind::Commission, by: 1);
        $this->assertSame(1, $named);
        $second = $this->take($source, "Settlement No,Date,Order ID,Type,Net\nG-5,2027-01-09,1,Sale,500\n", name: 'next.csv');
        $book->approve($second, 1);
        $book->takeBack($statement);
        $this->assertSame(['taken G-4', 'changed G-4', 'taken G-5', 'approved G-5', 'takenBack G-4'], $this->heard);
    }

    public function test_what_another_part_cannot_take_undoes_the_change(): void
    {
        $this->listen(failsOn: 'taken');
        try {
            $this->take($this->gateway(), self::TWO);
            $this->fail('It went on.');
        } catch (RuntimeException) {
            $this->assertSame([0, 0], [ChannelStatement::count(), ChannelStatementLine::count()]);
        }
    }
}
