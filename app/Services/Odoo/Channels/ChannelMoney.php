<?php

namespace App\Services\Odoo\Channels;

use App\Services\Platform\Policy;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontResolver;

/** The switches of this part. Each is off until a person opens it, and opening one opens no other. */
final class ChannelMoney
{
    /** Statements and payouts are taken and laid beside each other. */
    public const STATEMENTS = 'settlements_of_channels_are_kept';

    /** The lines of a bank are taken and used for what they paid. */
    public const BANK = 'bank_lines_are_laid_beside_payouts';

    /** The fees of an approved statement go to the ledger of the running costs, where the channel has no interface that brings them. */
    public const COSTS = 'fees_of_statements_go_to_the_costs';

    public function __construct(private readonly Policy $policy)
    {
    }

    public function keepsStatements(): bool
    {
        return (bool) $this->policy->get(self::STATEMENTS);
    }

    public function readsTheBank(): bool
    {
        return $this->keepsStatements() && (bool) $this->policy->get(self::BANK);
    }

    public function tellsTheCosts(): bool
    {
        return $this->keepsStatements() && (bool) $this->policy->get(self::COSTS);
    }

    /** @return list<string> the countries a person may choose for a source or an account: those the shop offers, and of them those of the employee */
    public function countriesToChooseFrom(): array
    {
        return array_values(app(StaffCountryScope::class)->narrow(countries: StorefrontResolver::fromConfig()->countriesOffered()));
    }
}
