<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilMigrated;
use App\Enums\Fulfillment\CitySyncVerdict;
use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderSyncService;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Console\Command;

class FulfillmentSyncCommand extends Command
{
    use SkipsUntilMigrated;

    protected $signature = 'fulfillment:sync
        {provider? : m5azn or torod_point (default: every enabled provider)}
        {--only=products,inventory : comma separated: products, inventory, cities}
        {--due : run only the tasks whose provider interval has elapsed (what the scheduler uses)}';

    protected $description = 'Pull provider products, stock and city lists (each honours the provider\'s own switches)';

    public function handle(ProviderSyncService $sync, ProviderConnectionManager $connections): int
    {
        if (!config('fulfillment.enabled')) {
            $this->line('Fulfillment integrations are disabled; nothing to do.');

            return self::SUCCESS;
        }
        if ($this->notMigratedYet()) {
            return self::SUCCESS;
        }

        $named = $this->argument('provider') !== null;
        $providers = $named ? array_filter([ProviderCode::tryFrom((string) $this->argument('provider'))]) : ProviderCode::cases();
        $tasks = array_filter(array_map('trim', explode(',', (string) $this->option('only'))));
        $failed = false;

        foreach ($this->accountsOf(providers: $providers, connections: $connections, named: $named) as $account) {
            $provider = $account->provider;
            $due = $this->option('due') ? array_values(array_filter($tasks, static fn (string $task): bool => $sync->isDue($provider, $task, $account))) : $tasks;

            foreach ($sync->run($provider, $due, $account->account()) as $task => $result) {
                $ok = (bool) ($result['ok'] ?? false);
                $error = (string) ($result['error'] ?? '');
                if (!$ok && $error === 'not_applicable') {
                    $this->line(sprintf('%s %s: not applicable to this provider, skipped', $account->name(), $task));

                    continue;
                }

                $partial = $ok && ($result['verdict'] ?? null) === CitySyncVerdict::Partial->value;
                $failed = $failed || $partial || (!$ok && !str_starts_with($error, 'switched_off'));
                $this->line(sprintf('%s %s: %s', $account->name(), $task, match (true) {
                    $partial => 'PARTIAL ' . json_encode($result['count'] ?? 0) . ' (' . ($result['reason'] ?? '') . ')',
                    $ok => 'ok ' . json_encode($result['stats'] ?? $result['count'] ?? '') . (isset($result['approved']) ? sprintf(' (%d approved automatically, %d proposed)', $result['approved'], $result['proposed']) : ''),
                    default => $error !== '' ? $error : 'failed',
                }));
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Every account that is switched on, one after the other. A provider named by hand that has none is run all the same, on its platform-wide
     * account, so that the answer says what is wrong with it.
     *
     * @param array<array-key, ProviderCode> $providers
     * @return list<ProviderConfig>
     */
    private function accountsOf(array $providers, ProviderConnectionManager $connections, bool $named): array
    {
        $accounts = [];
        foreach ($providers as $provider) {
            $all = $connections->accounts($provider);
            $on = array_values(array_filter($all, static fn (ProviderConfig $account): bool => $account->enabled));
            array_push($accounts, ...($on === [] && $named ? [$all[0]] : $on));
        }

        return $accounts;
    }
}
