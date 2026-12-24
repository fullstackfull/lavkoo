<?php

namespace App\Services\Staff;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooConnections;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which selling COMPANIES the signed-in employee may work with (G1-12), for the rows that name a company where every other scope names a country: a
 * gateway account, an Odoo connection and the books kept through it.
 *
 * One company sells in one country (`legal_entities.country` is unique), so this keeps no list of its own and decides nothing of its own: a company is
 * the employee's when its country is, and {@see StaffCountryScope} is where that is decided. The registry's table is read whatever the company's status
 * is, because a company that has stopped selling still has its accounts and its books, and they are still that country's.
 *
 * A company that cannot be told is nobody's who is restricted: a row that names none, a company that is not in the registry, an installation whose
 * registry has no table yet. An employee the scopes do not restrict is never asked.
 */
final class StaffCompanyScope
{
    private const TABLE = 'legal_entities';

    public function __construct(private readonly StaffCountryScope $countries)
    {
    }

    /** @return list<int>|null the companies the current request may work with, or null when nothing narrows it */
    public function companyIds(): ?array
    {
        $countries = $this->countries->boundCountries();

        if ($countries === null) {
            return null;
        }

        if ($countries === [] || !Schema::hasTable(self::TABLE)) {
            return [];
        }

        return DB::table(self::TABLE)->whereIn('country', $countries)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
    }

    public function allows(?int $companyId): bool
    {
        $companies = $this->companyIds();

        return $companies === null || ($companyId !== null && in_array($companyId, $companies, true));
    }

    /** The country a company sells in, or null for one the registry does not hold. */
    public function countryOf(int $companyId): ?string
    {
        return Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->where('id', $companyId)->value('country') : null;
    }

    /**
     * The market a set of BOOKS belongs to: the country of the company an Odoo connection keeps them for. Null for the platform-wide connection, which
     * is nobody's who is restricted, and for every account that sells -- its market is `ChannelAccountCountry`'s. The two are asked apart because that
     * answer also stops an account's calls while its market is paused, and the books of a paused market are still kept.
     */
    public function countryOfTheBooks(SalesChannelAccount $account): ?string
    {
        return $account->channel === OdooConnections::CHANNEL && $account->legal_entity_id !== null
            ? $this->countryOf(companyId: (int) $account->legal_entity_id)
            : null;
    }

    /**
     * Whether a gateway account is the employee's: its country has to be, and so has the company it is filed under. The second half is not implied by
     * the first, because an account may have been filed under another country's company before the panel refused that, and then the credentials in it are
     * that company's. An account that names no company is its country's own, which is how every reader of it takes it.
     */
    public function coversTheGatewayAccount(string $country, ?int $companyId): bool
    {
        return $this->countries->allows(country: $country) && ($companyId === null || $this->allows(companyId: $companyId));
    }
}
