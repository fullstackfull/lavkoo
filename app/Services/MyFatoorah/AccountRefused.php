<?php

namespace App\Services\MyFatoorah;

use App\Enums\MyFatoorah\AccountRefusal;

/**
 * The answer given instead of a connection when the company account a payment is stamped with cannot be used: which account, and why.
 *
 * It holds no secret and nothing of the payment, so it may be logged, stored on the attempt and shown to an operator. A customer is shown
 * none of it: whose merchant account is missing what is not theirs to read.
 */
final readonly class AccountRefused
{
    public function __construct(
        public AccountRefusal $reason,
        public int $accountId,
    ) {
    }

    public function code(): string
    {
        return $this->reason->value;
    }

    /** What is wrong and what puts it right, for a log line and for the attempt's own row, where every reason this integration writes is English. */
    public function sentence(): string
    {
        $account = 'Gateway account ' . $this->accountId;

        return match ($this->reason) {
            AccountRefusal::AccountGone => $account . ', which took this payment, no longer exists. Restore it; no other account is used.',
            AccountRefusal::NoApiKey => $account . ' holds no key. Enter its key; no other account is used.',
            AccountRefusal::AnotherGateway => $account . ' belongs to another gateway, so MyFatoorah is not asked about this payment.',
            AccountRefusal::HostNotListed => $account . ' has no host listed for its country and environment (myfatoorah.account_hosts).',
        };
    }

    /** The same reason in the operator's language, naming the account they have to put right. */
    public function forAnOperator(): string
    {
        return $this->reason->inTheOperatorsLanguage() . ' (#' . $this->accountId . ')';
    }
}
