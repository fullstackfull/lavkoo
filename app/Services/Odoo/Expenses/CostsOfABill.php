<?php

namespace App\Services\Odoo\Expenses;

use App\Enums\Expenses\SendingState;
use App\Models\OdooPosting;
use App\Models\OperationalCostEntry;
use App\Models\OperationalCostInvoiceItem;
use App\Models\ShopExpense;
use App\Services\Accounting\Odoo\OdooPostingKey;
use Illuminate\Support\Facades\Schema;

/**
 * A bill may stand here twice: among the cost invoices, whose costs are told to Odoo as draft entries, and among the expenses, which are told as the bill itself.
 * One of the two reaches the books. The first one told stays, and the other is not told beside it.
 */
final class CostsOfABill
{
    /** What is in the books, may be there, or is on its way. */
    private const TOLD_AS_ENTRIES = [OdooPosting::PENDING, OdooPosting::MAY_HAVE_POSTED, OdooPosting::POSTED, OdooPosting::NEEDS_REVIEW];

    public function areToldAsEntries(ShopExpense $expense): bool
    {
        if ($expense->cost_invoice_id === null || !Schema::hasTable('odoo_posting_queue')) {
            return false;
        }
        $items = OperationalCostInvoiceItem::query()->where('invoice_id', $expense->cost_invoice_id)->select('id');
        $costs = OperationalCostEntry::query()->withoutGlobalScopes()->whereIn('invoice_item_id', $items)->select('id');

        return OdooPosting::query()->withoutGlobalScopes()->where('source_type', OdooPostingKey::SOURCE_COST_ENTRY)->whereIn('source_id', $costs)->whereIn('state', self::TOLD_AS_ENTRIES)->exists();
    }

    public function isToldAsABill(OperationalCostEntry $entry): bool
    {
        if ($entry->invoice_item_id === null || !Schema::hasTable('shop_expenses')) {
            return false;
        }
        $invoiceId = OperationalCostInvoiceItem::query()->whereKey($entry->invoice_item_id)->value('invoice_id');
        $told = array_filter(SendingState::cases(), static fn (SendingState $state): bool => $state->mayStandInOdoo());

        return $invoiceId !== null
            && ShopExpense::query()->withoutGlobalScopes()->where('cost_invoice_id', $invoiceId)->whereIn('sending_state', array_column($told, 'value'))->exists();
    }
}
