<?php

namespace Tests\Feature\DirectSupply;

use App\Services\DirectSupply\DirectCollections;
use App\Services\DirectSupply\SheetOfABill;
use App\Services\DirectSupply\SupplierAccounts;
use App\Services\DirectSupply\SupplierBills;

/** The money of the customer and the money of the supplier are two accounts, and a sheet is read by its words or not at all. */
class WhatWasCollectedStaysApartTest extends DirectSupplyTestCase
{
    public function test_what_a_courier_collected_lowers_nothing_we_owe_and_is_handed_over_once(): void
    {
        $supplier = $this->supplier();
        $this->agreement($supplier);
        $order = $this->requested($this->channelSale('100'), $supplier);
        $bill = $this->bill($supplier, [['kind' => 'goods', 'quantity' => 1, 'unit_price' => '60.125']]);
        app(SupplierBills::class)->divide($bill->items->sole(), [['line_id' => $order->lines->sole()->id, 'quantity' => 1]], adminId: 1);
        app(SupplierBills::class)->approve($bill, adminId: 1);

        $collections = app(DirectCollections::class);
        $tell = static fn (string $kind, string $amount, string $reference) => $collections->tell($order, $kind, 'courier', $amount, 'SAR', '2026-11-21', $reference, adminId: 1);
        for ($again = 0; $again < 10; $again++) {
            $tell('collected', '100.125', 'C-1');
        }
        $this->assertSame('100.125000', $collections->notHandedOver($order, 'SAR', 'courier')->toStorage());
        $this->assertRefused('more_than_was_collected', fn () => $tell('handed_over', '100.126', 'H-1'));
        $this->assertRefused('reference_holds_another_amount', fn () => $tell('collected', '99', 'C-1'));
        $tell('handed_over', '100.125', 'H-1');
        $tell('handed_over', '100.125', 'H-1');
        $this->assertTrue($collections->notHandedOver($order, 'SAR', 'courier')->isZero());
        $this->assertSame('60.125000', app(SupplierAccounts::class)->balance($supplier->id, null, 'SAR')->owed->toStorage());
    }

    public function test_a_sheet_is_read_by_the_names_of_its_columns_and_a_strange_figure_is_named_by_its_line(): void
    {
        $sheet = new SheetOfABill();
        $read = $sheet->read("\u{FEFF}Price,Qty,SKU,Order,Description\n1.125,3,A-1,DO-1,\"Tablets, 20 \"\"mg\"\"\"\n\n2,1,B-2,DO-2,\n");
        $this->assertSame([], $read['errors']);
        $this->assertSame(['DO-1', 'A-1', 'Tablets, 20 "mg"', 'goods', '3', '1.125', null], array_slice(array_values($read['items'][0]), 0, 7));
        $this->assertCount(2, $read['items']);

        $this->assertSame([['line' => 2, 'code' => 'not_a_figure'], ['line' => 3, 'code' => 'kind_unknown'], ['line' => 4, 'code' => 'no_amount']], $sheet->read("kind;amount\ngoods;1,50\ngift;5\ngoods;\n")['errors']);
        $this->assertSame('names_missing', $sheet->read("a;b\n1;2\n")['errors'][0]['code']);
        $this->assertSame('not_utf8', $sheet->read("sku;amount\n\xC7;5\n")['errors'][0]['code']);
        $this->assertSame('too_many_lines', last($sheet->read("amount\n" . str_repeat("1\n", 501))['errors'])['code']);
    }
}
