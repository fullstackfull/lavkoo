<?php

namespace Tests\Feature\DirectSupply;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\OperationalCosts\CostState;
use App\Models\DirectOrder;
use App\Models\ExternalOrderMapping;
use App\Models\OperationalCostEntry;
use App\Models\Supplier;
use App\Models\SupplierBillShare;
use App\Models\SupplierClaim;
use App\Services\DirectSupply\ClosedBooks;
use App\Services\DirectSupply\DirectDeliveries;
use App\Services\DirectSupply\DirectOrders;
use App\Services\DirectSupply\SupplierAccounts;
use App\Services\DirectSupply\SupplierBills;
use App\Services\DirectSupply\SupplierClaims;
use Illuminate\Support\Facades\DB;

/** A bill for many orders, one that comes after the books were closed, a return the supplier has not credited, and money that is counted once. */
class WhatASupplierOwesUsBackTest extends DirectSupplyTestCase
{
    /** @return array{0: ExternalOrderMapping, 1: ExternalOrderMapping, 2: DirectOrder, 3: DirectOrder, 4: Supplier} two sales of November, 60 and 40 at the supplier */
    private function twoSales(): array
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        [$first, $second] = [$this->channelSale('100'), $this->channelSale('80', productId: 51)];

        return [$first, $second, $this->requested($first, $supplier, '60'), $this->requested($second, $supplier, '40'), $supplier];
    }

    private function delivered(DirectOrder $order): void
    {
        foreach ([DirectDeliveries::SHIPPED, DirectDeliveries::DELIVERED] as $kind) {
            app(DirectDeliveries::class)->tell($order->lines->sole(), $kind, '1', 'parcel', 'person', adminId: 1);
        }
    }

    public function test_a_bill_for_many_orders_after_the_books_are_closed_and_a_return_without_a_credit_note(): void
    {
        [$first, $second, $one, $two, $supplier] = $this->twoSales();
        $this->delivered($one);
        app(ClosedBooks::class)->close(null, '2026-11-30', adminId: 1);
        $closed = $this->rowsOfClosedDays();

        $bill = $this->bill($supplier, [
            ['quantity' => 1, 'unit_price' => 63, 'external_reference' => $one->supplier_order_number, 'sku' => 'SKU-50'],
            ['quantity' => 1, 'unit_price' => 40, 'external_reference' => $two->reference, 'sku' => 'SKU-51'],
            ['kind' => 'shipping', 'quantity' => 1, 'amount' => '10.01'],
        ]);
        $bills = app(SupplierBills::class);
        $this->assertSame(2, $bills->divideByReference($bill, adminId: 1), 'Both goods lines name their request.');
        $bills->divideByCost($bill->items()->where('cost_component', 'shipping')->sole(), [$one->lines->sole()->id, $two->lines->sole()->id], adminId: 1);
        $bills->approve($bill, adminId: 1);

        $this->assertSame($closed, $this->rowsOfClosedDays(), 'Not one figure of the closed days moved.');
        $later = OperationalCostEntry::query()->where('external_order_mapping_id', $first->id)->where('cost_component', 'supplier_cost')->where('is_effective', true)->whereDate('period_date', '>', '2026-11-30')->sole();
        $this->assertSame(['3.000000', CostState::Actual], [$later->amount, $later->state], 'What the closed days did not know is written into the open ones.');
        $this->assertSame(['10.010000', '6.006000', '4.004000'], [
            number_format((float) SupplierBillShare::query()->where('kind', 'shipping')->sum('amount'), 6, '.', ''),
            ...SupplierBillShare::query()->where('kind', 'shipping')->orderBy('direct_order_line_id')->pluck('amount')->all(),
        ]);
        foreach ($bill->items as $item) {
            $this->assertTrue($bills->notDivided($item)->isZero());
        }
        $this->assertSame(['30.99', 'final'], $this->marginOf($first));

        app(DirectDeliveries::class)->tell($one->lines->sole(), DirectDeliveries::RETURNED, '1', 'return-1', 'person', adminId: 1);
        $claim = SupplierClaim::query()->sole();
        $this->assertSame(['open', '63.000000', '1.000000'], [$claim->state, $claim->amount, $claim->quantity]);
        $balance = app(SupplierAccounts::class)->balance($supplier->id, null, 'SAR');
        $this->assertSame(['113.01', '63.00', '0.00'], [$balance->owed->toDisplay(), $balance->claimed->toDisplay(), $balance->held->toDisplay()], 'The claim stands beside what we owe and does not lower it.');
        $this->assertSame(1, DB::table('operational_cost_invoices')->count(), 'No credit note was made up.');
        $this->assertSame('3.000000', $later->fresh()->amount);

        $note = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 50]], 'CN-1', ['kind' => 'credit_note', 'corrects_invoice_id' => $bill->id]);
        $this->assertSame('-50.000000', $note->total);
        $bills->divide($note->items()->sole(), [['line_id' => $one->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->approve($note, adminId: 1);
        $this->assertSame('partly', $claim->fresh()->state);
        $this->assertSame('13.00', app(SupplierClaims::class)->left($claim->fresh())->toDisplay());
        $this->assertSame('63.01', app(SupplierAccounts::class)->balance($supplier->id, null, 'SAR')->owed->toDisplay());
        $this->assertSame($closed, $this->rowsOfClosedDays());

        $second = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 14]], 'CN-2', ['kind' => 'credit_note', 'corrects_invoice_id' => $bill->id]);
        $this->assertRefused('more_credited_than_billed', fn () => $bills->divide($second->items()->sole(), [['line_id' => $one->lines->sole()->id, 'quantity' => '1']], adminId: 1));
        app(SupplierClaims::class)->giveUp($claim->fresh(), 'They will not credit the rest', adminId: 1);
        $this->assertTrue(app(SupplierClaims::class)->left($claim->fresh())->isZero());
        $this->assertNothingOfItLiesInOurStock();
    }

    /** @return list<array<string, mixed>> */
    private function rowsOfClosedDays(): array
    {
        return DB::table('operational_cost_entries')->whereDate('period_date', '<=', '2026-11-30')->orderBy('id')->get(['id', 'amount', 'state', 'is_effective', 'base_amount', 'period_date'])->map(static fn ($row): array => (array) $row)->all();
    }

    public function test_the_parts_never_come_to_more_than_the_line_of_the_bill(): void
    {
        [, , $one, $two, $supplier] = $this->twoSales();
        $bills = app(SupplierBills::class);
        $item = $this->bill($supplier, [['quantity' => 2, 'amount' => 100]])->items()->sole();
        $bills->divide($item, [['line_id' => $one->lines->sole()->id, 'quantity' => '1', 'amount' => '60']], adminId: 1);

        $this->assertRefused('more_than_the_bill_says', fn () => $bills->divide($item, [['line_id' => $two->lines->sole()->id, 'quantity' => '1', 'amount' => '40.01']], adminId: 1));
        $this->assertSame('40.00', $bills->notDivided($item)->toDisplay(), 'A refused part leaves nothing behind.');
        $this->assertRefused('line_of_another_supplier', fn () => $bills->divide($this->bill($this->supplier('Another'), [['quantity' => 1, 'amount' => 5]])->items()->sole(), [['line_id' => $one->lines->sole()->id, 'quantity' => '1']], adminId: 1));
    }

    public function test_a_cancellation_of_the_customer_does_not_cancel_what_the_supplier_is_owed(): void
    {
        [$first, , $one, , $supplier] = $this->twoSales();
        $bills = app(SupplierBills::class);
        $bill = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 60]]);
        $bills->divide($bill->items()->sole(), [['line_id' => $one->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->approve($bill, adminId: 1);
        $first->forceFill(['status' => 'cancelled'])->save();
        $this->refresh($first);

        $this->assertSame('60.000000', $this->goods($first)->amount);
        $this->assertSame(['-60.00', 'final'], $this->marginOf($first));
        $orders = app(DirectOrders::class);
        $this->assertRefused('supplier_did_not_agree', fn () => $orders->callOff($one, [], 'The customer cancelled', supplierAgreed: false, adminId: 1));
        $orders->callOff($one, [], 'The customer cancelled', supplierAgreed: true, adminId: 1);
        $this->assertSame([DirectOrderState::CalledOff->value, null], [$one->fresh()->state, $one->fresh()->once_key]);
        $this->assertSame(['called_off', '60.000000', 'open'], array_values(SupplierClaim::query()->sole()->only(['reason', 'amount', 'state'])));
        $this->assertSame('60.000000', $this->goods($first)->amount, 'It is a cost until the supplier credits it.');

        $note = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 60]], 'CN-1', ['kind' => 'credit_note', 'corrects_invoice_id' => $bill->id]);
        $bills->divide($note->items()->sole(), [['line_id' => $one->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $bills->approve($note, adminId: 1);
        $this->assertSame(['0.000000', 'settled'], [$this->goods($first)->amount, SupplierClaim::query()->sole()->state]);
    }

    public function test_a_top_up_and_what_is_paid_out_of_it_are_counted_once(): void
    {
        [, , $one, , $supplier] = $this->twoSales();
        $accounts = app(SupplierAccounts::class);
        $given = null;
        foreach (range(1, 10) as $time) {
            $given = $accounts->moneyGiven($supplier, null, SupplierAccounts::TOP_UP, '500', 'SAR', '2026-11-01', 'TR-1', adminId: 1);
        }
        $this->assertRefused('reference_holds_another_amount', fn () => $accounts->moneyGiven($supplier, null, SupplierAccounts::TOP_UP, '501', 'SAR', '2026-11-01', 'TR-1', adminId: 1));
        $bills = app(SupplierBills::class);
        $bill = $this->bill($supplier, [['quantity' => 1, 'unit_price' => 60]]);
        $bills->divide($bill->items()->sole(), [['line_id' => $one->lines->sole()->id, 'quantity' => '1']], adminId: 1);
        $this->assertRefused('more_than_is_owed', fn () => $accounts->use($given, $bill, '60', '2026-11-21', 'U-1', adminId: 1));
        $bills->approve($bill, adminId: 1);
        foreach (range(1, 10) as $time) {
            $accounts->use($given, $bill, '45', '2026-11-21', 'U-1', adminId: 1);
        }

        $balance = $accounts->balance($supplier->id, null, 'SAR');
        $this->assertSame(['15.00', '455.00'], [$balance->owed->toDisplay(), $balance->held->toDisplay()]);
        $this->assertRefused('more_than_is_owed', fn () => $accounts->use($given, $bill, '16', '2026-11-22', 'U-2', adminId: 1));
        $this->assertRefused('more_than_they_hold', fn () => $accounts->moneyGiven($supplier, null, SupplierAccounts::GIVEN_BACK, '456', 'SAR', '2026-11-23', 'BACK-1', adminId: 1));
        $accounts->moneyGiven($supplier, null, SupplierAccounts::GIVEN_BACK, '455', 'SAR', '2026-11-23', 'BACK-1', adminId: 1);
        $this->assertSame('0.00', $accounts->balance($supplier->id, null, 'SAR')->held->toDisplay());
        $this->assertSame(0, OperationalCostEntry::query()->where('amount', 500)->count(), 'Money given to a supplier is no cost.');
    }

    public function test_one_transfer_told_as_a_top_up_and_as_a_payment_is_held_once(): void
    {
        $supplier = $this->supplier();
        $accounts = app(SupplierAccounts::class);
        $accounts->moneyGiven($supplier, null, SupplierAccounts::TOP_UP, '500', 'SAR', '2026-11-01', 'TR-1', adminId: 1);

        foreach ([SupplierAccounts::PAYMENT, SupplierAccounts::PREPAYMENT] as $kind) {
            $this->assertRefused('transfer_is_kept_as_another_kind', fn () => $accounts->moneyGiven($supplier, null, $kind, '500', 'SAR', '2026-11-01', 'TR-1', adminId: 1));
        }
        $accounts->moneyGiven($supplier, null, SupplierAccounts::GIVEN_BACK, '100', 'SAR', '2026-11-02', 'TR-1', adminId: 1);
        $this->assertSame('400.00', $accounts->balance($supplier->id, null, 'SAR')->held->toDisplay());
    }

    public function test_nine_thousandths_of_a_dinar_are_a_difference(): void
    {
        $supplier = $this->supplier();
        $bill = static fn (string $total, string $amount, string $number): array => [
            'supplier_id' => $supplier->id, 'invoice_number' => $number, 'invoice_date' => '2026-11-20', 'currency' => 'KWD', 'total' => $total, 'item' => ['kind' => 'goods', 'quantity' => 1, 'unit_price' => '10', 'amount' => $amount],
        ];
        $receive = static fn (array $told) => app(SupplierBills::class)->receive($told, [$told['item']], adminId: 1);

        $this->assertRefused('bill_does_not_add_up', fn () => $receive($bill('10.009', '10', 'K-1')));
        $this->assertRefused('bill_line_does_not_add_up', fn () => $receive($bill('10.009', '10.009', 'K-2')));
        $this->assertSame('10.000000', $receive($bill('10.001', '10', 'K-3'))->invoice->total);
    }

    public function test_one_company_never_sees_what_another_owes_or_holds(): void
    {
        $supplier = $this->supplier();
        $accounts = app(SupplierAccounts::class);
        $ofOne = $accounts->moneyGiven($supplier, 1, SupplierAccounts::TOP_UP, '100', 'SAR', '2026-11-01', 'TR-1', adminId: 1);
        $accounts->moneyGiven($supplier, 2, SupplierAccounts::TOP_UP, '30', 'SAR', '2026-11-01', 'TR-1', adminId: 1);

        $this->assertSame(['100.00', '30.00', '0.00'], array_map(static fn (?int $company): string => $accounts->balance($supplier->id, $company, 'SAR')->held->toDisplay(), [1, 2, null]));
        $bill = $this->bill($supplier, [['quantity' => 1, 'amount' => 20]], with: ['legal_entity_id' => 2]);
        app(SupplierBills::class)->approve($bill, adminId: 1);
        $this->assertRefused('money_of_another_account', fn () => $accounts->use($ofOne, $bill, '20', '2026-11-21', 'U-1', adminId: 1));
    }
}
