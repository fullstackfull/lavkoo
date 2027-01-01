<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooPolicy;
use App\Models\Odoo\OdooScopeRow;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Which streams of work there are and what was decided for each. A new one is closed, and every domain of it is off. */
class ScopeSettings
{
    private const KEPT = ['direction', 'starts_on', 'batch_size', 'every_minutes', 'decides', 'fields', 'operations'];

    public function __construct(private readonly Policies $policies, private readonly WriteRegister $writes, private readonly Trail $trail)
    {
    }

    /** @throws OdooStoppedHere when the company was not found there, or when the same stream exists */
    public function add(int $accountId, int $companyId, ?int $legalEntityId, string $country, string $channel, int $adminId): OdooScopeRow
    {
        $connection = OdooConnection::query()->where('account_id', $accountId)->first();
        $company = collect($connection?->found['companies'] ?? [])->firstWhere('id', $companyId);
        if ($connection?->database_id === null || $connection->held_because !== null || $company === null) {
            throw new OdooStoppedHere('company_not_found_there');
        }
        try {
            return DB::transaction(function () use ($connection, $company, $accountId, $legalEntityId, $country, $channel, $adminId): OdooScopeRow {
                $row = OdooScopeRow::query()->create([
                    'account_id' => $accountId, 'database_id' => $connection->database_id, 'company_id' => $company['id'], 'company_name' => mb_substr($company['name'], 0, 190),
                    'legal_entity_id' => $legalEntityId, 'storefront_country' => $country, 'channel' => $channel, 'is_open' => false,
                ]);
                $this->trail->write('scope_added', $company['name'], after: [
                    'company_id' => $row->company_id, 'legal_entity_id' => $legalEntityId, 'storefront_country' => $country, 'channel' => $channel,
                ], adminId: $adminId, scopeId: $row->id);

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw new OdooStoppedHere('scope_exists');
        }
    }

    /** Said once: what was told since stands in the books of that company, and another one gets a stream of its own. */
    public function nameCompany(OdooScopeRow $row, int $legalEntityId, int $adminId): bool
    {
        if (OdooScopeRow::query()->whereKey($row->id)->whereNull('legal_entity_id')->update(['legal_entity_id' => $legalEntityId]) !== 1) {
            return false;
        }
        $this->trail->write('scope_company_named', (string) $row->company_name, after: ['legal_entity_id' => $legalEntityId], adminId: $adminId, scopeId: $row->id);

        return true;
    }

    public function setOpen(OdooScopeRow $row, bool $isOpen, int $adminId, string $reason): void
    {
        if (OdooScopeRow::query()->whereKey($row->id)->where('is_open', !$isOpen)->update(['is_open' => $isOpen]) === 1) {
            $this->trail->write($isOpen ? 'scope_opened' : 'scope_closed', (string) $row->company_name, adminId: $adminId, scopeId: $row->id, reason: $reason);
        }
    }

    /**
     * Whatever changes what would be taken in needs a new preview.
     *
     * @param array{direction: string, starts_on: string|null, batch_size: int, every_minutes: int, decides: string, fields: array<string, array<string, string>>, operations: list<string>} $decided
     * @param int $version that was shown; 0 when nothing had been decided
     * @return bool false when somebody else changed it in the meantime
     */
    public function decide(OdooScope $scope, OdooDomain $domain, array $decided, int $version, int $adminId): bool
    {
        $own = array_keys(array_filter($this->writes->all(), static fn ($operation): bool => $operation->hasOwnSwitch && $operation->domain === $domain));
        $decided = array_intersect_key($decided, array_flip(self::KEPT));
        $decided['operations'] = array_values(array_intersect($decided['operations'], $own));

        return DB::transaction(function () use ($scope, $domain, $decided, $version, $adminId): bool {
            $policy = OdooPolicy::query()->where('scope_id', $scope->id)->where('domain', $domain->value)->lockForUpdate()->first();
            if (($policy?->version ?? 0) !== $version) {
                return false;
            }
            $before = $policy === null ? null : ['starts_on' => $policy->starts_on?->toDateString()] + $policy->only(self::KEPT);
            if ($before !== null && self::isSame($before, $decided)) {
                return true;
            }
            $isRead = SyncDirection::from($decided['direction'])->reads();
            $wasRead = $policy !== null && SyncDirection::from($policy->direction)->reads();
            $staysSeen = $isRead && $wasRead && self::isSame(['a' => $before['fields'], 'b' => $before['decides']], ['a' => $decided['fields'], 'b' => $decided['decides']]);
            $changes = $decided + ['version' => $version + 1] + ($staysSeen ? [] : ['previewed_at' => null, 'previewed_by' => null, 'preview' => null]);
            $policy === null
                ? OdooPolicy::query()->create($changes + ['scope_id' => $scope->id, 'domain' => $domain->value])
                : $policy->update($changes);
            $this->trail->write('policy_changed', $domain->value, before: $before, after: $decided, adminId: $adminId, scopeId: $scope->id);

            return true;
        });
    }

    public function policy(OdooScope $scope, OdooDomain $domain): ?OdooPolicy
    {
        return $this->policies->policy($scope, $domain);
    }

    /** @param array<string, mixed> $one */
    private static function isSame(array $one, array $other): bool
    {
        $plain = static function (array $values) use (&$plain): array {
            $values = array_filter($values, static fn (mixed $value): bool => $value !== null && $value !== []);
            ksort($values);

            return array_map(static fn (mixed $value): mixed => is_array($value) ? $plain($value) : (string) $value, $values);
        };

        return $plain($one) === $plain($other);
    }
}
