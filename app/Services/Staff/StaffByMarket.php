<?php

namespace App\Services\Staff;

use App\Models\Admin;
use App\Services\AdminService;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where the people of the house work, read by the rules of {@see StaffCountryScope}: nobody's row names them and they work in every market; whose rows have all ended works
 * in none. It answers no question of access.
 */
final class StaffByMarket
{
    public const EVERYWHERE = 'every';

    public function __construct(private readonly StaffCountryScope $scope)
    {
    }

    /** @return array<string, array{name: string, people: int}> by market, for the markets that are served; empty while nobody is held to a market */
    public function markets(): array
    {
        if (!$this->scope->enabled()) {
            return [];
        }

        $people = $this->rowsInForce()->whereIn('admin_id', $this->held())->groupBy('country')->pluck(DB::raw('count(distinct admin_id)'), 'country');
        $markets = [];
        foreach (StorefrontResolver::fromConfig()->configuredCountries() as $market) {
            $markets[$market] = ['name' => StorefrontChoice::nameOf(country: $market), 'people' => (int) ($people[StorefrontCountry::of(storefront: $market)] ?? 0)];
        }

        return $markets;
    }

    public function everywhere(): int
    {
        return $this->idsOf(market: self::EVERYWHERE)->count();
    }

    /** The ids of the people who work in one market, or in all of them; everybody works everywhere while nobody is held to a market. */
    public function idsOf(string $market): Builder
    {
        if (!$this->scope->enabled()) {
            return $this->employees();
        }

        return $market === self::EVERYWHERE
            ? $this->employees()->whereNotIn('id', $this->held())
            : $this->rowsInForce()->whereIn('admin_id', $this->held())->where('country', StorefrontCountry::of(storefront: $market))->select('admin_id');
    }

    /**
     * @param iterable<Admin> $employees
     * @return array<int, list<string>|null> by employee: the markets they work in, null for all of them
     */
    public function of(iterable $employees): array
    {
        $employees = Collection::make($employees);
        $held = $this->scope->enabled() ? DB::table(StaffCountryScope::TABLE)->whereIn('admin_id', $employees->pluck('id'))->distinct()->pluck('admin_id')->flip() : Collection::make();
        $markets = [];
        foreach ($employees as $employee) {
            $markets[$employee->id] = $held->has($employee->id) ? $this->scope->countriesHeldBy(admin: $employee) : null;
        }

        return $markets;
    }

    /** @return array<string, string> by market: the role somebody has there instead of their own, for the markets that name one */
    public function rolesOf(Admin $employee): array
    {
        $roles = array_filter($this->scope->rolesByCountryOf(admin: $employee));
        $names = DB::table('admin_roles')->whereIn('id', $roles)->pluck('name', 'id');

        return array_filter(array_map(static fn (int $role): ?string => $names[$role] ?? null, $roles));
    }

    private function employees(): Builder
    {
        return DB::table('admins')->where('id', '!=', AdminService::MASTER_ADMIN_ID)->select('id');
    }

    /** Whoever has a row, ended or not, is held to what it says; the master role is held to nothing. */
    private function held(): Builder
    {
        return $this->employees()
            ->whereIn('id', DB::table(StaffCountryScope::TABLE)->select('admin_id'))
            ->where(static fn (Builder $admin) => $admin->whereNull('admin_role_id')->orWhere('admin_role_id', '!=', AdminService::MASTER_ROLE_ID));
    }

    private function rowsInForce(): Builder
    {
        return DB::table(StaffCountryScope::TABLE)->when($this->scope->rowsRecordTheirGrant(), static fn (Builder $rows) => $rows
            ->where(static fn (Builder $row) => $row->whereNull(StaffCountryScope::EXPIRES_AT)->orWhere(StaffCountryScope::EXPIRES_AT, '>', now())));
    }
}
