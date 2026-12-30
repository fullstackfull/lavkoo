<?php

namespace App\Console\Commands\Concerns;

use App\Services\Monitoring\Support\MonitoringStore;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * For a scheduled command of monitoring on a host that has nowhere to keep its measurements: its migrations were not run yet, or the connection that
 * `config/monitoring.php` names is not in `config/database.php`. The command says what is missing, writes it to the log one time and not every minute,
 * and ends well.
 */
trait SkipsWithoutAMonitoringStore
{
    private const SAID = 'monitoring_store_is_missing_was_said';

    private function hasNoMonitoringStore(string $table): bool
    {
        $missing = MonitoringStore::missing(table: $table);
        if ($missing === null) {
            $this->askTheCache(fn (): bool => Cache::forget(self::SAID));

            return false;
        }

        $words = "Monitoring keeps nothing on this host: it is without {$missing}. No request, gauge or alert is recorded until that is there.";
        $this->warn($words);
        if ($this->askTheCache(fn (): bool => Cache::add(self::SAID, true))) {
            Log::warning($words);
        }

        return true;
    }

    /** It only keeps count of what was said already: while its store is away the work goes on, and the store's failure is said instead. */
    private function askTheCache(Closure $asked): bool
    {
        try {
            return $asked();
        } catch (Throwable $exception) {
            Log::error('The store of the cache does not answer: ' . $exception->getMessage());

            return true;
        }
    }
}
