<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooPolicy;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;

class Policies implements PolicyBook
{
    public function __construct(private readonly Gate $gate)
    {
    }

    public function direction(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection
    {
        $decided = $this->decided($scope, $domain, $field);

        return self::of(
            reads: $decided->reads() && $this->gate->holds($scope, Gate::READING, $domain) === null,
            writes: $decided->writes() && $this->gate->holds($scope, Gate::WRITING, $domain) === null,
        );
    }

    /** What was decided, whatever is stopped at this moment. A field may be narrower than its domain and never wider. */
    public function decided(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection
    {
        $policy = $this->policy($scope, $domain);
        $whole = SyncDirection::tryFrom((string) $policy?->direction) ?? SyncDirection::Off;
        $named = $field === null ? null : ($policy?->fields[$field]['direction'] ?? null);
        if ($named === null) {
            return $whole;
        }
        $own = SyncDirection::tryFrom((string) $named) ?? SyncDirection::Off;

        return self::of(reads: $whole->reads() && $own->reads(), writes: $whole->writes() && $own->writes());
    }

    public function decidesOn(OdooScope $scope, OdooDomain $domain, string $field): string
    {
        $policy = $this->policy($scope, $domain);
        $who = $policy?->fields[$field]['decides'] ?? $policy?->decides;

        return in_array($who, ['shop', 'odoo'], true) ? $who : 'ask';
    }

    public function startsOn(OdooScope $scope, OdooDomain $domain): ?string
    {
        return $this->policy($scope, $domain)?->starts_on?->toDateString();
    }

    public function setting(OdooScope $scope, OdooDomain $domain, string $name): mixed
    {
        return data_get($this->policy($scope, $domain)?->settings, $name);
    }

    public function allows(OdooScope $scope, OdooOperation $operation): bool
    {
        return !$operation->hasOwnSwitch || in_array($operation->name, $this->policy($scope, $operation->domain)?->operations ?? [], true);
    }

    public function policy(OdooScope $scope, OdooDomain $domain): ?OdooPolicy
    {
        return OdooPolicy::query()->where('scope_id', $scope->id)->where('domain', $domain->value)->first();
    }

    private static function of(bool $reads, bool $writes): SyncDirection
    {
        return match (true) {
            $reads && $writes => SyncDirection::Both,
            $reads => SyncDirection::FromOdoo,
            $writes => SyncDirection::ToOdoo,
            default => SyncDirection::Off,
        };
    }
}
