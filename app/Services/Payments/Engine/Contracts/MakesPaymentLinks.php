<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use DateTimeInterface;

/**
 * A connector that can make a link of the provider, to be paid by later, in place of a page. One attempt has the one or the other, never both. It is ended
 * as anything else that waits, by {@see EndsWhatWaits}.
 */
interface MakesPaymentLinks
{
    /** The same promises as {@see PaymentConnector::start()}. The link comes back in `shown`, with its end. */
    public function link(AccountInUse $account, Attempt $attempt, DateTimeInterface $endsAt, string $notifyAt): ProviderAnswer;
}
