<?php

namespace Tests\Feature\DirectSupply;

use App\Enums\DirectSupply\GoodsSource;
use App\Models\DirectDelivery;
use App\Models\DirectOrder;
use App\Models\OperationalCostEntry;
use App\Models\SupplierBillShare;
use App\Models\SupplierMoneyUse;
use App\Services\DirectSupply\SourcesOfLines;
use App\Services\DirectSupply\SupplierAccounts;
use App\Services\DirectSupply\SupplierBills;
use App\Services\OperationalCosts\Support\Money;
use Tests\Support\Concurrency\ConcurrentRunner;

/** Five processes at the same instant against a real MySQL or MariaDB: one request, one cost, and never more divided, sent or spent than there is. */
class SeveralAtOnceTest extends DirectSupplyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
    }

    public function test_one_sale_asked_for_by_five_is_one_request(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $mapping = $this->channelSale('100');
        $sale = $this->sale($mapping);
        $line = array_values($sale->lines)[0];
        app(SourcesOfLines::class)->say($sale, $line, GoodsSource::SupplierDirect, $supplier->id, adminId: 1);

        $answers = $this->atOnce('prepare', array_fill(0, 5, ['mapping_id' => $mapping->id, 'unit_costs' => [$line->targetType . ':' . $line->targetId => '60']]));
        $this->assertSame([1, 1], [DirectOrder::query()->count(), count(array_unique(array_filter($answers)))], implode(' ', $answers));
        $this->assertSame('60.000000', $this->goods($mapping)->amount);
    }

    public function test_a_bill_divided_and_approved_by_five_counts_once_and_never_more_than_it_says(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        [$first, $second] = [$this->channelSale('100'), $this->channelSale('100')];
        $lines = [$this->requested($first, $supplier)->lines->sole()->id, $this->requested($second, $supplier)->lines->sole()->id];
        $bill = $this->bill($supplier, [['kind' => 'goods', 'quantity' => 1, 'unit_price' => '60.125']]);

        $answers = $this->atOnce('divide', array_map(static fn (int $no): array => ['item_id' => $bill->items->sole()->id, 'line_id' => $lines[$no % 2], 'quantity' => '1'], range(0, 4)));
        $this->assertSame('60.125000', Money::sum(SupplierBillShare::query()->pluck('amount'))->toStorage(), implode(' ', $answers));

        $this->atOnce('approve', array_fill(0, 5, ['invoice_id' => $bill->id]));
        $this->assertSame(1, OperationalCostEntry::query()->where('is_effective', true)->where('amount', '60.125')->count());
        $this->assertSame('60.125000', app(SupplierAccounts::class)->balance($supplier->id, null, 'SAR')->owed->toStorage());
    }

    public function test_a_wallet_is_not_spent_twice_and_a_parcel_is_not_told_twice(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $mapping = $this->channelSale('100');
        $line = $this->requested($mapping, $supplier)->lines->sole();
        $bill = $this->bill($supplier, [['kind' => 'goods', 'quantity' => 1, 'unit_price' => '60']]);
        app(SupplierBills::class)->divide($bill->items->sole(), [['line_id' => $line->id, 'quantity' => 1]], adminId: 1);
        app(SupplierBills::class)->approve($bill, adminId: 1);
        $money = app(SupplierAccounts::class)->moneyGiven($supplier, null, SupplierAccounts::TOP_UP, '50', 'SAR', '2026-11-20', 'T-1', adminId: 1);

        $answers = $this->atOnce('spend', array_map(static fn (int $no): array => ['money_id' => $money->id, 'invoice_id' => $bill->id, 'amount' => '30', 'reference' => 'U-' . $no], range(1, 5)));
        $this->assertSame(1, SupplierMoneyUse::query()->count(), implode(' ', $answers));
        $balance = app(SupplierAccounts::class)->balance($supplier->id, null, 'SAR');
        $this->assertSame(['30.00', '20.00'], [$balance->owed->toDisplay(), $balance->held->toDisplay()]);

        $answers = $this->atOnce('deliver', array_fill(0, 5, ['line_id' => $line->id, 'quantity' => '1', 'reference' => 'P-1']));
        $this->assertSame(1, DirectDelivery::query()->count(), implode(' ', $answers));
        $this->assertNothingOfItLiesInOurStock();
    }

    /** @param list<array<string, mixed>> $arguments @return list<string> */
    private function atOnce(string $operation, array $arguments): array
    {
        $reports = ConcurrentRunner::run('direct_supply.' . $operation, $arguments);
        $this->assertSame([], array_values(array_filter($reports, static fn (array $report): bool => !$report['ok'])));

        return array_map(static fn (array $report): string => (string) ($report['result'] ?? ''), $reports);
    }
}
