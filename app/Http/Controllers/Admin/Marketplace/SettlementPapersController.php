<?php

namespace App\Http\Controllers\Admin\Marketplace;

use App\Http\Controllers\Admin\OperationalCosts\CsvDownload;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeMarketplaceToStaffCountries;
use App\Models\CommissionInvoice;
use App\Models\VendorSettlement;
use App\Services\AuditLogger;
use App\Services\Marketplace\BankFileOfSettlements;
use App\Services\Marketplace\CalendarOfSettlements;
use App\Services\Marketplace\CommissionInvoices;
use App\Services\Marketplace\SettlementDays;
use App\Traits\PdfGenerator;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What belongs to a settlement beside its money: the days it is drawn on, the file for the bank and the invoice of the commission. None of them pays anybody. */
class SettlementPapersController extends Controller
{
    use PdfGenerator;

    public function __construct(
        private readonly CalendarOfSettlements $calendar,
        private readonly BankFileOfSettlements $bankFile,
        private readonly CommissionInvoices $invoices,
    ) {
        $this->middleware(ScopeMarketplaceToStaffCountries::class);
    }

    /** Days of its own for one shop, or none, which sends it back to the days of the platform. */
    public function chooseDays(Request $request, int $sellerId): RedirectResponse
    {
        abort_unless($this->calendar->isOn(), 404);

        $chosen = $request->validate([
            'rhythm' => ['nullable', Rule::in(SettlementDays::RHYTHMS)],
            'weekday' => ['required_if:rhythm,' . SettlementDays::WEEKLY, 'integer', 'between:1,7'],
            'day_of_month' => ['required_if:rhythm,' . SettlementDays::MONTHLY, 'integer', 'between:1,' . SettlementDays::LAST_DAY],
        ]);

        $this->calendar->choose(sellerId: $sellerId, days: empty($chosen['rhythm']) ? null : new SettlementDays(
            rhythm: $chosen['rhythm'],
            weekday: (int) ($chosen['weekday'] ?? 1),
            dayOfMonth: (int) ($chosen['day_of_month'] ?? 1),
        ));
        app(AuditLogger::class)->record(action: 'settlement.days_chosen', subject: ['type' => 'seller', 'id' => $sellerId], after: $chosen);
        ToastMagic::success(translate('the_days_were_saved'));

        return back();
    }

    public function bankFile(Request $request, CsvDownload $download): StreamedResponse
    {
        abort_unless($this->bankFile->isOn(), 404);

        $currency = $request->validate(['currency' => ['required', 'string', 'max:8']])['currency'];
        $lines = $this->bankFile->linesOf($currency);
        abort_if($lines === [], 404);

        app(AuditLogger::class)->record(action: 'settlement.bank_file', context: ['currency' => $currency, 'references' => array_column($lines, 0)]);

        return $download->stream(
            filename: 'settlements-' . strtolower($currency) . '-' . now()->format('Y-m-d') . '.csv',
            headings: [
                translate('reference'), translate('holder_name'), translate('account_number') . ' / ' . translate('iban'),
                translate('bank_name'), translate('branch'), translate('amount'), translate('currency'),
            ],
            rows: $lines,
        );
    }

    public function writeInvoice(int $id): RedirectResponse
    {
        abort_unless($this->invoices->isOn(), 404);

        $settlement = VendorSettlement::query()->findOrFail($id);
        $invoice = $this->invoices->issue($settlement);
        $invoice === null
            ? ToastMagic::warning(translate($this->invoices->whyNone($settlement) ?? 'the_invoice_could_not_be_written_try_again'))
            : ToastMagic::success(translate('the_invoice_of_the_commission_is_written') . ': ' . $invoice->formatted);

        return back();
    }

    public function printInvoice(int $invoice): void
    {
        abort_unless($this->invoices->isOn(), 404);

        $invoice = CommissionInvoice::query()->findOrFail($invoice);
        $this->generatePdf(view: view('components.paper.commission-invoice', ['invoice' => $invoice]), filePrefix: 'commission_invoice_', filePostfix: $invoice->id);
    }
}
