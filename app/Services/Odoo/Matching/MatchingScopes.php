<?php

namespace App\Services\Odoo\Matching;

use App\Enums\Odoo\OdooDomain;
use App\Models\Admin;
use App\Models\Odoo\Matching\MatchingSetting;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Staff\StaffCompanyScope;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Schema;

/** The scopes there are to compare in, what each switched on, its days and its money, and who may look at it. */
class MatchingScopes
{
    public const SWITCHES = ['is_on', 'runs_daily', 'shows_on_records'];
    /** @var array<int, OdooScope>|null */
    private ?array $known = null;

    public function __construct(
        private readonly Application $app,
        private readonly StaffCompanyScope $companies,
        private readonly StaffCountryScope $countries,
        private readonly LegalEntityRegistry $entities,
        private readonly Trail $trail,
    ) {
    }

    /** Before the migration has run there is nothing here, and nothing is asked of a table that does not exist. */
    public static function isMigrated(): bool
    {
        return Schema::hasTable('odoo_matching_steps');
    }

    /** @return array<int, OdooScope> by their number */
    public function all(): array
    {
        if ($this->known !== null || !$this->app->bound(Scopes::class)) {
            return $this->known ?? [];
        }
        $book = $this->app->make(Scopes::class);
        $known = [];
        foreach (OdooDomain::cases() as $domain) {
            foreach ($book->openFor($domain) as $scope) {
                $known[$scope->id] = $scope;
            }
        }
        ksort($known);

        return $this->known = $known;
    }

    /** What was compared once can still be read after its domain was closed again. */
    public function byId(int $id): ?OdooScope
    {
        return $this->all()[$id] ?? ($this->app->bound(Scopes::class) ? $this->app->make(Scopes::class)->byId($id) : null);
    }

    /** @return array<int, OdooScope> those the signed-in employee may see, with the ones that were closed after they had been compared */
    public function visible(): array
    {
        $known = $this->all();
        foreach (self::isMigrated() ? MatchingSetting::query()->whereNotIn('odoo_scope_id', array_keys($known))->pluck('odoo_scope_id') : [] as $closed) {
            $known[(int) $closed] = $this->byId((int) $closed);
        }
        ksort($known);

        return array_filter($known, fn (?OdooScope $scope): bool => $scope !== null && $this->maySee($scope));
    }

    /**
     * {@see visible()} for a page that belongs to another part: its route may narrow nothing, or narrow by the countries of another permission.
     *
     * @return array<int, OdooScope>
     */
    public function visibleTo(Admin $reader, string $module): array
    {
        $countries = $this->countries->countriesFor(admin: $reader, modules: [[$module]]);

        return $countries === null ? $this->visible() : array_filter($this->visible(), static fn (OdooScope $scope): bool => in_array($scope->storefrontCountry, $countries, true));
    }

    public function visibleById(int $id): ?OdooScope
    {
        $scope = $this->byId($id);

        return $scope !== null && $this->maySee($scope) ? $scope : null;
    }

    public function maySee(OdooScope $scope): bool
    {
        return $this->companies->allows($scope->legalEntityId) && ($this->countries->boundCountries() === null || $this->countries->allows($scope->storefrontCountry));
    }

    public function isOn(OdooScope $scope, string $switch = 'is_on'): bool
    {
        $setting = self::isMigrated() ? MatchingSetting::query()->where('odoo_scope_id', $scope->id)->first() : null;

        return $setting !== null && $setting->is_on && $setting->{$switch};
    }

    /** Asked by the pages of the records before anything else, so that they cost nothing while no company wants to be shown there. */
    public function isShownAnywhere(): bool
    {
        return self::isMigrated() && MatchingSetting::query()->where(['is_on' => true, 'shows_on_records' => true])->exists();
    }

    /** @return array<string, bool> as they stand, whatever the first of them says */
    public function switchesOf(OdooScope $scope): array
    {
        $setting = MatchingSetting::query()->where('odoo_scope_id', $scope->id)->first();

        return collect(self::SWITCHES)->mapWithKeys(static fn (string $switch): array => [$switch => (bool) $setting?->{$switch}])->all();
    }

    /** @param array<string, bool> $switches */
    public function set(OdooScope $scope, array $switches, int $by): void
    {
        $before = $this->switchesOf($scope);
        $after = array_intersect_key($switches, $before) + $before;
        if ($before !== $after) {
            MatchingSetting::query()->updateOrCreate(['odoo_scope_id' => $scope->id], $after + ['changed_by' => $by]);
            $this->trail->add(scopeId: $scope->id, about: Trail::SCOPE, aboutId: $scope->id, what: 'switched', by: $by, before: $before, after: $after);
        }
    }

    /** @return iterable<GivesRowsToMatch> */
    public function sources(): iterable
    {
        return $this->app->tagged('odoo.matching');
    }

    public function timezoneOf(OdooScope $scope): string
    {
        $market = config('gcc.storefronts.countries')[$scope->storefrontCountry] ?? [];

        return (string) ($market['timezone'] ?? config('app.timezone'));
    }

    /** The money the company of the scope keeps its books in, as this shop knows it. */
    public function currencyOf(OdooScope $scope): string
    {
        $markets = StorefrontResolver::fromConfig();

        return strtoupper(in_array($scope->storefrontCountry, $markets->countriesServed(), true) ? $markets->currencyOf($scope->storefrontCountry) : (string) config('operational_costs.base_currency'));
    }

    public function today(OdooScope $scope): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezoneOf($scope))->startOfDay();
    }

    public function daysBack(OdooScope $scope, int $days): MatchingPeriod
    {
        $today = $this->today($scope);

        return new MatchingPeriod(from: $today->subDays($days)->toDateString(), until: $today->toDateString(), timezone: $this->timezoneOf($scope));
    }

    /** @param string $month Y-m */
    public function month(OdooScope $scope, string $month): MatchingPeriod
    {
        $first = CarbonImmutable::createFromFormat('!Y-m', $month, $this->timezoneOf($scope));

        return new MatchingPeriod(from: $first->toDateString(), until: $first->endOfMonth()->toDateString(), timezone: $this->timezoneOf($scope));
    }

    public function nameOf(OdooScope $scope): string
    {
        $company = $scope->legalEntityId === null ? null : $this->entities->byId($scope->legalEntityId);
        $market = $scope->storefrontCountry === '' ? '' : StorefrontChoice::nameOf(country: $scope->storefrontCountry);

        return sideBySide(array_unique([(string) ($company?->trade_name ?: $company?->legal_name), $market, $scope->channel])) ?: '#' . $scope->companyId;
    }
}
