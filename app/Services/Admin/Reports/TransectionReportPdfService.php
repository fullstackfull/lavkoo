<?php

namespace App\Services\Admin\Reports;

/**
 * The totals a transaction-report DOCUMENT prints, each one the total of the column the SCREEN it summarises shows.
 *
 * This class used to work every figure out a second time, and so did ~120 inline lines of
 * `Vendor/TransactionReportController::order_transaction_summary_pdf()`: three copies of one set of rules, which had drifted.
 * Measured before they were collapsed, over the same transactions: the documents left the referral discount in the discounted
 * amount the screen takes it out of; this one added `deliveryman_charge` for every order with no condition at all, including a
 * parcel no deliveryman carried; its `total_referral_discount` was initialised and then never added to, so the row printed
 * 0.00 whatever the orders held; neither copy had the `seller_is` clauses the screen's coupon predicates have; and both still
 * applied two terms that {@see TransactionReportService::getVendorNetIncome()} has commented out, so a vendor's net income in
 * the document was not the one on their screen.
 *
 * So there is one owner of the figures -- the rows {@see TransactionReportService::getOrderTransactionListFormatedData()}
 * builds -- and this class totals them. A row of the document named after a column of the screen IS that column's total.
 *
 * ONE DELIBERATE EXCEPTION, pinned by
 * {@see \Tests\Feature\Reports\ASummaryOfTheTransactionReportTotalsItsOwnColumnsTest}: `total_order_amount` nets the two order
 * EDIT columns into the order's own money, because the screen shows the three side by side and the document has one row for
 * them.
 */
class TransectionReportPdfService
{
    /** Each money row of the document, and the column of the screen it totals. */
    private const COLUMN_TOTALLED_BY = [
        'total_ordered_product_price' => 'total_product_amount',
        'total_product_discount' => 'product_discount',
        'total_coupon_discount' => 'coupon_discount',
        'total_referral_discount' => 'referral_discount',
        'total_discounted_amount' => 'discounted_amount',
        'total_tax' => 'tax',
        'total_delivery_charge' => 'shipping_charge',
        'total_admin_discount' => 'admin_discount',
        'total_seller_discount' => 'vendor_discount',
        'total_admin_commission' => 'admin_commission',
        'total_admin_net_income' => 'admin_net_income',
        'total_seller_net_income' => 'vendor_net_income',
        'total_deliveryman_incentive' => 'deliveryman_incentive',
    ];

    private object|array $transactions;

    private TransactionReportService $reportService;

    private array $totals;

    public function __construct($transactions, ?TransactionReportService $reportService = null)
    {
        $this->transactions = $transactions;
        $this->reportService = $reportService ?? app(TransactionReportService::class);
        $this->initializeTotals();
    }

    private function initializeTotals(): void
    {
        $this->totals = array_fill_keys([...array_keys(self::COLUMN_TOTALLED_BY), 'total_order_amount'], 0);
    }

    public function calculateTotals(): array
    {
        $this->initializeTotals();

        foreach ($this->reportService->getOrderTransactionListFormatedData($this->transactions) as $row) {
            foreach (self::COLUMN_TOTALLED_BY as $total => $column) {
                $this->totals[$total] += (float) ($row[$column] ?? 0);
            }

            $this->totals['total_order_amount'] += $this->orderAmountOf($row);
        }

        return $this->totals;
    }

    /** The order's own money and what a later edit added to or took off it, which the screen shows as three columns. */
    private function orderAmountOf(array $row): float
    {
        return (float) ($row['order_amount'] ?? 0)
            + (float) ($row['edit_due_amount'] ?? 0)
            - (float) ($row['edit_return_amount'] ?? 0);
    }
}
