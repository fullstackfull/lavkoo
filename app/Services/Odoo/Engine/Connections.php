<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooConnection;
use App\Models\Odoo\OdooScopeRow;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SalesChannels\Support\ChannelOperations;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The accounts this shop reaches Odoo with, as many as there are servers and databases. Those of the accounting pages are used as they stand and are never changed from here:
 * their switches decide about the books. A connection made here has another channel, so that the accounting pages do not take it for the one that keeps a company's books.
 */
class Connections
{
    public function __construct(private readonly ChannelCredentialStore $credentials, private readonly Trail $trail)
    {
    }

    /** @return Collection<int, SalesChannelAccount> */
    public function all(): Collection
    {
        return SalesChannelAccount::query()->withoutGlobalScopes()->whereIn('channel', OdooConnections::CHANNELS)->orderBy('id')->get();
    }

    public function find(int $accountId): SalesChannelAccount
    {
        return SalesChannelAccount::query()->withoutGlobalScopes()->whereIn('channel', OdooConnections::CHANNELS)->findOrFail($accountId);
    }

    public static function isOurs(SalesChannelAccount $account): bool
    {
        return $account->channel === OdooConnections::SHOP_CHANNEL;
    }

    /** @param array{base_url: string, database?: string|null, login?: string|null} $settings */
    public function add(string $name, array $settings, string $key, int $adminId): SalesChannelAccount
    {
        return DB::transaction(function () use ($name, $settings, $key, $adminId): SalesChannelAccount {
            $account = SalesChannelAccount::query()->create([
                'channel' => OdooConnections::SHOP_CHANNEL,
                'name' => $name,
                'enabled' => true,
                'write_enabled' => false,
                'dry_run' => false,
                'capabilities' => ['connection_test', 'financial_reconciliation'],
                'settings' => self::settingsOf($settings),
            ]);
            $this->credentials->save($account, ['api_key' => $key]);
            $this->trail->write('connection_added', $name, after: self::settingsOf($settings), adminId: $adminId);

            return $account;
        });
    }

    /**
     * A new address or a new key is a new acquaintance: what was found before is not believed any more, and the scopes stay held until the server was looked at again.
     *
     * @param array{base_url: string, database?: string|null, login?: string|null} $settings
     */
    public function change(SalesChannelAccount $account, string $name, array $settings, ?string $key, int $adminId): void
    {
        DB::transaction(function () use ($account, $name, $settings, $key, $adminId): void {
            $before = (array) $account->settings;
            $account->forceFill(['name' => $name, 'settings' => array_merge($before, self::settingsOf($settings))])->save();
            if ($key !== null && $key !== '') {
                $this->credentials->save($account, ['api_key' => $key]);
            }
            foreach (['uid', 'transport', 'server_version'] as $learned) {
                $this->credentials->putRuntime($account, $learned, null);
            }
            $this->trail->write('connection_changed', $name, before: $before, after: self::settingsOf($settings) + ['key_replaced' => filled($key)], adminId: $adminId);
        });
    }

    /**
     * Whether the shop may do business over it at all. Every write keeps its own switches besides. It is taken back at any time, and given only once the server was looked at.
     *
     * @throws OdooStoppedHere
     */
    public function letWrite(SalesChannelAccount $account, bool $mayWrite, int $adminId, string $reason): void
    {
        $approvals = (array) ($account->capability_approvals ?? []);
        unset($approvals[ChannelOperations::SCOPE_ODOO_BUSINESS]);
        if ($mayWrite) {
            if (!OdooConnection::query()->where('account_id', $account->id)->whereNotNull('database_id')->whereNull('held_because')->exists()) {
                throw new OdooStoppedHere('connection_unknown');
            }
            $approvals[ChannelOperations::SCOPE_ODOO_BUSINESS] = ['by' => $adminId, 'at' => now()->toIso8601String(), 'reason' => $reason];
        }
        $account->forceFill(['capability_approvals' => $approvals] + (self::isOurs($account) ? ['write_enabled' => $mayWrite] : []))->save();
        $this->trail->write($mayWrite ? 'connection_may_write' : 'connection_may_not_write', $account->name, adminId: $adminId, reason: $reason);
    }

    public function isInUse(SalesChannelAccount $account): bool
    {
        return OdooScopeRow::query()->where('account_id', $account->id)->exists();
    }

    /** Only one that no scope was ever made for: links and the trail name the others. */
    public function remove(SalesChannelAccount $account, int $adminId): bool
    {
        if (!self::isOurs($account) || $this->isInUse($account)) {
            return false;
        }
        DB::transaction(function () use ($account, $adminId): void {
            OdooConnection::query()->where('account_id', $account->id)->delete();
            $account->delete();
            $this->trail->write('connection_removed', $account->name, adminId: $adminId);
        });

        return true;
    }

    /** @return array{base_url: string, database: string, login: string} */
    private static function settingsOf(array $settings): array
    {
        return ['base_url' => rtrim(trim($settings['base_url']), '/'), 'database' => trim((string) ($settings['database'] ?? '')), 'login' => trim((string) ($settings['login'] ?? ''))];
    }
}
