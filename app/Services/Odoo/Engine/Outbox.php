<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooEvent;
use App\Services\Odoo\Contracts\AsksAgain;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;

/** One row for each domain that wants the event, in the transaction of the change itself. A stop does not keep an event out: it waits until the stop is lifted. */
class Outbox implements AsksAgain, ShopOutbox
{
    public const TELLERS = 'odoo.tells';

    public function __construct(
        private readonly Container $container,
        private readonly Installation $installation,
        private readonly ScopeBook $scopes,
        private readonly Policies $policies,
        private readonly ToldAlready $told,
    ) {
    }

    public function record(ShopEvent $event): void
    {
        if (!$this->installation->isOn()) {
            return;
        }
        foreach ($this->domainsThatHear($event->name) as $domain) {
            $this->keep($event, $domain);
        }
    }

    public function choiceWasMade(string $choice, ?OdooScope $scope = null): int
    {
        return OdooEvent::query()->where('waits_for', $choice)->where('state', OdooEvent::HELD)
            ->when($scope !== null, static fn (Builder $query): Builder => $query->where('scope_id', $scope->id))->update(['due_at' => now()]);
    }

    private function keep(ShopEvent $event, OdooDomain $domain): void
    {
        $fitting = array_map(fn (array $scopes): array => array_values(array_filter($scopes, fn (OdooScope $scope): bool => $this->wants($scope, $domain))), $this->scopes->fitting($event, $domain));
        if (array_filter($fitting) === []) {
            return;
        }
        $nearest = $fitting[max(array_keys($fitting))];
        try {
            $keeper = $this->told->keeperOf($event, $domain, array_merge(...$fitting), $this->namesThatAreTold());
            if ($keeper === null && $nearest === []) {
                return;
            }
            $scope = $keeper ?? (count($nearest) === 1 ? $nearest[0] : null);
            $reason = $scope === null ? 'more_than_one_scope' : null;
        } catch (OdooStoppedHere $stopped) {
            [$scope, $reason] = [null, $stopped->reason];
        }
        OdooEvent::query()->insertOrIgnore([
            'scope_id' => $scope?->id,
            'domain' => $domain->value,
            'name' => $event->name,
            'local_type' => $event->of->type,
            'local_id' => $event->of->id,
            'local_line' => $event->of->line,
            'local_version' => $event->of->version,
            'ordered_by' => $event->orderedBy,
            'storefront_country' => $event->storefrontCountry,
            'legal_entity_id' => $event->legalEntityId,
            'channel' => $event->channel,
            'facts' => $event->facts === [] ? null : json_encode($event->facts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'state' => $scope !== null ? OdooEvent::WAITING : OdooEvent::NEEDS_PERSON,
            'reason' => $reason,
            'due_at' => now(),
            'asked_by' => auth('admin')->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function wants(OdooScope $scope, OdooDomain $domain): bool
    {
        $startsOn = $this->policies->startsOn($scope, $domain);

        return $startsOn !== null && $startsOn <= now()->toDateString() && $this->policies->decided($scope, $domain)->writes();
    }

    /** @return array<string, OdooDomain> */
    private function domainsThatHear(string $name): array
    {
        $domains = [];
        foreach ($this->container->tagged(self::TELLERS) as $teller) {
            /** @var TellsOdoo $teller */
            if (in_array($name, $teller->hears(), true)) {
                $domains[$teller->domain()->value] = $teller->domain();
            }
        }

        return $domains;
    }

    /** @return list<string> */
    private function namesThatAreTold(): array
    {
        $names = [];
        foreach ($this->container->tagged(self::TELLERS) as $teller) {
            /** @var TellsOdoo $teller */
            array_push($names, ...$teller->hears());
        }

        return array_values(array_unique($names));
    }
}
