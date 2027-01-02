<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Models\CarrierCashMovement;
use App\Models\CarrierStatement;
use App\Models\ChannelBankAccount;
use App\Models\ChannelBankLine;
use App\Models\ChannelBankUse;
use App\Models\ProviderFulfillment;
use App\Services\CourierCash\CashOfCouriers;
use App\Services\CourierCash\CourierStatements;
use App\Services\CourierCash\StatementNotTaken;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\CashPaidOver;
use App\Services\Fulfillment\Statements\CashOfParcels;
use App\Services\Fulfillment\Statements\StatementsOfACarrier;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\Bank\TransfersOfCarriers;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Platform\Policy;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\Wallet\WalletTables;

/** The statements of a shipping company stand in one place and the lines of the bank in another. Each reads the other and neither keeps a copy. */
class ATransferOfACarrierIsOneLineOfTheBankTest extends OwnGoodsTestCase
{
    use BuildsTheSettlementTables;

    private const MIGRATIONS = [
        '2026_11_07_100000_create_operational_cost_tables.php', '2026_11_08_100000_add_state_before_dispute_to_operational_cost_entries.php', '2027_07_06_100000_create_the_settlements_of_channels.php',
        '2027_07_06_100100_create_the_bank_lines_of_companies.php', '2027_09_16_100000_let_a_bank_line_pay_the_transfer_of_a_carrier.php', '2027_05_06_100000_keep_the_cash_statements_of_couriers.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::MIGRATIONS as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        foreach (['third_party_delivery_tracking_id', 'delivery_service_name'] as $column) {
            if (!Schema::hasColumn('orders', $column)) {
                Schema::table('orders', static fn (Blueprint $table) => $table->string($column)->nullable());
            }
        }
        $this->createTheSettlementTables();
        $this->bankIsRead(true);
    }

    public function test_the_line_of_the_bank_is_what_the_carrier_paid_over_and_both_parts_say_the_same(): void
    {
        [$first, $second] = $this->twoParcels();
        $transfer = $this->paidOver([$first, '350'], [$second, '350']);
        $line = $this->bankLine('T-1 swift', '700');

        $offered = $this->transfers()->mayBe($line)->sole();
        $this->assertSame([$transfer->id, '700.000000', true], [$offered['transfer']->id, $offered['open']->toStorage(), $offered['is_named']]);
        $this->transfers()->arrived(line: $line, transfer: $transfer->id, amount: null, bankFee: null, by: 1);

        $this->assertSame([700.0, '2027-01-12'], [(float) $transfer->refresh()->received_amount, $transfer->received_day->toDateString()]);
        $this->assertTrue(app(BankBook::class)->leftOf($line->refresh())->isZero(), 'the line is used up and pays nothing else');
        $this->assertTrue(app(CashOfParcels::class)->of(collect([$first->refresh()]))->sole()->isMatched());
        $this->assertSame([['carrier', '700.000000'], ['bank', '700.000000']], $this->matched());
        $this->assertTrue($this->transfers()->mayBe($this->bankLine('T-1 again', '700'))->isEmpty());
        Http::assertNothingSent();
    }

    public function test_while_the_bank_is_read_nobody_types_a_line_of_it_a_second_time(): void
    {
        [$first] = $this->twoParcels();
        $transfer = $this->paidOver([$first, '350']);
        $this->assertNotDone(fn () => app(CashPaidOver::class)->writeBankLine($transfer, 'BANK-1', '350', '2027-01-12', by: 1));

        $this->bankIsRead(false);
        app(CashPaidOver::class)->writeBankLine($transfer, 'BANK-1', '350', '2027-01-12', by: 1);
        $this->assertSame([['carrier', '350.000000'], ['bank', '350.000000']], $this->matched(), 'a shop that reads no bank writes it by hand, as before');
    }

    public function test_a_line_that_is_taken_back_or_undone_by_the_bank_opens_the_transfer_again(): void
    {
        [$first] = $this->twoParcels();
        $transfer = $this->paidOver([$first, '350']);
        $line = $this->bankLine('T-1', '350');
        app(BankBook::class)->takeBack($this->transfers()->arrived(line: $line, transfer: $transfer->id, amount: null, bankFee: null, by: 1));
        $this->assertSame([null, null, null], [$transfer->refresh()->received_reference, $transfer->received_amount, $transfer->received_day]);

        $this->transfers()->arrived(line: $line, transfer: $transfer->id, amount: null, bankFee: null, by: 1);
        $this->assertSame(350.0, (float) $transfer->refresh()->received_amount);
        app(BankBook::class)->reverse(line: $line->refresh(), by: $this->bankLine('undone', '-350'));
        $this->assertNull($transfer->refresh()->received_amount);
        $this->assertSame([['carrier', '350.000000']], $this->matched());
    }

    public function test_one_line_for_two_transfers_and_two_lines_for_one_are_each_counted_once(): void
    {
        [$first, $second] = $this->twoParcels();
        $this->paidOver([$first, '350', 'T-1'], [$second, '350', 'T-2']);
        [$one, $two] = CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->orderBy('id')->get()->all();
        $both = $this->bankLine('together', '400');
        $this->transfers()->arrived(line: $both, transfer: $one->id, amount: '350', bankFee: null, by: 1);
        $this->transfers()->arrived(line: $both, transfer: $two->id, amount: null, bankFee: null, by: 1);
        $this->assertSame([350.0, 50.0], [(float) $one->refresh()->received_amount, (float) $two->refresh()->received_amount]);

        $rest = $this->bankLine('the rest', '290');
        $this->transfers()->arrived(line: $rest, transfer: $two->id, amount: null, bankFee: '10', by: 1);
        $this->assertSame(350.0, (float) $two->refresh()->received_amount, 'what the bank kept was paid over too');
        $this->assertNotTaken(fn () => $this->transfers()->arrived(line: $this->bankLine('too much', '1'), transfer: $two->id, amount: null, bankFee: null, by: 1));
        $this->assertSame(3, ChannelBankUse::count());
    }

    public function test_the_bank_of_another_country_or_currency_did_not_receive_it(): void
    {
        [$first] = $this->twoParcels();
        $transfer = $this->paidOver([$first, '350']);
        foreach ([['storefront_country' => 'KW'], ['currency' => 'AED', 'name' => 'Dirhams']] as $of) {
            $line = $this->bankLine('T-1', '350', $of);
            $this->assertTrue($this->transfers()->mayBe($line)->isEmpty());
            $this->assertNotTaken(fn () => $this->transfers()->arrived(line: $line, transfer: $transfer->id, amount: null, bankFee: null, by: 1));
        }
        $this->assertNull($transfer->refresh()->received_amount);
    }

    public function test_the_older_book_of_couriers_leaves_an_account_with_statements_to_its_own_page(): void
    {
        [$first, $second] = $this->twoParcels();
        $first->forceFill(['delivered_at' => now(), 'status' => 'delivered'])->save();
        $courier = 'connected:' . self::SWIFT;
        $cash = app(CashOfCouriers::class);
        $this->assertSame([0, true], [$cash->open($courier)->count(), $cash->isKeptAtTheDesk($courier)]);
        $sheet = tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($sheet, "Tracking No,COD Amount\n{$first->tracking_number},350\n");
        try {
            app(CourierStatements::class)->take(courier: $courier, told: ['number' => 'W-1', 'currency' => 'SAR'], file: $sheet, by: 1);
            $this->fail('the same cash was counted in two books');
        } catch (StatementNotTaken) {
            $this->assertSame(0, DB::table('courier_cash_statements')->count());
        }

        app(CarrierDesks::class)->save(self::SWIFT, '', ['takes_statements' => false], by: 1);
        $this->assertSame([1, false], [$cash->open($courier)->count(), $cash->isKeptAtTheDesk($courier)]);
        app(CourierStatements::class)->take(courier: $courier, told: ['number' => 'W-1', 'currency' => 'SAR'], file: $sheet, by: 1);
        $this->assertSame(1, DB::table('courier_cash_statements')->count());
        unlink($sheet);
    }

    /** @return list<ProviderFulfillment> two parcels of one order, 350 to be collected with each */
    private function twoParcels(): array
    {
        $order = $this->orderOf([1 => [2, 1000.0]], overrides: $this->partPaid());
        $account = $this->runningAccount(switches: ['makes_parcels', 'takes_statements', 'books_costs']);

        return array_map(function (int $ignored) use ($order, $account): ProviderFulfillment {
            $parcel = $this->release($this->direct($order, $account, [1 => 1]))->refresh();
            $parcel->forceFill(['delivered_at' => now()])->save();

            return $parcel;
        }, [1, 2]);
    }

    /** @param array{0: ProviderFulfillment, 1: string, 2?: string} ...$rows parcel, cash, transfer */
    private function paidOver(array ...$rows): CarrierCashMovement
    {
        $file = tempnam(sys_get_temp_dir(), 'statement');
        file_put_contents($file, "Order Number,Date,Transfer Reference,Currency,COD Amount\n" . implode("\n", array_map(static fn (array $row): string => implode(',', [$row[0]->reference, '2027-01-10', $row[2] ?? 'T-1', 'SAR', $row[1]]), $rows)));
        $statements = app(StatementsOfACarrier::class);
        $statements->take($statements->preview(provider: self::SWIFT, accountKey: '', file: $file, fileName: 'statement.csv', by: 1), by: 1);
        unlink($file);
        $this->assertSame(1, CarrierStatement::count());

        return CarrierCashMovement::query()->where('kind', CarrierCashMovement::TRANSFER)->orderBy('id')->firstOrFail();
    }

    /** @param array<string, string> $of */
    private function bankLine(string $words, string $amount, array $of = []): ChannelBankLine
    {
        $of += ['name' => 'The bank', 'currency' => 'SAR', 'storefront_country' => 'SA'];
        $account = ChannelBankAccount::query()->where($of)->first() ?? app(BankBook::class)->open(told: $of, by: 1);
        $file = tempnam(sys_get_temp_dir(), 'bank');
        file_put_contents($file, "Date,Description,Amount\n2027-01-12,{$words},{$amount}\n");
        $taken = app(BankBook::class)->take(account: $account, file: $file, name: 'bank.csv', told: [], by: 1);
        unlink($file);

        return ChannelBankLine::query()->where('file_id', $taken->id)->sole();
    }

    /** @return list<array{string, string}> side and amount */
    private function matched(): array
    {
        $scope = new OdooScope(id: 1, installation: 'test', accountId: 1, database: 'invented', companyId: 5, storefrontCountry: 'SA');
        $rows = app('odoo.matching.carrier_settlements')->rows($scope, new MatchingPeriod(from: '2027-01-01', until: '2027-01-31', timezone: 'Asia/Riyadh'));

        return array_map(static fn (MatchingRow $row): array => [$row->side, Money::of($row->amount)->toStorage()], iterator_to_array($rows, false));
    }

    private function transfers(): TransfersOfCarriers
    {
        return app(TransfersOfCarriers::class);
    }

    private function bankIsRead(bool $isRead): void
    {
        foreach ([ChannelMoney::STATEMENTS, ChannelMoney::BANK] as $switch) {
            WalletTables::setSetting($switch, $isRead ? '1' : '0');
        }
        $this->app->forgetInstance(Policy::class);
    }

    private function assertNotTaken(Closure $ask): void
    {
        try {
            $ask();
        } catch (NotTaken) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('it was taken');
    }
}
