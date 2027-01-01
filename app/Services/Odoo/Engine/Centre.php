<?php

namespace App\Services\Odoo\Engine;

use App\Models\LegalEntity;
use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooTrailLine;
use App\Models\SalesChannelAccount;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** What the pages of the centre show. It reads what is kept and calls nobody. */
class Centre
{
    private const LINES_OF_A_PAGE = 40;

    public function __construct(
        private readonly Installation $installation,
        private readonly Connections $connections,
        private readonly ScopeBook $scopes,
        private readonly Health $health,
        private readonly LegalEntityRegistry $entities,
    ) {
    }

    /** @return list<array{row: OdooScopeRow, name: string, health: array<string, array<string, mixed>>, state: string}> */
    public function streams(?int $accountId = null): array
    {
        $rows = OdooScopeRow::query()->with('database')->when($accountId !== null, static fn ($query) => $query->where('account_id', $accountId))->orderByDesc('is_open')->orderBy('id')->get();

        return $rows->map(function (OdooScopeRow $row): array {
            $scope = $this->scopes->byId($row->id);
            // While the host's own switch is off there is no scope to ask; what was decided is still there.
            $health = $scope === null ? [] : $this->health->of($scope);
            $states = array_column($health, 'state');

            return ['row' => $row, 'name' => $this->nameOf($row), 'health' => $health, 'state' => match (true) {
                !$row->is_open || $scope === null => Health::OFF,
                in_array(Health::STOPPED, $states, true) => Health::STOPPED,
                in_array(Health::LATE, $states, true) => Health::LATE,
                in_array(Health::WAITS, $states, true) => Health::WAITS,
                in_array(Health::WELL, $states, true) => Health::WELL,
                default => Health::OFF,
            }];
        })->all();
    }

    /** What of the shop a stream carries: its market, its channel, its company. */
    public function nameOf(OdooScopeRow $row): string
    {
        $entity = $row->legal_entity_id === null ? null : $this->entities->byId($row->legal_entity_id);

        return sideBySide(array_values(array_filter([
            $row->storefront_country === '' ? translate('every_market_of_the_shop') : StorefrontChoice::nameOf(country: $row->storefront_country),
            $row->channel === '' ? null : Words::channel($row->channel),
            $entity?->legal_name,
        ])));
    }

    /** @return Collection<int, array{account: SalesChannelAccount, known: OdooConnection|null}> */
    public function connections(): Collection
    {
        $known = OdooConnection::query()->with('database')->get()->keyBy('account_id');

        return $this->connections->all()->map(static fn (SalesChannelAccount $account): array => ['account' => $account, 'known' => $known->get($account->id)]);
    }

    /** @return list<string> */
    public function markets(): array
    {
        return StorefrontResolver::fromConfig()->storefrontsOffered();
    }

    /** @return list<LegalEntity> */
    public function companies(): array
    {
        return $this->entities->isEnabled() && $this->entities->isMigrated() ? LegalEntity::query()->where('status', true)->orderBy('country')->get()->all() : [];
    }

    public function trail(?int $scopeId, string $what): LengthAwarePaginator
    {
        return OdooTrailLine::query()->with('admin')
            ->when($scopeId !== null, static fn ($query) => $query->where('scope_id', $scopeId))
            ->when($what !== '', static fn ($query) => $query->where('what', $what))
            ->orderByDesc('id')->paginate(self::LINES_OF_A_PAGE)->withQueryString();
    }

    public function hasMoved(): bool
    {
        return $this->installation->hasMoved();
    }
}
