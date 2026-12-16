<?php

namespace App\Services;

use App\Services\Storefront\RefundOrderMoney;
use App\Services\Storefront\RefundPayout;

class RefundTransactionService
{
    /**
     * `amount` is the refund in the amounts the order is stored in, as it has always been: the seller's earnings, the reports and the exports read it and
     * it is not touched. Beside it the row records what the order was sold in and by whom, the merchant account the original payment was taken through,
     * and — while the refund payout switch is on — the share of that payment this refund gives back, in the currency it was taken in.
     */
    public function getData(object $request, object $refund, object $order): array
    {
        $payout = app(RefundPayout::class)->forRefund(order: $order, refund: $refund);

        return [
            'order_id' => $refund['order_id'],
            'payment_for' => 'Refund Request',
            'payer_id' => $order['seller_id'],
            'payment_receiver_id' => $refund['customer_id'],
            'paid_by' => $order['seller_is'],
            'paid_to' => 'customer',
            'payment_method' => $request['payment_method'],
            'payment_status' => $request['payment_method'] != null ? 'paid' : 'unpaid',
            'amount' => $refund['amount'],
            'transaction_type' => 'Refund',
            'order_details_id' => $refund['order_details_id'],
            'refund_id' => $refund['id'],
        ] + app(RefundOrderMoney::class)->of(order: $order, table: 'refund_transactions')
            + ($payout === null ? [] : app(RefundPayout::class)->recordOn(table: 'refund_transactions', payout: $payout));
    }

    /**
     * The figures the refund summary prints, named as its own document reads them.
     *
     * It used to answer `total_amount` and no period at all, while the document read `duration`, `total_expense`, `free_delivery` and
     * `coupon_discount` -- it is an unadapted copy of the EXPENSE summary, and those three money rows are an expense report's and have no
     * refund counterpart. The keys are the document's now, and `EveryDocumentIsPrintedFromItsOwnFiguresTest` holds every document of the
     * panel to that: a figure a template prints must be a figure something hands it.
     */
    public function getPDFData(
        string $companyPhone,
        string $companyEmail,
        string $companyName,
        string $companyWebLogo,
        string $duration,
        object $refundTransactions,
    ): array {
        $totalRefund = 0;
        foreach ($refundTransactions as $transaction) {
            $totalRefund += $transaction['amount'];
        }

        return [
            'total_refund' => $totalRefund,
            'duration' => $duration,
            'company_phone' => $companyPhone,
            'company_email' => $companyEmail,
            'company_name' => $companyName,
            'company_web_logo' => $companyWebLogo,
        ];
    }
}
