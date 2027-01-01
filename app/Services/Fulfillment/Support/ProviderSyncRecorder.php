<?php

namespace App\Services\Fulfillment\Support;

use App\Models\ProviderSyncState;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps the four operational timestamps per provider capability that the Integration Center shows:
 * last received update, last success, last failure, last reconciliation. Bookkeeping only — it never
 * throws into the work it describes.
 *
 * Each account of a carrier has its own: a country whose account cannot be reached must not read as reached because another country's was.
 * This recorder writes the platform-wide account's, and `ofAccount()` gives the one that writes a country's.
 */
final class ProviderSyncRecorder
{
    public const CONNECTION = 'connection';
    public const PRODUCTS = 'products';
    public const INVENTORY = 'inventory';
    public const ORDERS = 'orders';
    public const WEBHOOKS = 'webhooks';
    public const CITIES = 'cities';
    public const RECONCILIATION = 'reconciliation';
    public const LIVE_VERIFICATION = 'live_verification';

    /** Not a provider: the per-minute sweep's heartbeat is recorded under this owner so a stopped scheduler is visible. */
    public const SYSTEM = 'system';
    public const SWEEP = 'sweep';

    private string $account = RowsOfAnAccount::PLATFORM_WIDE;

    /** The recorder of the account this list key names, '' being the platform-wide one. */
    public function ofAccount(string $listKey): self
    {
        $recorder = clone $this;
        $recorder->account = $listKey;

        return $recorder;
    }

    public function attempted(string $provider, string $capability): void
    {
        $this->touch($provider, $capability, ['last_attempt_at' => now()]);
    }

    /** @param array<string, mixed>|null $stats */
    public function succeeded(string $provider, string $capability, ?array $stats = null): void
    {
        $values = ['last_attempt_at' => now(), 'last_success_at' => now(), 'last_error' => null];
        if ($stats !== null) {
            $values['stats'] = $stats;
        }
        $this->touch($provider, $capability, $values);
    }

    /** @param array<string, mixed>|null $stats */
    public function failed(string $provider, string $capability, string $message, ?array $stats = null): void
    {
        $values = ['last_attempt_at' => now(), 'last_failure_at' => now(), 'last_error' => PiiRedactor::scrub($message, 1000)];
        if ($stats !== null) {
            $values['stats'] = $stats;
        }
        $this->touch($provider, $capability, $values);
    }

    public function received(string $provider, string $capability): void
    {
        $this->touch($provider, $capability, ['last_received_at' => now()]);
    }

    public function reconciled(string $provider, string $capability = self::RECONCILIATION): void
    {
        $this->touch($provider, $capability, ['last_reconciled_at' => now()]);
    }

    /** @param array<string, mixed> $values */
    private function touch(string $provider, string $capability, array $values): void
    {
        try {
            ProviderSyncState::updateOrCreate(['provider' => $provider, 'capability' => $capability] + RowsOfAnAccount::stamp($this->account, 'provider_sync_states'), $values);
        } catch (Throwable $exception) {
            Log::warning('Provider sync state not recorded', [
                'provider' => $provider,
                'capability' => $capability,
                'error' => PiiRedactor::scrub($exception->getMessage()),
            ]);
        }
    }
}
