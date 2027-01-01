<?php

namespace Tests\Feature\Odoo\Channels;

use App\Enums\OperationalCosts\CostComponent;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementSource;
use App\Models\OperationalCostEntry;
use App\Models\OperationalCostInvoice;
use App\Models\OperationalCostInvoiceItem;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelEvent;
use App\Models\SalesChannelSyncState;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\FeeOnce;
use App\Services\Odoo\Channels\FeesOfAStatement;
use App\Services\Odoo\Channels\HowASourceIsReached;
use App\Services\Odoo\Channels\MovementGroup;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Channels\Statements\StatementsFromTheInterface;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\Data\RemoteFinancialEntry;
use App\Services\SalesChannels\Finance\ChannelFeeImporter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesChannelAccounts;

/** The same fee from the interface, a file, the same file renamed, a fee invoice and the bank: one effect. */
class OneFeeToldBySeveralCountsOnceTest extends SettlementTestCase
{
    use CreatesChannelAccounts;

    private const FILE = "Statement Number,Date,Type,Order ID,Amount,Currency\n900,2027-01-04,Sale,O-1,1000,SAR\n900,2027-01-04,Commission,O-1,-90,SAR\n";

    protected function setUp(): void
    {
        parent::setUp();
        config(['operational_costs.enabled' => true]);
    }

    /** @return array<string, array{0: string, 1: bool}> the channel, and whether it has an interface that brings its fees */
    public static function channels(): array
    {
        return ['amazon' => ['amazon', true], 'trendyol' => ['trendyol', true], 'noon' => ['noon', false], 'one without a connector' => ['', false]];
    }

    private function account(string $channel): ?SalesChannelAccount
    {
        return match ($channel) {
            'amazon' => $this->amazonAccount(),
            'trendyol' => $this->trendyolAccount(),
            'noon' => $this->noonAccount(),
            default => null,
        };
    }

    private function byInterface(SalesChannelAccount $account, string $identity = 'e-1', string $amount = '90', array $with = []): void
    {
        app(ChannelFeeImporter::class)->import($account, [new RemoteFinancialEntry(...$with + [
            'identity' => $identity, 'category' => RemoteFinancialEntry::FEE, 'component' => CostComponent::MarketplaceCommission, 'amount' => Money::of($amount), 'currency' => 'SAR', 'orderId' => 'O-1', 'packageId' => null, 'lineId' => null, 'sku' => null,
            'postedAt' => CarbonImmutable::parse('2027-01-04'), 'rawType' => 'Commission', 'meta' => ['settlement_id' => '900'],
        ])]);
    }

    private function invoice(ChannelStatementSource $source, string $number): void
    {
        $invoice = new OperationalCostInvoice();
        $invoice->forceFill(['kind' => 'marketplace_statement', 'party_type' => 'marketplace', 'party_name' => $source->name, 'source' => 'import', 'invoice_date' => '2027-01-07', 'provider_code' => $source->provider, 'account_id' => $source->account_id, 'invoice_number' => $number, 'period_start' => '2027-01-01', 'period_end' => '2027-01-07', 'currency' => 'SAR', 'total' => '90', 'status' => 'draft'])->save();
        (new OperationalCostInvoiceItem())->forceFill(['invoice_id' => $invoice->id, 'line_no' => 1, 'dedupe_key' => sha1($number), 'cost_component' => CostComponent::MarketplaceCommission->value, 'description' => 'Commission', 'amount' => '90', 'currency' => 'SAR', 'match_status' => 'unmatched'])->save();
    }

    private function commissionOf(ChannelStatement $statement): FeeOnce
    {
        [$fee] = array_values(array_filter(app(FeesOfAStatement::class)->of($statement->load('source')), static fn (FeeOnce $fee): bool => $fee->kind === MovementKind::Commission));

        return $fee;
    }

    #[DataProvider('channels')]
    public function test_the_fee_counts_once_however_many_tell_of_it(string $channel, bool $hasAnInterface): void
    {
        Http::fake();
        $this->switch(ChannelMoney::STATEMENTS, ChannelMoney::BANK, ChannelMoney::COSTS);
        $account = $this->account($channel);
        $source = $this->source($account === null ? [] : ['account_id' => $account->id]);
        if ($hasAnInterface) {
            $this->byInterface($account);
        }
        $statement = $this->take($source, self::FILE);
        foreach (range(1, 3) as $again) {
            try {
                $this->take($source, self::FILE, name: "renamed-{$again}.csv");
                $this->fail('the renamed file was taken');
            } catch (NotTaken) {
            }
        }
        $this->invoice($source, '900');
        $bank = $this->bank(['storefront_country' => $source->storefront_country]);
        [$line] = $this->bankLines($bank, "2027-01-08,COMMISSION 900,-90\n");
        app(BankBook::class)->fee(line: $line, statement: $statement, kind: MovementKind::Commission, amount: null, by: 1);
        app(StatementBook::class)->approve($statement, 1);

        $fee = $this->commissionOf($statement);
        $this->assertSame(['statement', ...($hasAnInterface ? ['interface'] : []), 'invoice', 'bank'], array_keys($fee->told));
        $this->assertSame(['90.000000', true], [$fee->counted()->toStorage(), $fee->sidesAgree()]);
        $this->assertSame('-90.000000', $this->figures($statement)->of(MovementGroup::Fee)->toStorage());
        $this->assertSame($account === null ? 0 : 1, OperationalCostEntry::query()->where('cost_component', CostComponent::MarketplaceCommission->value)->count(), 'the ledger holds the fee once');
        Http::assertNothingSent();
    }

