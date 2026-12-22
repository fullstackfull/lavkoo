<?php

namespace App\Services\Payments;

use App\Models\PaymentGatewayAccount;

/** Asks a gateway, server to server, what became of one of its transactions. One implementation per gateway. */
interface GatewayTransactionInquiry
{
    /** Whether this gateway can be asked at all with what the account holds. */
    public function canAsk(?PaymentGatewayAccount $account): bool;

    /** What became of the transaction the GATEWAY calls by this reference. */
    public function transaction(?PaymentGatewayAccount $account, string $reference): GatewayTransactionState;

    /**
     * What became of the transaction taken for OUR reference, which is the id of the payment. The state carries the gateway's own reference, so the
     * one who asked can tell whether it is the transaction they already hold.
     */
    public function transactionOfOurReference(?PaymentGatewayAccount $account, string $ourReference): GatewayTransactionState;
}
