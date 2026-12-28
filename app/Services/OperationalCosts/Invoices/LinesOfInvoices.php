<?php

namespace App\Services\OperationalCosts\Invoices;

use App\Models\OperationalCostInvoiceItem;
use App\Models\OperationalCostReconciliation;

/** How far the lines of several invoices have come, for a list of them: how many are in which state, and how many differences still wait for a person. */
final readonly class LinesOfInvoices
{
    /** The reconciliation lines a person has to decide about. */
    public const WAITING = [OperationalCostReconciliation::VARIANCE, OperationalCostReconciliation::UNMATCHED_INVOICE];

    /**
     * @param iterable<int> $invoiceIds
     * @return array<int, array{states: array<string, int>, waiting: int}>
     */
    public function of(iterable $invoiceIds): array
    {
        $ids = collect($invoiceIds)->all();
        $lines = array_fill_keys($ids, ['states' => [], 'waiting' => 0]);

        $states = OperationalCostInvoiceItem::whereIn('invoice_id', $ids)->groupBy('invoice_id', 'match_status')->orderBy('match_status')
            ->selectRaw('invoice_id, match_status, COUNT(*) as lines_count')->toBase()->get();
        foreach ($states as $row) {
            $lines[(int) $row->invoice_id]['states'][$row->match_status] = (int) $row->lines_count;
        }

        $waiting = OperationalCostReconciliation::whereIn('invoice_id', $ids)->whereIn('status', self::WAITING)->groupBy('invoice_id')
            ->selectRaw('invoice_id, COUNT(*) as lines_count')->toBase()->pluck('lines_count', 'invoice_id');
        foreach ($waiting as $invoiceId => $count) {
            $lines[(int) $invoiceId]['waiting'] = (int) $count;
        }

        return $lines;
    }
}
