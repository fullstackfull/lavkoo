<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderSyncState;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\M5azn\M5aznAdapter;
use App\Services\Fulfillment\Providers\M5azn\M5aznProductImporter;
use App\Services\Fulfillment\Providers\TorodPoint\TorodPointAdapter;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use Illuminate\Support\Carbon;

/**
 * Runs a provider's pull-style synchronisations: its product list, its stock, its city list.
 *
 * One code path for the scheduler and for the admin "Sync now" buttons. Each task honours the provider's
 * own switches and never throws: the result says what happened, or why nothing did.
 *
 * A run is of ONE account: its credentials are the ones the lists are asked for with, its switches and intervals decide, and what it reports is
 * kept as its own. A provider with an account for a second country is run once for each.
 */
class ProviderSyncService
{
    public const PRODUCTS = 'products';
    public const INVENTORY = 'inventory';
    public const CITIES = 'cities';

    /** Smallest interval an administrator may choose: a provider is never polled harder than this. */
    public const MIN_INTERVAL_MINUTES = 5;

    public const DEFAULT_INTERVAL_MINUTES = 30;

    /**
     * The scheduler wakes on five-minute ticks and a sync's attempt is stamped when it STARTS, so a strict
     * "interval has elapsed" test would slip every run to the next tick (a 30-minute interval would become 35).
     */
    private const DUE_TOLERANCE_SECONDS = 90;

    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly ProviderConnectionManager $connections,
        private readonly M5aznProductImporter $importer,
    ) {
    }

    /**
     * @param list<string> $tasks
     * @param ProviderAccount|null $account whose lists are read; null for the platform-wide account
     * @return array<string, array<string, mixed>> task => result
     */
    public function run(ProviderCode $provider, array $tasks, ?ProviderAccount $account = null): array
    {
        $results = [];
        foreach ($tasks as $task) {
            $results[$task] = $this->guarded(fn (): array => $this->task($provider, $task, $account));
        }

        return $results;
    }

    /**
     * Is this pull task due? The scheduler wakes every five minutes and asks; each provider's own setting
     * (`product_sync_interval_minutes`, `inventory_sync_interval_minutes`) decides how often it really runs.
     * "Sync now" in the admin does not ask.
     *
     * @param ProviderConfig|null $account whose interval and whose last attempt count; null for the platform-wide account
     */
    public function isDue(ProviderCode $provider, string $task, ?ProviderConfig $account = null): bool
    {
        $minutes = match ($task) {
            self::PRODUCTS => ($account ?? $this->connections->config($provider))->int('product_sync_interval_minutes', self::DEFAULT_INTERVAL_MINUTES),
            self::INVENTORY => ($account ?? $this->connections->config($provider))->int('inventory_sync_interval_minutes', self::DEFAULT_INTERVAL_MINUTES),
            default => null,
        };
        if ($minutes === null) {
            return true;
        }

        $lastAttempt = RowsOfAnAccount::narrow(ProviderSyncState::where('provider', $provider->value), $account?->listKey() ?? RowsOfAnAccount::PLATFORM_WIDE)
            ->where('capability', $task)
            ->value('last_attempt_at');

        return $lastAttempt === null
            || Carbon::parse($lastAttempt)->lte(now()->subMinutes(max(self::MIN_INTERVAL_MINUTES, $minutes))->addSeconds(self::DUE_TOLERANCE_SECONDS));
    }

    /** @return array<string, mixed> */
    private function task(ProviderCode $provider, string $task, ?ProviderAccount $account): array
    {
        $config = ($account === null ? $this->connections : $this->connections->forAccount($account))->config($provider);
        $adapter = $this->registry->adapter($provider, $account);

        return match (true) {
            $task === self::PRODUCTS && $provider === ProviderCode::M5azn && $adapter instanceof M5aznAdapter => $this->m5aznProducts($adapter, $config),
            $task === self::PRODUCTS && $adapter instanceof TorodPointAdapter => $config->bool('product_sync_enabled') ? $adapter->syncCatalog() : $this->off('product_sync_enabled'),
            $task === self::INVENTORY && ($adapter instanceof M5aznAdapter || $adapter instanceof TorodPointAdapter) => $config->bool('inventory_sync_enabled') ? $adapter->syncInventory() : $this->off('inventory_sync_enabled'),
            $task === self::CITIES && $adapter instanceof TorodPointAdapter => $adapter->syncCities(),
            default => ['ok' => false, 'error' => 'not_applicable'],
        };
    }

    /** @return array<string, mixed> */
    private function m5aznProducts(M5aznAdapter $adapter, ProviderConfig $config): array
    {
        if (!$config->bool('product_sync_enabled')) {
            return $this->off('product_sync_enabled');
        }

        $result = $adapter->syncCatalog();
        if ($result['ok'] && $config->bool('import_enabled')) {
            $result['import'] = $this->importer->importPending(account: $config->account());
        }

        return $result;
    }

    /** @param callable(): array<string, mixed> $work @return array<string, mixed> */
    private function guarded(callable $work): array
    {
        try {
            return $work();
        } catch (ProviderUnavailableException $exception) {
            return ['ok' => false, 'error' => $exception->getMessage()];
        }
    }

    /** @return array{ok: false, error: string} */
    private function off(string $setting): array
    {
        return ['ok' => false, 'error' => 'switched_off:' . $setting];
    }
}
