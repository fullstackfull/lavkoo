<?php

namespace App\Services\Accounting\Odoo;

use App\Models\LegalEntity;
use App\Models\SalesChannelAccount;
use App\Services\Staff\StaffCompanyScope;
use App\Services\Staff\StaffRouteIds;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Whose books an Odoo screen is about (H2-10, G1-12), answered once for its four controllers.
 *
 * An employee nobody restricts is answered as before: the connection of the company the request names, else the platform-wide one, which is the
 * single connection every installation has.
 *
 * A RESTRICTED employee is answered only with a connection kept for one of their own companies: the one the request names, or their first when it
 * names none. A company with no connection of its own has none to show, and is never answered with the platform-wide one or with another company's
 * in its place. That the request does not name somebody else's company is `StaffIntegrationRoutes`' to refuse, before a controller is reached.
 */
final class OdooBooksOfTheRequest
{
    /** What a request, a link and a form of these screens name the company by. */
    public const COMPANY = 'entity';

    public function __construct(
        private readonly OdooConnections $connections,
        private readonly StaffCompanyScope $companies,
    ) {
    }

    public function connection(): ?SalesChannelAccount
    {
        if ($this->companies->companyIds() === null) {
            return $this->connections->forEntity(request()->input(self::COMPANY));
        }

        $asked = $this->asked();

        return $asked === null ? $this->connections->all()->first() : $this->connections->keptFor($asked);
    }

    /**
     * What the links and the forms of a screen carry so that they go on being about the books it shows. Nothing for the platform-wide ones, so on a
     * platform with one connection every address reads as it always did; and for a restricted employee whose company has no connection yet, that
     * company, because nothing they send may be about anybody else's books.
     *
     * @return array<string, int>
     */
    public function query(?SalesChannelAccount $connection): array
    {
        $company = $connection === null ? $this->asked() ?? $this->companies->companyIds()[0] ?? null : $connection->legal_entity_id;

        return $company === null ? [] : [self::COMPANY => $company];
    }

    /**
     * The name of the company each of these rows is of, by the row's id, for a list that holds the rows of several: two companies' mappings of one fact
     * read alike without it. A row that names no company is left out.
     *
     * @param Collection<int, Model> $rows
     * @return array<int, string>
     */
    public function namesOf(Collection $rows): array
    {
        $companyOfARow = $rows->pluck(LegalEntityRegistry::COLUMN, 'id')->filter();

        if ($companyOfARow->isEmpty()) {
            return [];
        }

        $names = LegalEntity::query()->whereKey($companyOfARow->unique()->all())->pluck('legal_name', 'id');

        return $companyOfARow->map(static fn (int $companyId): string => (string) $names->get($companyId))->filter()->all();
    }

    private function asked(): ?int
    {
        return StaffRouteIds::one(value: request()->input(self::COMPANY))[0] ?? null;
    }
}
