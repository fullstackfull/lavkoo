<?php

namespace App\Services\Fulfillment\Exceptions;

use App\Services\Fulfillment\Support\ProviderAccount;

/**
 * The account an operation has to run under is not there, so nothing was sent. It is told apart from a carrier that is switched off, because
 * waiting does not cure it: no other account may be used in its place, and a person has to settle the shipment.
 */
class ProviderAccountMissingException extends ProviderUnavailableException
{
    /** Names the account as far as its record still can: the country it belonged to, and its number. */
    public static function of(ProviderAccount $account): self
    {
        return new self(translate('provider_account_missing') . ' (' . trim($account->country . ' #' . $account->id) . ')');
    }

    /**
     * One shipment travels under one account, and these lines were placed under several: there is no single one to send it on.
     *
     * @param list<int> $ids
     */
    public static function ofLinesThatDisagree(array $ids): self
    {
        return new self(translate('provider_account_lines_disagree') . ' (#' . implode(', #', $ids) . ')');
    }
}
