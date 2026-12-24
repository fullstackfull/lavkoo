<?php

namespace App\Services;

use App\Enums\LedgerActor;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Customer\WalletPosting;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\RefundPayout;

class RefundStatusService
{
    /** What a wallet credit of a refund is referenced by, with the refund's own id after it (RF-02). */
    public const REFUND_REFERENCE_PREFIX = 'refund_request_';

    public function __construct(private readonly RefundPayout $payout)
    {
    }

    /**
     * @param object $request
     * @param object $refund
     * @param string $changeBy
     * @return array
     */
    public function getRefundStatusData(object $request, object $refund, string $changeBy):array
    {
        return [
            'refund_request_id' => $refund['id'],
            'change_by' => $changeBy,
            'change_by_id' => $changeBy === 'seller' ? auth('seller')->id() : 1,
            'status' => $request['refund_status'],
            'message' => $request['approved_note'] ?? $request['rejected_note'] ?? null,
            'approved_note' => $request['approved_note'] ?? null,
            'rejected_note' => $request['rejected_note'] ?? null,
        ];
    }

   /**
    * @param object|array<string, mixed>|null $order the order being refunded, which says what its buyer actually paid and in which currency
    */
   public function getRefundStatusProcessData(object $request, object $orderDetails, object $refund, string|float|int $loyaltyPoint, object|array|null $order = null): array
{
    $refundStatuses = [];

    $baseStatus = [
        'refund_request_id' => $refund['id'],
        'change_by' => 'admin',
        'change_by_id' => auth('admin')->id(),
    ];

    $refundData = [];

    if ($request['refund_status'] == 'pending') {
        $orderDetails['refund_request'] = 1;
        $refundStatuses[] = [
            ...$baseStatus,
            'status' => 'pending'
        ];
    }elseif ($request['refund_status'] == 'approved') {
        $orderDetails['refund_request'] = 2;
        $refundData['approved_note'] = $request['approved_note'];
        $refundStatuses[] = [
            ...$baseStatus,
            'status' => 'approved',
            'message' => $request['approved_note']
        ];
    }

    elseif ($request['refund_status'] == 'rejected') {
        $orderDetails['refund_request'] = 3;
        $refundData['rejected_note'] = $request['rejected_note'];
        $refundStatuses[] = [
            ...$baseStatus,
            'status' => 'rejected',
            'message' => $request['rejected_note']
        ];
    }elseif ($request['refund_status'] == 'refunded') {
        $refundStatuses[] = [
            ...$baseStatus,
            'status' => 'approved',
            'message' => $request['approved_note'] ?? 'Auto approved before refund'
        ];
        $refundStatuses[] = [
            ...$baseStatus,
            'status' => 'refunded',
            'message' => $request['payment_info']
        ];

        $orderDetails['refund_request'] = 4;
        $refundData['payment_info'] = $request['payment_info'];

        // RF-02: the credit names the refund it pays. It used to carry the literal `order_refund`, which is also its transaction type, so
        // nothing in the ledger said which refund a credit belonged to and two credits for one refund were indistinguishable from two
        // refunds. The reconciliation looks for a repeated reference, so naming the refund is what lets it see one paid twice at all.
        $walletAddRefund = getWebConfig(name: 'wallet_add_refund');
        if ($walletAddRefund == 1 && $request['payment_method'] == 'customer_wallet') {
            CustomerWalletWriter::write(
                customerId: $refund['customer_id'],
                posting: $this->whatTheRefundGivesBack(order: $order, refund: $refund),
                origin: LedgerOrigin::refund(id: $refund['id'], by: LedgerActor::Admin),
            );
        }
    }

    $refundData['status'] = $request['refund_status'];
    $refundData['change_by'] = 'admin';

    return [
        'refund' => $refundData,
        'orderDetails' => $orderDetails,
        'refundStatus' => $refundStatuses,
    ];
}

    /**
     * The money the buyer gets back.
     *
     * The refund request's stored amount is read back at the rate of the day the refund is paid out, whatever rate the sale was made at: a purchase of
     * 375 at 3.75 gives back 300 once the rate stands at 3.00. While the switch of App\Services\Storefront\RefundPayout is on, and the payment was
     * taken in the platform's own currency, the buyer is given back their share of what they actually paid instead: money in that currency, which the
     * writer converts once. In every other case — the switch off, a cash-on-delivery order, a payment in another currency, a database that has not run
     * the migrations — it is the stored amount, and how a stored figure reaches the wallet is one question for every path that holds one.
     *
     * @param object|array<string, mixed>|null $order
     */
    private function whatTheRefundGivesBack(object|array|null $order, object $refund): WalletPosting
    {
        $reference = self::REFUND_REFERENCE_PREFIX . $refund['id'];
        $payout = $this->payout->forRefund(order: $order, refund: $refund);
        $paid = $payout === null ? null : $this->payout->walletCredit($payout);

        if ($paid !== null) {
            return WalletPosting::of(transactionType: 'order_refund', amount: (float) $paid, reference: $reference);
        }

        return HowAStoredFigureReachesTheWallet::posting(
            path: HowAStoredFigureReachesTheWallet::REFUND_DESK,
            transactionType: 'order_refund',
            storedFigure: (float) $refund['amount'],
            reference: $reference,
        );
    }
}
