<?php

namespace App\Services\SalesChannels\Support;

use App\Models\LegalEntity;
use App\Models\SalesChannelAccount;
use App\Services\Storefront\LegalEntityRegistry;
use InvalidArgumentException;

/**
 * The legal entity a channel account sells for (H2-06): the company whose books its orders, costs and settlements belong in.
 *
 * Until this, a channel account named no company at all, so every channel order of every market was implicitly the one company the platform
 * has always had. An Emirati Amazon account's settled fees went into the Saudi books with nothing saying they did not belong there, which is
 * the fault H2-10 and H2-11 exist to close -- and neither can be built until the account itself says whose sale it was.
 *
 * **One rule: the company of the market the account sells in.** `ChannelAccountCountry` says which market that is, `LegalEntityRegistry`
 * says which company is registered for it, and this refuses any other. So the choice is DERIVED and the stored id is FROZEN: a later edit of
 * the registry does not silently move an account's books, and an account cannot be pointed at another market's company by hand. An account
 * whose market this platform cannot tell -- an Amazon account holding two countries' marketplaces, a setting naming a country we have no
 * storefront for -- may name NO company, which leaves it booking exactly as it does today rather than guessing which of two sets of books a
 * figure belongs in.
 *
 * Dormant while `gcc.storefronts.legal_entities.enabled` is off, which is the default and is every installation: the registry answers nothing
 * then, so an account names no company and nothing about it changes.
 */
final class ChannelAccountEntity
{
    public function __construct(
        private readonly LegalEntityRegistry $registry,
        private readonly ChannelAccountCountry $market,
    ) {
    }

    /** Whether an account may name a company at all: the registry is switched on and its migration has run. */
    public function isRecorded(): bool
    {
        return $this->registry->isEnabled() && $this->registry->isMigrated();
    }

    /**
     * The company registered for the market this account sells in, which is the only one it may name. Null while the registry is off, when
     * the account's market cannot be told, and when that market has no active company.
     */
    public function forAccount(SalesChannelAccount $account): ?LegalEntity
    {
        if (!$this->isRecorded()) {
            return null;
        }

        $country = $this->market->of($account);

        return $country === null ? null : $this->registry->forCountry($country);
    }

    /**
     * The id to store for this account, given what an operator chose. Null means "names no company", which is every account today.
     *
     * @throws InvalidArgumentException when the chosen company is not the registered company of the market this account sells in
     */
    public function chosenFor(SalesChannelAccount $account, mixed $chosen): ?int
    {
        $registered = $this->forAccount($account);

        if ($chosen === null || $chosen === '' || !$this->isRecorded()) {
            return null;
        }

        if ($registered === null) {
            throw new InvalidArgumentException('This account does not say which market it sells in, so there is no company it can sell for. Declare its storefront country first.');
        }

        if ((int) $chosen !== (int) $registered->id) {
            throw new InvalidArgumentException("The company of this account is the one registered for {$registered->country}, and no other.");
        }

        return (int) $registered->id;
    }

    /**
     * The id to keep when nobody chose one: what is stored, while it is still the registered company of the market the account sells in.
     *
     * A save that moves the account to another market, or a registry that no longer holds that company, drops it rather than refusing the
     * save -- an account must not go on booking its orders under a company it cannot sell for, and the drop is part of the account's
     * identity, so the approvals that were given for the old company are withdrawn with it.
     */
    public function keptFor(SalesChannelAccount $account, mixed $stored): ?int
    {
        if ($stored === null || $stored === '' || !$this->isRecorded()) {
            return null;
        }

        $registered = $this->forAccount($account);

        return $registered !== null && (int) $stored === (int) $registered->id ? (int) $registered->id : null;
    }
}
