<?php

namespace App\Http\Controllers\Vendor\Marketplace;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\CommissionInvoices;
use App\Traits\PdfGenerator;

/** The invoices of the platform for its commission, as the shop they are written to reads them. */
class CommissionInvoiceController extends Controller
{
    use PdfGenerator;

    public function __construct(private readonly CommissionInvoices $invoices)
    {
    }

    public function show(int $invoice): void
    {
        $paper = $this->invoices->ofShop(sellerId: auth('seller')->id())->firstWhere('id', $invoice);
        abort_if($paper === null, 404);

        $this->generatePdf(view: view('components.paper.commission-invoice', ['invoice' => $paper]), filePrefix: 'commission_invoice_', filePostfix: $paper->id);
    }
}
