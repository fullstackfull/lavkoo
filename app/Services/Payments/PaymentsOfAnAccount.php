<?php

namespace App\Services\Payments;

use App\Enums\MyFatoorah\AttemptStatus;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\MyFatoorahRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\MyFatoorah\RefundMoney;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the payments a gateway account took still need its credentials (D2-07).
 *
 * A payment needs them until it is settled, and after that for as long as its merchant can still have money of it. So it stops needing them only when
 * all of that has gone back to the customer, which MyFatoorah's own record of a refund says. Paymob's refunds are made in its dashboard and leave no
 * record of what was given back there, so a paid Paymob payment always counts: an account asked about too often costs the operator one more answer,
 * and one asked about too seldom costs a customer their refund.
 *
 * A payment may have several invoices at MyFatoorah, and every one of them is asked about. One that was given up here is not closed there: it can still
 * be paid, or was and nobody has said so yet. One whose money did not match has none recorded as given back. Both need the merchant that issued them.
 */
final class PaymentsOfAnAccount
{
    public function __construct(private readonly PaymentAccountBinding $binding)
    {
    }

    public function needItsCredentials(PaymentGatewayAccount $account): bool
    {
        if (!$account->exists || !Schema::hasTable((new PaymentRequest())->getTable())) {
            return false;
        }

        // The stamp is inside a JSON document, so the engine narrows the rows down by its text and the stamp itself decides.
        $candidates = PaymentRequest::query()
            ->where('additional_data', 'like', '%"' . PaymentAccountBinding::KEY . '"%"account_id"%' . (int) $account->id . '%')
            ->cursor();

        foreach ($candidates as $payment) {
            if ($this->binding->isStampedWith(payment: $payment, account: $account) && $this->needsThem(payment: $payment, account: $account)) {
                return true;
            }
        }

        return false;
    }

    private function needsThem(PaymentRequest $payment, PaymentGatewayAccount $account): bool
    {
        return !(bool) $payment->is_paid || !$this->hasNothingLeftAtItsMerchant(payment: $payment, account: $account);
    }

    private function hasNothingLeftAtItsMerchant(PaymentRequest $payment, PaymentGatewayAccount $account): bool
    {
        if ((string) $account->gateway !== GatewayConfigRepository::KEY || !Schema::hasTable((new MyFatoorahPaymentAttempt())->getTable())) {
            return false;
        }

        $issued = MyFatoorahPaymentAttempt::query()->where('payment_request_id', $payment->id)->get()->reject($this->gotNoInvoice(...));

        return $issued->isNotEmpty() && $issued->every($this->wasGivenBackWhole(...));
    }

    /** The merchant refused to issue one, or never did, so there is nothing the customer could have paid. */
    private function gotNoInvoice(MyFatoorahPaymentAttempt $attempt): bool
    {
        return $attempt->statusEnum() === AttemptStatus::Failed && blank($attempt->invoice_id) && blank($attempt->payment_url);
    }

    /** By refunds MyFatoorah has carried out: one that is still under its review has moved nothing. */
    private function wasGivenBackWhole(MyFatoorahPaymentAttempt $attempt): bool
    {
        return $attempt->statusEnum() === AttemptStatus::Paid && $attempt->captured_amount !== null && !RefundMoney::headroom(
            paid: $attempt->getRawOriginal('captured_amount'),
            alreadyAsked: (string) $attempt->refunds()->where('status', MyFatoorahRefund::STATUS_EXECUTED)->sum('amount'),
            currencyCode: $attempt->captured_currency ?? $attempt->expected_currency,
        )->isPositive();
    }
}
