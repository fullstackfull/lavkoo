<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooPolicy;
use App\Models\Odoo\OdooScopeRow;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;

class ScopeBook implements Scopes
{
    public function __construct(private readonly Installation $installation)
    {
    }

    /** Those that were opened, a stopped one among them: a stop freezes the work and does not lose what happens while it stands. */
    public function openFor(OdooDomain $domain): array
    {
        $installation = $this->installation->row();
        if ($installation === null || !$installation->is_on) {
            return [];
        }
        $decided = OdooPolicy::query()->where('domain', $domain->value)->where('direction', '!=', SyncDirection::Off->value)->pluck('scope_id');

        return $decided->isEmpty() ? [] : OdooScopeRow::query()->with('database')->whereKey($decided)->where('is_open', true)->orderBy('id')->get()
            ->map(static fn (OdooScopeRow $row): OdooScope => $row->asScope($installation->uuid))->all();
    }

    public function of(ShopEvent $event): ?OdooScope
    {
        $scopes = $this->nearestTo($event);

        return count($scopes) === 1 ? $scopes[0] : null;
    }

    /**
     * The scopes an event may belong to, the narrowest alone where one is narrower than the others: a scope made for Amazon keeps a sale of Amazon from the one that
     * takes every channel. More than one means that it is not settled where the event belongs.
     *
     * @param OdooDomain|null $domain of the part that tells it, where that is not the one the event came from
     * @return list<OdooScope>
     */
    public function nearestTo(ShopEvent $event, ?OdooDomain $domain = null): array
    {
        $fitting = $this->fitting($event, $domain);

        return $fitting === [] ? [] : $fitting[max(array_keys($fitting))];
    }

    /** @return array<int, list<OdooScope>> every scope the event fits, by how much of it the scope names */
    public function fitting(ShopEvent $event, ?OdooDomain $domain = null): array
    {
        $fitting = [];
        foreach ($this->openFor($domain ?? $event->domain) as $scope) {
            $fits = ($event->storefrontCountry === null || $scope->storefrontCountry === '' || $scope->storefrontCountry === $event->storefrontCountry)
                && ($event->legalEntityId === null || $scope->legalEntityId === null || $scope->legalEntityId === $event->legalEntityId)
                && ($scope->channel === '' || $scope->channel === $event->channel);
            if ($fits) {
                $named = (int) ($scope->storefrontCountry !== '' && $event->storefrontCountry !== null)
                    + (int) ($scope->legalEntityId !== null && $event->legalEntityId !== null)
                    + (int) ($scope->channel !== '');
                $fitting[$named][] = $scope;
            }
        }

        return $fitting;
    }

    public function byId(int $id): ?OdooScope
    {
        $installation = $this->installation->row();

        return $installation === null ? null : OdooScopeRow::query()->with('database')->find($id)?->asScope($installation->uuid);
    }
}
