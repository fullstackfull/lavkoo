<?php

namespace App\Services\Payments\Fawry;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\TheSameAccount;

/**
 * Two ends of a payment that took no money, which Fawry keeps apart from each other and from giving money back. Whatever it answers to either, the state is
 * asked for afterwards and is the answer: a number may be paid in the moment it is cancelled.
 *
 * The engine has no call for this yet (docs/payments/fawrypay.md), so nothing reaches it.
 */
final class EndsWhatIsOpenAtFawry
{
    public function __construct(private readonly FawryClient $fawry, private readonly FawryConnector $connector)
    {
    }

    public function cancelUnpaid(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $number = (string) $attempt->providerReference;
        if ($number !== '' && TheSameAccount::differenceBetween(account: $account, attempt: $attempt) === null) {
            $this->fawry->cancelUnpaid(account: $account, number: $number, language: FawryCharge::language());
        }

        return $this->connector->read(account: $account, attempt: $attempt);
    }

    public function voidAuthorisation(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        if (TheSameAccount::differenceBetween(account: $account, attempt: $attempt) === null) {
            $this->fawry->voidAuthorisation(account: $account, reference: FawryReference::of(attemptId: $attempt->id));
        }

        return $this->connector->read(account: $account, attempt: $attempt);
    }
}
