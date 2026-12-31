<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use Illuminate\Http\Request;

/**
 * What is particular to one provider and nothing else. It chooses no account, settles no order, writes no table and reads no setting of the shop: the
 * engine hands it an account and an attempt and compares what it answers. Registered by tag `payments.connectors`.
 *
 * A method whose capability is not declared is not called. An answer that was cut off is `UNKNOWN`, never a failure and never a reason to start again.
 */
interface PaymentConnector
{
    public function describe(): GatewayDescription;

    /** The amount in the provider's unit. Throws where it has none for it. */
    public function amount(string $amount, string $currency): ExactAmount;

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer;

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer;

    /** Looks for what was made under our own reference, after an answer to `start` was lost. */
    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer;

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer;

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer;

    /** Is this delivery really from the provider, by the secret of this account and over the body as it came? */
    public function vouchesFor(AccountInUse $account, Request $notification): bool;

    /** Null for a delivery that is about no payment. */
    public function noticeOf(Request $notification): ?Notice;

    public function check(AccountInUse $account): ConnectionCheck;
}
