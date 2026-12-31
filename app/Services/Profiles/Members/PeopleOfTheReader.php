<?php

namespace App\Services\Profiles\Members;

use App\Services\Marketplace\SellerMarketScope;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Which of the people behind a page, or who ask for one, the employee at the screen works with. An account has the countries its shop is granted; one that is
 * granted none is of no country, and like every person on the other pages of the profiles it is there for whoever may open them.
 */
final class PeopleOfTheReader
{
    public function __construct(private readonly StaffCountryScope $countries, private readonly SellerMarketScope $markets)
    {
    }

    /** Leaves the rows whose account, named by this column, is one the employee works with. */
    public function narrow(Builder $rows, string $column): Builder
    {
        $others = $this->accountsOfOtherCountries();

        return $others === null ? $rows : $rows->where(static fn (Builder $either) => $either->whereNull($column)->orWhereNotIn($column, $others));
    }

    public function includes(?int $accountId): bool
    {
        return $accountId === null || !($this->accountsOfOtherCountries()?->where('seller_id', $accountId)->exists() ?? false);
    }

    /** The accounts with a country the employee does not hold, or null where nothing is narrowed. */
    private function accountsOfOtherCountries(): ?QueryBuilder
    {
        $held = $this->countries->enabled() ? $this->countries->countriesOf(admin: auth('admin')->user()) : null;

        return $held === null || !$this->markets->grantsAreRead() ? null : DB::table(SellerMarketScope::TABLE)
            ->where('staff_id', SellerMarketScope::OWNER_STAFF_ID)->whereNotIn('country', $held)->select('seller_id');
    }
}
