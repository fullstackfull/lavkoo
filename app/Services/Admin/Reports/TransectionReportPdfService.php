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
 *
 * AND IN WHICH CURRENCY. The screen prints every row in the money its own order was sold in (D1-06); this class added them all
 * into one scalar per column and the view printed that in the panel's own currency, so on a six-market platform the document's
 * own totals were riyals plus dinars, multiplied by one further rate. {@see totalsInBlocks()} is the answer and
 * {@see HowATotalOverManyCurrenciesIsPrinted} is the decision: the same labelled totals once per currency, shipped off.
 * `calculateTotals()` is unchanged and is what the default reading still prints.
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
        $this->totals = self::noTotalsYet();
    }

    public function calculateTotals(): array
    {
        $this->initializeTotals();

        foreach ($this->reportService->getOrderTransactionListFormatedData($this->transactions) as $row) {
            $this->addRowTo($this->totals, $row);
        }

        return $this->totals;
    }

    /**
     * The same labelled totals, once per currency the period's orders were sold in -- or once in all, as today.
     *
     * The decision is {@see HowATotalOverManyCurrenciesIsPrinted}: the screen this document summarises prints every row in the money
     * its own order was sold in, and the document added riyals to dinars and printed the sum in the panel's own currency. **On the
     * default reading this returns exactly one block whose currency is null**, which the view renders through `orderMoney()` with a
     * null currency -- byte for byte the expression the document has always used. So the document does not move until the setting does.
     *
     * Each block carries the currency as a pseudo-order (`currency_code` and `currency_rate`), which is what
     * {@see \App\Services\Storefront\StorefrontCurrency::withinOrderCurrency()} reads. The caption and the figures of a block are
     * therefore read through ONE call path and cannot name different money: a block whose recorded pair the platform will not honour
     * renders in the panel's currency AND is captioned in it. That is the invariant, not a coincidence of the view.
     *
     * The grouping key upper-cases and trims the code because the renderer does, so 'sar' and 'SAR' are one block and not two
     * identically printed ones. The RATE is keyed as recorded: a currency recorded at a rate the platform will not honour is a
     * different state from the same currency at rate 1, and the two print differently, so they are two blocks and say so.
     *
     * @return array<int, array{currency_code: ?string, currency_rate: float|int|string|null, totals: array<string, float|int>}>
     */
    public function totalsInBlocks(): array
    {
        if (!app(HowATotalOverManyCurrenciesIsPrinted::class)->aBlockPerCurrency()) {
            return [['currency_code' => null, 'currency_rate' => null, 'totals' => $this->calculateTotals()]];
        }

        $blocks = [];

        foreach ($this->reportService->getOrderTransactionListFormatedData($this->transactions) as $row) {
            $key = $this->blockKeyOf($row);
            $blocks[$key] ??= [
                'currency_code' => $this->recordedCodeOf($row),
                'currency_rate' => $row['currency_rate'] ?? null,
                'totals' => self::noTotalsYet(),
            ];

            $this->addRowTo($blocks[$key]['totals'], $row);
        }

        ksort($blocks);

        return array_values($blocks) ?: [['currency_code' => null, 'currency_rate' => null, 'totals' => self::noTotalsYet()]];
    }

    /** One row's figures added to one set of totals: the thirteen columns the screen shows, and the netted order amount. */
    private function addRowTo(array &$totals, array $row): void
    {
        foreach (self::COLUMN_TOTALLED_BY as $total => $column) {
            $totals[$total] += (float) ($row[$column] ?? 0);
        }

        $totals['total_order_amount'] += $this->orderAmountOf($row);
    }

    /**
     * Which block a row belongs in, and the order the blocks print in.
     *
     * The leading band puts every recorded currency first, in code order, and the rows that record none last -- a reader meets the
     * money the platform could name before the money it could not. The whole key is a string so `ksort()` orders it the same way on
     * every engine and every PHP build; nothing here is sorted by the database.
     */
    private function blockKeyOf(array $row): string
    {
        $code = $this->recordedCodeOf($row);
        $rate = $row['currency_rate'] ?? null;

        return $code === null
            ? '2|'
            : '1|' . $code . '|' . (is_numeric($rate) ? (string) (float) $rate : '');
    }

    /** The currency code a row records, upper-cased and trimmed as the renderer reads it, or null where it records none. */
    private function recordedCodeOf(array $row): ?string
    {
        $code = $row['currency_code'] ?? null;

        return is_string($code) && trim($code) !== '' ? strtoupper(trim($code)) : null;
    }

    /** @return array<string, float|int> */
    private static function noTotalsYet(): array
    {
        return array_fill_keys([...array_keys(self::COLUMN_TOTALLED_BY), 'total_order_amount'], 0);
    }

    /** The order's own money and what a later edit added to or took off it, which the screen shows as three columns. */
    private function orderAmountOf(array $row): float
    {
        return (float) ($row['order_amount'] ?? 0)
            + (float) ($row['edit_due_amount'] ?? 0)
            - (float) ($row['edit_return_amount'] ?? 0);
    }
}
