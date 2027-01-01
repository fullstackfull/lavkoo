<?php

namespace App\Services\Payments\Settlements\Panel;

use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees and who decides. An employee who is kept to some markets sees the payments of those and decides about those; what belongs to a whole account, and
 * so to every market it takes money in, is for those who are kept to none.
 */
final class SettlementsInSight
{
    /** The names the pages of paying give these permissions in a role. */
    public const DECIDE = 'payments_approve_settlements';

    private const SEE = [self::DECIDE, 'payments_see_accounts', 'payments_export'];

    public function __construct(private readonly SettlementSwitches $switches, private readonly StaffCountryScope $scope, private readonly StaffModuleAccess $access)
    {
    }

    public function isOpen(): bool
    {
        return $this->switches->areKept() && $this->access->somewhere(admin: auth('admin')->user(), permissions: self::SEE);
    }

    /** @return list<string>|null null where the signed-in employee is kept to no market */
    public function markets(): ?array
    {
        return $this->scope->countriesFor(admin: auth('admin')->user(), modules: [self::SEE]);
    }

    public function isEverywhere(): bool
    {
        return $this->markets() === null;
    }

    public function covers(?string $market): bool
    {
        $held = $this->markets();

        return $held === null || ($market !== null && in_array($market, $held, true));
    }

    /** About one market, or with null about every market an account serves. */
    public function mayDecide(?string $market): bool
    {
        $admin = auth('admin')->user();

        return $this->covers($market) && ($market === null
            ? $this->access->everywhere(admin: $admin, permissions: [self::DECIDE])
            : $this->access->inEveryOneOf(admin: $admin, countries: [$market], permissions: [self::DECIDE]));
    }

    public function narrow(Builder $query): Builder
    {
        $held = $this->markets();

        return $held === null ? $query : $query->whereIn($query->qualifyColumn('market'), $held);
    }

    /** @return array<string, string> the markets the employee works in, by key */
    public function names(): array
    {
        $held = $this->markets();

        return collect(StorefrontResolver::fromConfig()->storefrontsOffered())
            ->filter(static fn (string $market): bool => $held === null || in_array($market, $held, true))
            ->mapWithKeys(static fn (string $market): array => [$market => StorefrontChoice::nameOf(country: $market)])->all();
    }
}
