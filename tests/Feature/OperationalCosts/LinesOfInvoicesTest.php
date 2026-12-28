<?php

namespace Tests\Feature\OperationalCosts;

use App\Models\OperationalCostInvoice;
use App\Models\OperationalCostInvoiceItem;
use App\Models\OperationalCostReconciliation;
use App\Services\OperationalCosts\Invoices\LinesOfInvoices;
use Tests\Feature\SalesChannels\AdminSalesChannelsTestCase;

/** The list of invoices says of each how far its lines have come and how many differences wait for a person; one invoice's lines are never counted for another. */
class LinesOfInvoicesTest extends AdminSalesChannelsTestCase
{
    private function invoice(string $number): OperationalCostInvoice
    {
        return OperationalCostInvoice::create([
            'kind' => 'service', 'party_type' => 'fulfillment_provider', 'provider_code' => 'torod_point', 'party_name' => 'Test warehouse', 'invoice_number' => $number,
            'invoice_date' => '2026-11-10', 'currency' => 'SAR', 'total' => '10', 'status' => OperationalCostInvoice::STATUS_DRAFT, 'source' => 'manual',
        ]);
    }

    public function test_the_lines_of_each_invoice_are_counted_by_state_and_only_open_differences_wait(): void
    {
        [$read, $untouched] = [$this->invoice('Test 1'), $this->invoice('Test 2')];
        foreach ([OperationalCostInvoiceItem::MATCHED, OperationalCostInvoiceItem::MATCHED, OperationalCostInvoiceItem::UNMATCHED] as $row => $state) {
            OperationalCostInvoiceItem::create(['invoice_id' => $read->id, 'line_no' => $row + 1, 'dedupe_key' => $read->id . ':' . $row, 'cost_component' => 'shipping', 'match_status' => $state, 'currency' => 'SAR', 'amount' => '5']);
        }
        foreach ([OperationalCostReconciliation::MATCHED, OperationalCostReconciliation::VARIANCE, OperationalCostReconciliation::UNMATCHED_INVOICE, OperationalCostReconciliation::RESOLVED] as $status) {
            OperationalCostReconciliation::create(['invoice_id' => $read->id, 'status' => $status, 'currency' => 'SAR']);
        }

        $lines = (new LinesOfInvoices())->of([$read->id, $untouched->id]);

        $this->assertSame(['states' => ['matched' => 2, 'unmatched' => 1], 'waiting' => 2], $lines[$read->id]);
        $this->assertSame(['states' => [], 'waiting' => 0], $lines[$untouched->id]);
    }
}