    public function test_the_bank_line_pays_no_second_fee(): void
    {
        $statement = $this->take($this->source(), self::FILE);
        [$line] = $this->bankLines($this->bank(), "2027-01-08,COMMISSION,-90\n");
        app(BankBook::class)->fee(line: $line, statement: $statement, kind: MovementKind::Commission, amount: '60', by: 1);
        $this->expectException(NotTaken::class);
        app(BankBook::class)->fee(line: $line, statement: $statement, kind: MovementKind::Commission, amount: '31', by: 1);
    }

    public function test_where_the_sides_differ_it_is_said_and_nothing_is_made_equal(): void
    {
        $account = $this->amazonAccount();
        $this->byInterface($account, amount: '88');
        $statement = $this->take($this->source(['account_id' => $account->id]), self::FILE);

        $fee = $this->commissionOf($statement);
        $this->assertSame([false, '90.000000', '88.000000'], [$fee->sidesAgree(), $fee->counted()->toStorage(), $fee->told['interface']->toStorage()]);
    }

    public function test_the_fees_of_a_file_reach_the_costs_only_behind_their_switch_and_after_the_approval(): void
    {
        $account = $this->noonAccount();
        $source = $this->source(['account_id' => $account->id]);
        $statement = $this->take($source, self::FILE);
        $this->assertSame(0, OperationalCostEntry::count());
        app(StatementBook::class)->approve($statement, 1);
        $this->assertSame([0, 0], [OperationalCostEntry::count(), SalesChannelEvent::count()], 'the switch of the costs is off');

        $this->switch(ChannelMoney::STATEMENTS, ChannelMoney::COSTS);
        $second = $this->take($source, str_replace(['900', 'O-1'], ['901', 'O-2'], self::FILE), name: 'second.csv');
        app(StatementBook::class)->approve($second, 1);
        $this->assertSame([1, '90.000000'], [OperationalCostEntry::count(), Money::of(OperationalCostEntry::sole()->amount)->toStorage()]);
    }

    /** 1,000 sold, 100 given back, 90 commission: 810. What Amazon holds back is not in it, and an invoice that repeats a fee neither. */
    public function test_a_settlement_the_interface_brought_becomes_one_statement(): void
    {
        $account = $this->amazonAccount();
        $entry = fn (string $identity, string $category, string $amount, array $meta = []) => $this->byInterface($account, $identity, $amount, ['category' => $category, 'rawType' => $category === RemoteFinancialEntry::FEE ? 'Commission' : 'Principal', 'meta' => $meta + ['settlement_id' => '900']]);
        $entry('s', RemoteFinancialEntry::SALE, '1000');
        $entry('r', RemoteFinancialEntry::REFUND, '-100');
        $entry('f', RemoteFinancialEntry::FEE, '90');
        $entry('d', RemoteFinancialEntry::SALE, '400', ['status' => 'DEFERRED']);
        $entry('x', RemoteFinancialEntry::DUPLICATE_OF_ANOTHER_ENTRY, '90');
        $source = $this->source(['account_id' => $account->id]);
        $interface = app(StatementsFromTheInterface::class);
        $this->assertSame(['900'], $interface->waiting($source));

        $statement = $interface->take(source: $source, number: '900', by: 1);
        $this->assertSame(['810.000000', 'api', []], [$this->figures($statement)->payable()->toStorage(), $statement->came_by, $interface->waiting($source)]);
        $this->expectException(NotTaken::class);
        $this->take($source, self::FILE);
    }

    /** Trendyol gives a refund above nought in its interface and as a debt in its statement: it is one refund. */
    public function test_the_signs_of_trendyol_make_no_second_operation(): void
    {
        $account = $this->trendyolAccount();
        $this->byInterface($account, 's', '1000', ['category' => RemoteFinancialEntry::SALE, 'rawType' => 'Sale']);
        $this->byInterface($account, 'r', '100', ['category' => RemoteFinancialEntry::REFUND, 'rawType' => 'Return']);
        $statement = app(StatementsFromTheInterface::class)->take(source: $this->source(['account_id' => $account->id]), number: '900', by: 1);
        $this->assertSame(['900.000000', '-100.000000'], [$this->figures($statement)->payable()->toStorage(), $this->figures($statement)->of(MovementGroup::Refund)->toStorage()]);
    }

    public function test_a_source_is_called_connected_only_after_a_read_that_ended_well(): void
    {
        Http::fake();
        $amazon = $this->source(['account_id' => ($account = $this->amazonAccount())->id]);
        $noon = $this->source(['account_id' => $this->noonAccount()->id]);
        $file = $this->source();
        $of = static fn (): array => array_map(static fn (array $one): string => $one['state'], app(HowASourceIsReached::class)->of(ChannelStatementSource::with('account')->orderBy('id')->get()));
        $this->assertSame([$amazon->id => 'ready_to_be_tried', $noon->id => 'by_file', $file->id => 'by_file'], $of());

        SalesChannelSyncState::updateOrCreate(['account_id' => $account->id, 'resource' => 'finances'], ['last_attempt_at' => now(), 'last_success_at' => now()]);
        $this->assertSame('ready_to_be_tried', $of()[$amazon->id], 'the sign-in itself was never seen to work');
        $account->forceFill(['connection_status' => 'ok'])->save();
        $this->assertSame('connected', $of()[$amazon->id]);
        $this->assertSame(0, app(HowASourceIsReached::class)->of(collect([$file]))[$file->id]['statements']);
        Http::assertNothingSent();
    }
}
