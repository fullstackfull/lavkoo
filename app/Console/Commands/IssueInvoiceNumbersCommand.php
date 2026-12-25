<?php

namespace App\Console\Commands;

use App\Services\Refund\CreditNotes;
use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Console\Command;

/**
 * Gives a number of its company's series to every sale that is due one and has none (GCC-13, D1-03): the invoice nobody has opened is issued too.
 *
 * It does nothing while `gcc.invoice.series.enabled` is off, which is how it ships, and it is on the schedule only while that is on. It changes no order.
 */
class IssueInvoiceNumbersCommand extends Command
{
    protected $signature = 'gcc:invoice-numbers:issue';

    protected $description = 'Number the invoices of paid or delivered orders that have no number yet, each in the series of the company that sold';

    public function handle(InvoiceNumberAllocator $invoices, CreditNotes $creditNotes): int
    {
        if (!config('gcc.invoice.series.enabled')) {
            $this->warn('Invoice numbers are switched off (GCC_INVOICE_SERIES_ENABLED). Nothing was written.');

            return self::SUCCESS;
        }

        $numbered = $invoices->allocateWhatIsDue();

        // Money that was given back before the invoice had its number could not be noted then.
        array_map($creditNotes->afterMoneyWasGivenBack(...), $numbered);

        $this->line(sprintf('Numbered %d invoice(s).', count($numbered)));

        return self::SUCCESS;
    }
}
