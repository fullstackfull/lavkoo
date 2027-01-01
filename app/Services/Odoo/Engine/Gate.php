<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooStop;
use App\Models\SalesChannelAccount;
use App\Services\Odoo\Data\OdooScope;

/** Everything above a policy that may hold a stream of work back, asked again at every call. A stop freezes: what waits goes on waiting and nothing is lost. */
class Gate
{
    public const EVERYTHING = 'everything';

    public const ACCOUNT = 'account';

    public const COMPANY = 'company';

    public const SCOPE = 'scope';

    public const COUNTRY = 'country';

    public const DOMAIN = 'domain';

    public const DIRECTION = 'direction';

    public const READING = 'from_odoo';

    public const WRITING = 'to_odoo';

    public function __construct(private readonly Installation $installation)
    {
    }

    /**
     * Why nothing of this scope may be read or written now, or null.
     *
     * @param string $country of what is told, for a scope of every market names none
     */
    public function holds(OdooScope $scope, string $direction, ?OdooDomain $domain = null, string $country = ''): ?string
    {
        return match (true) {
            !$this->installation->isOn() => 'engine_off',
            $direction === self::WRITING && $this->installation->hasMoved() => 'shop_address_changed',
            !OdooScopeRow::query()->whereKey($scope->id)->where('is_open', true)->exists() => 'scope_closed',
            default => $this->stopOver($scope, $direction, $domain, $country) ?? $this->connectionHolds($scope),
        };
    }

    private function stopOver(OdooScope $scope, string $direction, ?OdooDomain $domain, string $country): ?string
    {
        $stops = OdooStop::query()->get(['level', 'of']);

        foreach ([
            [self::EVERYTHING, ''],
            [self::ACCOUNT, (string) $scope->accountId],
            [self::COMPANY, self::companyKey($scope)],
            [self::SCOPE, (string) $scope->id],
            [self::COUNTRY, $scope->storefrontCountry],
            [self::COUNTRY, $country],
            [self::DOMAIN, $domain?->value ?? ''],
            [self::DIRECTION, $direction],
        ] as [$level, $of]) {
            if (($of !== '' || $level === self::EVERYTHING) && $stops->contains(static fn (OdooStop $stop): bool => $stop->level === $level && $stop->of === $of)) {
                return 'stopped_' . $level;
            }
        }

        return null;
    }

    /** One company of one database. The number alone names a company of every database there is. */
    public static function companyKey(OdooScope $scope): string
    {
        return $scope->database . ':' . $scope->companyId;
    }

    private function connectionHolds(OdooScope $scope): ?string
    {
        $connection = OdooConnection::query()->where('account_id', $scope->accountId)->first();
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->find($scope->accountId);

        return match (true) {
            $connection === null || $account === null => 'connection_unknown',
            $connection->held_because !== null => $connection->held_because,
            !hash_equals((string) ($connection->found['address'] ?? ''), DatabaseIdentity::addressOf($account)) => 'connection_address_changed',
            $connection->database?->identity !== $scope->database => 'another_database',
            default => null,
        };
    }
}
