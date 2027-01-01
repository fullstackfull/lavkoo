<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\CapabilityState;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooCursor;
use App\Models\Odoo\OdooWriteRow;
use App\Models\SalesChannelAccount;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Data\Capability;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\SalesChannels\Support\ChannelOperations;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;

/** What is proved of a scope, from what was found and what was done, and never from what should work. It calls nobody. */
class Capabilities
{
    public function __construct(private readonly Container $container, private readonly WriteRegister $writes)
    {
    }

    /** @return list<Capability> */
    public function of(OdooScope $scope): array
    {
        $connection = OdooConnection::query()->where('account_id', $scope->accountId)->first();
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->find($scope->accountId);
        $found = [];
        foreach ($this->container->tagged(HearingRun::HEARERS) as $hearer) {
            /** @var HearsOdoo $hearer */
            [$state, $reason] = $this->reading($scope, $hearer->domain(), $hearer->model(), $connection);
            $found[] = new Capability(domain: $hearer->domain(), direction: Gate::READING, of: $hearer->model(), state: $state, reason: $reason);
        }
        foreach ($this->writes->all() as $operation) {
            [$state, $reason] = $this->writing($scope, $operation, $connection, $account);
            $found[] = new Capability(domain: $operation->domain, direction: Gate::WRITING, of: $operation->name, state: $state, reason: $reason);
        }

        return $found;
    }

    /** @return array{0: CapabilityState, 1: string|null} */
    private function reading(OdooScope $scope, OdooDomain $domain, string $model, ?OdooConnection $connection): array
    {
        $wasRead = OdooCursor::query()->where(['scope_id' => $scope->id, 'domain' => $domain->value, 'model' => $model])->whereNotNull('finished_at')
            ->where(static fn (Builder $query) => $query->whereNull('reason')->orWhere('reason', '!=', HearingRun::NOT_THERE))->exists();

        return $this->missing($connection, $model, 'read') ?? match (true) {
            $wasRead, ($connection->found['rights'][$model]['read'] ?? false) => [CapabilityState::ReadingProved, null],
            default => [CapabilityState::SignedIn, 'never_read'],
        };
    }

    /** @return array{0: CapabilityState, 1: string|null} */
    private function writing(OdooScope $scope, OdooOperation $operation, ?OdooConnection $connection, ?SalesChannelAccount $account): array
    {
        // A business method works on what is there, so it asks for the right to change.
        $missing = $this->missing($connection, $operation->model, $operation->method === 'create' ? 'create' : 'write');
        if ($missing !== null) {
            return $missing;
        }
        $wasDone = OdooWriteRow::query()->where(['scope_id' => $scope->id, 'name' => $operation->name, 'state' => OdooWriteRow::DONE])->exists();
        $waitsFor = match (true) {
            !config('odoo.external_writes_enabled') => 'host_does_not_write',
            empty($account?->capability_approvals[ChannelOperations::SCOPE_ODOO_BUSINESS]) => 'connection_not_approved',
            !$account->write_enabled => 'connection_does_not_write',
            (bool) $account->dry_run => 'connection_rehearses',
            default => null,
        };

        return match (true) {
            $waitsFor !== null => [CapabilityState::WaitingForApproval, $waitsFor],
            $wasDone => [CapabilityState::WritingTried, null],
            default => [CapabilityState::SignedIn, 'never_written'],
        };
    }

    /** @return array{0: CapabilityState, 1: string|null}|null */
    private function missing(?OdooConnection $connection, string $model, string $right): ?array
    {
        $rights = $connection?->found['rights'] ?? [];

        return match (true) {
            $connection?->held_because !== null => [CapabilityState::NotAvailable, $connection->held_because],
            !array_key_exists($model, $rights) => [CapabilityState::NotLookedAt, null],
            $rights[$model] === null => [CapabilityState::NotAvailable, 'odoo_has_no_such_model'],
            !$rights[$model][$right] => [CapabilityState::NotAvailable, 'odoo_refused_the_right'],
            default => null,
        };
    }
}
