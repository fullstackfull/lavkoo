<?php

namespace App\Http\Controllers\Admin\Report;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\RefundTransactionRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Report;
use App\Enums\PagedList;
use App\Exports\RefundTransactionReportExport;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Services\Refund\WhatFlowedBack;
use App\Services\RefundTransactionService;
use App\Traits\PdfGenerator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\View as PdfView;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RefundTransactionController extends BaseController
{
    use PdfGenerator;

    public function __construct(
        private readonly RefundTransactionRepositoryInterface $refundTransactionRepo,
        private readonly RefundTransactionService             $refundTransactionService,
        private readonly BusinessSettingRepositoryInterface   $businessSettingRepo,
        private readonly WhatFlowedBack                       $whatFlowedBack,
    )
    {

        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $searchValue = $request['searchValue'];
        $paymentMethod = $request['payment_method'];
        $refundTransactions = $this->getRefundTransactionData($request);
        $flowedBack = $this->whatFlowedBack->of(
            searchValue: requestString('searchValue') ?: null,
            paymentMethod: in_array($paymentMethod, [null, '', 'all'], true) ? null : (string) $paymentMethod,
        );

        return view('admin-views.refund-transaction.list', compact('searchValue', 'paymentMethod', 'refundTransactions', 'flowedBack'));
    }

    public function exportRefundTransaction(Request $request): BinaryFileResponse
    {
        $transactions = $this->getRefundTransactionData($request);
        $data = [
            'searchValue' => $request['searchValue'],
            'paymentMethod' => $request['payment_method'],
            'transactions' => $transactions,
        ];
        return Excel::download(new RefundTransactionReportExport($data), Report::REFUND_TRANSACTION_REPORT_LIST);
    }

    public function getRefundTransactionPDF(Request $request): void
    {
        $companyPhone = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'company_phone'])?->value ?? '';
        $companyEmail = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'company_email'])?->value ?? '';
        $companyName = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'company_name'])?->value ?? '';
        $companyWebLogo = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'company_web_logo'])?->value ?? '';
        // Every refund the screen's search and payment method answer, and not the page of them the screen is on: the paper prints their sum.
        $refundTransactions = $this->getRefundTransactionData($request, dataLimit: 'all');
        // `compact('data')`, with a string, as both expense summaries do it: `compact()` takes an array of NAMES, and this line used to
        // hand it the array of DATA, which returns an empty array and one warning per value -- so the document was handed nothing at all.
        // The file was named with `data('Y')`, a function PHP does not have, and arguments are evaluated before the call, so this route
        // was `Call to undefined function data()` on every request and the handover below was never reached.
        $data = $this->refundTransactionService->getPDFData(
            companyPhone: $companyPhone,
            companyEmail: $companyEmail,
            companyName: $companyName,
            companyWebLogo: $companyWebLogo,
            duration: $this->refundTransactionService->periodOf(refundTransactions: $refundTransactions),
            refundTransactions: $refundTransactions,
        );
        $mpdfView = PdfView::make('admin-views.refund-transaction.refund_transaction_summary_report_pdf', compact('data'));
        $this->generatePdf(view: $mpdfView, filePrefix: 'refund_transaction_summary_report_', filePostfix: date('Y'));
    }

    protected function getRefundTransactionData($request, int|string|null $dataLimit = null): Collection|LengthAwarePaginator
    {
        return $this->refundTransactionRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['payment_method' => $request['payment_method'] == 'all' ? null : $request['payment_method']],
            relations: ['order.seller.shop', 'orderDetails.product'],
            dataLimit: $dataLimit ?? PagedList::sizeOrTheShopsDefault(),
        );
    }


}
